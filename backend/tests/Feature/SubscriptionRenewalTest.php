<?php

use App\Models\NfcCard;
use App\Models\Notification;
use App\Models\Order;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * There is no automatic charge, so customers renew their own plan: plan
 * price only, no card, the new period added on after the current one. They
 * are reminded before it ends (in the app and by e-mail) with a link to renew.
 */

function rnAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'admin_role' => 'super_admin'])->save();

    return $admin;
}

function rnSubscriber(array $overrides = []): array
{
    $user = User::factory()->create();
    $subscription = Subscription::create(array_merge([
        'user_id' => $user->id,
        'provider' => 'fiuu',
        'plan_name' => 'Premium Plan',
        'plan_type' => 'premium',
        'amount' => 49,
        'currency' => 'MYR',
        'interval' => 'yearly',
        'status' => 'active',
        'current_period_start' => now()->subMonths(11)->subDays(25),
        'current_period_end' => now()->addDays(5),
        'next_billing_date' => now()->addDays(5),
    ], $overrides));
    $card = NfcCard::create([
        'user_id' => $user->id,
        'nfc_card_id' => 'NFC-' . strtoupper(uniqid()),
        'card_owner' => 'Owner',
        'billing_address' => 'Somewhere',
        'contact_number' => '0123456789',
        'purchase_date' => now()->subYear(),
        'subscription_plan' => 'premium',
        'purchase_amount' => 49,
        'status' => 'active',
    ]);

    return [$user->fresh(), $subscription->fresh(), $card];
}

/** Renew by bank transfer and have an admin approve it. */
function rnRenewAndApprove($test, User $user, float $amount = 49): Transaction
{
    $response = $test->actingAs($user, 'sanctum')->postJson('/api/payment/initiate', [
        'amount' => $amount,
        'payment_rail' => 'manual_bank',
        'metadata' => ['order_kind' => 'renewal', 'plan' => 'premium'],
    ])->assertCreated();

    $transaction = Transaction::where('transaction_id', $response->json('transaction.transaction_id'))->firstOrFail();

    $test->actingAs(rnAdmin(), 'sanctum')
        ->postJson("/api/admin/payments/manual-transfers/{$transaction->transaction_id}/verify", ['action' => 'approve'])
        ->assertOk();

    return $transaction->fresh();
}

beforeEach(function () {
    $this->actingAs(rnAdmin(), 'sanctum')->postJson('/api/admin/system-settings/payment', [
        'online_payment_enabled' => true,
        'bank_transfer_enabled' => true,
        'bank_name' => 'Maybank',
        'bank_account_name' => 'NFCGo Sdn Bhd',
        'bank_account_number' => '5140 1234 5678',
        'ewallet_tng' => true,
        'ewallet_grabpay' => true,
        'ewallet_boost' => true,
        'ewallet_shopeepay' => true,
    ])->assertOk();

    PlanPrice::updateOrCreate(['plan_type' => 'premium'], ['price' => 49, 'currency' => 'MYR', 'is_active' => true]);
});

it('renews early for the plan price only and adds the year after the current period', function () {
    [$user, $subscription] = rnSubscriber();
    $expectedEnd = $subscription->current_period_end->copy()->addYear()->toDateString();

    $this->actingAs($user, 'sanctum')->getJson('/api/payment/renewal')
        ->assertOk()
        ->assertJsonPath('data.can_renew', true)
        ->assertJsonPath('data.plan', 'premium');

    $transaction = rnRenewAndApprove($this, $user);

    $order = $transaction->order;
    expect($order->type)->toBe(Order::TYPE_SUBSCRIPTION)
        ->and($order->fulfilled_at)->not->toBeNull()
        ->and($order->items->pluck('name')->all())->toBe(['Premium Plan']);

    $subscription->refresh();
    expect($subscription->status)->toBe('active')
        ->and($subscription->current_period_end->toDateString())->toBe($expectedEnd)
        ->and(NfcCard::where('user_id', $user->id)->count())->toBe(1)
        ->and(Notification::where('user_id', $user->id)->where('type', 'subscription_renewed')->exists())->toBeTrue();
});

it('brings an ended plan back and puts the cards back on it', function () {
    [$user, $subscription, $card] = rnSubscriber([
        'current_period_end' => now()->subDays(3),
        'next_billing_date' => now()->subDays(3),
        'cancelled_at' => now()->subDays(3),
    ]);
    $subscription->update(['status' => 'cancelled']);
    expect($card->fresh()->subscription_plan)->toBe('free');

    rnRenewAndApprove($this, $user);

    $subscription->refresh();
    expect($subscription->status)->toBe('active')
        ->and($subscription->cancelled_at)->toBeNull()
        ->and($subscription->current_period_end->toDateString())->toBe(now()->addYear()->toDateString())
        ->and($card->fresh()->subscription_plan)->toBe('premium')
        ->and($user->fresh()->subscription_active)->toBeTrue();
});

it('prices the renewal on the server', function () {
    [$user] = rnSubscriber();

    $this->actingAs($user, 'sanctum')->postJson('/api/payment/initiate', [
        'amount' => 5,
        'payment_rail' => 'manual_bank',
        'metadata' => ['order_kind' => 'renewal', 'plan' => 'premium'],
    ])->assertStatus(422)->assertJsonPath('code', 'price_changed')->assertJsonPath('expected_amount', 49);
});

it('has nothing to renew without a paid self-serve plan', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->getJson('/api/payment/renewal')
        ->assertOk()->assertJsonPath('data.can_renew', false);

    $this->actingAs($user, 'sanctum')->postJson('/api/payment/initiate', [
        'amount' => 49,
        'payment_rail' => 'manual_bank',
        'metadata' => ['order_kind' => 'renewal', 'plan' => 'premium'],
    ])->assertStatus(422)->assertJsonPath('code', 'cannot_renew');
});

it('reminds the customer to renew before the plan ends, with a link', function () {
    [$user] = rnSubscriber(['current_period_end' => now()->addDays(3), 'next_billing_date' => now()->addDays(3)]);
    [$cancelledUser] = rnSubscriber([
        'current_period_end' => now()->addDays(7),
        'next_billing_date' => now()->addDays(7),
        'cancelled_at' => now()->addDays(7),
    ]);

    $this->artisan('subscriptions:send-expiry-reminders')->assertSuccessful();

    $reminder = Notification::where('user_id', $user->id)->where('type', 'subscription_ending')->firstOrFail();
    expect($reminder->message)->toContain('Renew before then')
        ->and($reminder->message)->toContain('Free plan')
        ->and($reminder->action_url)->toBe('/UserDashboard/Renew');

    $cancelledReminder = Notification::where('user_id', $cancelledUser->id)->where('type', 'subscription_ending_cancelled')->firstOrFail();
    expect($cancelledReminder->action_url)->toBe('/UserDashboard/Settings');

    // Sent once per window.
    $this->artisan('subscriptions:send-expiry-reminders')->assertSuccessful();
    expect(Notification::where('user_id', $user->id)->where('type', 'subscription_ending')->count())->toBe(1);
});

it('tells the customer when the plan has ended and is waiting for renewal', function () {
    [$user, $subscription] = rnSubscriber(['current_period_end' => now()->subMinute(), 'next_billing_date' => now()->subMinute()]);

    $this->artisan('subscriptions:process-renewals')->assertSuccessful();

    expect($subscription->fresh()->status)->toBe('past_due')
        ->and(Notification::where('user_id', $user->id)->where('type', 'subscription_payment_due')->value('action_url'))
        ->toBe('/UserDashboard/Renew');
});
