<?php

use App\Models\NfcCard;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Cancel order / request refund from My Cards, following the Refund Policy:
 * unpaid → cancel; paid and not in production → refund request (approving it
 * cancels the card, production waits meanwhile); in production, shipped or
 * delivered → no button, only the reason.
 */

beforeEach(fn () => Storage::fake());

function ccCard(User $user, string $status, ?Transaction $tx = null, array $extra = []): NfcCard
{
    return NfcCard::create(array_merge([
        'user_id' => $user->id,
        'card_owner' => 'Card Owner',
        'billing_address' => '1 Test Street',
        'contact_number' => '+60123456789',
        'status' => $status,
        'subscription_plan' => 'premium',
        'purchase_amount' => 49.00,
        'purchase_date' => now(),
        'transaction_id' => $tx?->id,
    ], $extra));
}

function ccPaid(User $user, float $amount = 49.00): Transaction
{
    return Transaction::create([
        'user_id' => $user->id,
        'type' => 'payment',
        'payment_rail' => 'manual_bank',
        'provider' => 'manual',
        'provider_transaction_id' => 'ORD-' . uniqid(),
        'amount' => $amount,
        'currency' => 'MYR',
        'fee' => 0,
        'net_amount' => $amount,
        'status' => 'succeeded',
    ]);
}

function ccOptions($test, User $user): array
{
    return $test->actingAs($user, 'sanctum')->getJson('/api/nfc-cards/cancellation-options')->assertOk()->json('options');
}

it('offers the right action per card status', function () {
    $user = User::factory()->create();
    $unpaid = ccCard($user, 'pending_payment');
    $verifying = ccCard($user, 'awaiting_payment_verification');
    $paid = ccCard($user, 'payment_verified', ccPaid($user));
    $production = ccCard($user, 'processing', ccPaid($user));
    $shipped = ccCard($user, 'shipped', ccPaid($user));
    $active = ccCard($user, 'active', ccPaid($user));
    $digital = ccCard($user, 'active', null, ['is_digital' => true]);

    $o = ccOptions($this, $user);

    expect($o[$unpaid->id]['action'])->toBe('cancel_order')
        ->and($o[$verifying->id]['eligible'])->toBeFalse()
        ->and($o[$paid->id]['action'])->toBe('request_refund')
        ->and((float) $o[$paid->id]['refund_amount'])->toBe(49.0)
        ->and($o[$production->id]['eligible'])->toBeFalse()
        ->and($o[$production->id]['policy_section'])->toBe('2')
        ->and($o[$shipped->id]['policy_section'])->toBe('4')
        ->and($o[$active->id]['policy_section'])->toBe('3')
        ->and($o[$digital->id]['policy_section'])->toBe('5');
});

it('cancels an unpaid order straight away', function () {
    $user = User::factory()->create();
    $card = ccCard($user, 'pending_payment');

    $this->actingAs($user, 'sanctum')->postJson("/api/nfc-cards/{$card->id}/cancel", [])->assertOk();

    expect($card->fresh()->status)->toBe('cancelled')
        ->and($card->fresh()->cancelled_by)->toBe($user->id);
});

it('sends a refund request for a paid card, holds production, and cancels the card when approved', function () {
    $user = User::factory()->create();
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'admin_role' => 'super_admin'])->save();
    $card = ccCard($user, 'payment_verified', ccPaid($user));

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/nfc-cards/{$card->id}/cancel", ['reason' => 'requested', 'accept_policy' => true])
        ->assertCreated();

    $refund = Refund::first();
    expect($refund->status)->toBe('pending')
        ->and((float) $refund->amount)->toBe(49.0)
        ->and($refund->metadata['nfc_card_id'])->toBe($card->id)
        ->and($card->fresh()->status)->toBe('payment_verified');

    // The button is gone while the request is reviewed; a second request is refused.
    expect(ccOptions($this, $user)[$card->id]['open_refund']['refund_id'])->toBe($refund->refund_id);
    $this->actingAs($user, 'sanctum')
        ->postJson("/api/nfc-cards/{$card->id}/cancel", ['reason' => 'requested', 'accept_policy' => true])
        ->assertStatus(422);

    // Production waits for the decision.
    $this->actingAs($admin, 'sanctum')->postJson("/api/admin/nfc-cards/{$card->id}/mark-processing")->assertStatus(409);

    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/admin/payments/refunds/{$refund->refund_id}/process", ['action' => 'approve', 'payout_reference' => 'MBB777'])
        ->assertOk();

    expect($card->fresh()->status)->toBe('cancelled')
        ->and($refund->fresh()->status)->toBe('succeeded');
});

it('needs the policy accepted and refuses cards in production or owned by someone else', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $paid = ccCard($user, 'payment_verified', ccPaid($user));
    $production = ccCard($user, 'processing', ccPaid($user));

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/nfc-cards/{$paid->id}/cancel", ['reason' => 'requested'])
        ->assertStatus(422);
    $this->actingAs($user, 'sanctum')
        ->postJson("/api/nfc-cards/{$production->id}/cancel", ['reason' => 'requested', 'accept_policy' => true])
        ->assertStatus(422);
    $this->actingAs($other, 'sanctum')
        ->postJson("/api/nfc-cards/{$paid->id}/cancel", ['reason' => 'requested', 'accept_policy' => true])
        ->assertStatus(422);

    expect(Refund::count())->toBe(0)
        ->and($production->fresh()->status)->toBe('processing');
});

function ccApproveCardRefund($test, User $user, NfcCard $card): void
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'admin_role' => 'super_admin'])->save();
    $test->actingAs($user, 'sanctum')
        ->postJson("/api/nfc-cards/{$card->id}/cancel", ['reason' => 'requested', 'accept_policy' => true])
        ->assertCreated();
    $test->actingAs($admin, 'sanctum')
        ->postJson('/api/admin/payments/refunds/' . Refund::latest('id')->first()->refund_id . '/process', ['action' => 'approve', 'payout_reference' => 'MBB1'])
        ->assertOk();
}

it('ends the plan that came with the card when its refund is approved', function () {
    $user = User::factory()->create();
    $user->forceFill(['subscription_plan' => 'premium', 'subscription_active' => true, 'subscription_end_date' => now()->addYear()])->save();
    $sub = \App\Models\Subscription::create([
        'user_id' => $user->id, 'provider' => 'fiuu', 'plan_name' => 'Premium Plan', 'plan_type' => 'premium',
        'amount' => 49, 'currency' => 'MYR', 'interval' => 'yearly', 'status' => 'active',
        'current_period_start' => now(), 'current_period_end' => now()->addYear(), 'next_billing_date' => now()->addYear(),
    ]);
    $card = ccCard($user, 'payment_verified', ccPaid($user));

    expect(ccOptions($this, $user)[$card->id]['plan_ends'])->toBe('premium');

    ccApproveCardRefund($this, $user, $card);

    $user->refresh();
    expect($card->fresh()->status)->toBe('cancelled')
        ->and($sub->fresh()->status)->toBe('cancelled')
        ->and($user->getRawOriginal('subscription_plan'))->toBe('free')
        ->and((bool) $user->subscription_active)->toBeFalse();

    // The hourly users ↔ subscriptions repair job must not bring it back.
    $this->artisan('subscriptions:sync-user-columns')->assertSuccessful();
    expect(\App\Models\Subscription::where('user_id', $user->id)->where('status', 'active')->exists())->toBeFalse()
        ->and((bool) $user->fresh()->subscription_active)->toBeFalse();
});

it('keeps the plan when another paid card still grants it', function () {
    $user = User::factory()->create();
    $user->forceFill(['subscription_plan' => 'premium', 'subscription_active' => true])->save();
    ccCard($user, 'active', ccPaid($user));
    $card = ccCard($user, 'payment_verified', ccPaid($user));

    expect(ccOptions($this, $user)[$card->id]['plan_ends'])->toBeNull();

    ccApproveCardRefund($this, $user, $card);

    expect($card->fresh()->status)->toBe('cancelled')
        ->and($user->fresh()->subscription_plan)->toBe('premium')
        ->and((bool) $user->fresh()->subscription_active)->toBeTrue();
});
