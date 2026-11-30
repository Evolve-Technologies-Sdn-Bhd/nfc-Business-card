<?php

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Admin Payment Settings: gateway credentials stay in the environment and are
 * never stored or returned; the non-secret options really drive checkout and
 * every change is audited.
 */

function psSuperAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'admin_role' => 'super_admin'])->save();

    return $admin;
}

function psPayload(array $overrides = []): array
{
    return array_merge([
        'online_payment_enabled' => true,
        'bank_transfer_enabled' => true,
        'bank_name' => 'Maybank',
        'bank_account_name' => 'NFCGo Sdn Bhd',
        'bank_account_number' => '5140 1234 5678',
        'bank_swift' => 'mbbemykl',
        'ewallet_tng' => true,
        'ewallet_grabpay' => true,
        'ewallet_boost' => false,
        'ewallet_shopeepay' => true,
        'payment_instructions' => 'Use your order number as reference.',
    ], $overrides);
}

beforeEach(function () {
    config([
        'payment.providers.fiuu.enabled' => true,
        'payment.providers.fiuu.merchant_id' => 'merchant-secret-1234',
        'payment.providers.fiuu.verify_key' => 'verify-key',
        'payment.providers.fiuu.secret_key' => 'secret-key',
    ]);
});

it('never returns or stores gateway secrets', function () {
    $admin = psSuperAdmin();
    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/system-settings/payment', psPayload(['fiuu_secret_key' => 'injected']))
        ->assertOk();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/system-settings/payment')->assertOk();
    $body = $response->getContent();

    expect($body)->not->toContain('merchant-secret-1234')
        ->and($body)->not->toContain('secret-key')
        ->and($response->json('gateway.merchant_id_masked'))->toEndWith('1234')
        ->and(SystemSetting::getGroup('payment'))->not->toHaveKey('fiuu_secret_key');
});

it('applies the admin choices to checkout and audits the change', function () {
    $admin = psSuperAdmin();
    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/system-settings/payment', psPayload())->assertOk();

    $rails = $this->getJson('/api/payment/rails')->assertOk()->json('payment_rails');
    expect(array_keys($rails['ewallet']['wallets']))->not->toContain('boost')
        ->and($rails['manual_bank']['accounts'][0]['account_number'])->toBe('5140 1234 5678')
        ->and($rails['manual_bank']['accounts'][0]['swift'])->toBe('MBBEMYKL');

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/system-settings/payment', psPayload(['bank_transfer_enabled' => false]))
        ->assertOk();
    expect($this->getJson('/api/payment/rails')->json('payment_rails'))->not->toHaveKey('manual_bank');

    $customer = User::factory()->create();
    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/payment/initiate', ['amount' => 10, 'payment_rail' => 'manual_bank'])
        ->assertStatus(422);

    expect(ActivityLog::where('action_type', 'system_settings_updated')->count())->toBeGreaterThanOrEqual(2);
});

it('requires bank details together and blocks non-admins', function () {
    $admin = psSuperAdmin();
    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/system-settings/payment', psPayload(['bank_name' => '']))
        ->assertStatus(422);

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->getJson('/api/admin/system-settings/payment')
        ->assertForbidden();
});
