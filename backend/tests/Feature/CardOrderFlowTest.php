<?php

use App\Models\CardType;
use App\Models\CheckoutSetting;
use App\Models\NfcCard;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\OrderFulfilmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Every card is ordered through checkout. While the subscription is active on
 * a plan, another card on that plan costs the card (+ shipping) only and leaves
 * the subscription alone. Moving to a lower plan needs the customer to confirm
 * the notice, and afterwards every card they own follows the new plan.
 */

function cofSubscriber(string $plan): User
{
    $user = User::factory()->create();
    Subscription::create([
        'user_id' => $user->id,
        'provider' => 'fiuu',
        'plan_name' => ucfirst($plan) . ' Plan',
        'plan_type' => $plan,
        'amount' => 49,
        'currency' => 'MYR',
        'interval' => 'yearly',
        'status' => 'active',
        'current_period_start' => now()->subMonth(),
        'current_period_end' => now()->addMonths(11),
        'next_billing_date' => now()->addMonths(11),
    ]);

    return $user->fresh();
}

function cofCard(User $user, string $plan): NfcCard
{
    return NfcCard::create([
        'user_id' => $user->id,
        'nfc_card_id' => 'NFC-' . strtoupper(uniqid()),
        'card_owner' => 'Owner',
        'billing_address' => 'Somewhere',
        'contact_number' => '0123456789',
        'purchase_date' => now()->subMonth(),
        'subscription_plan' => $plan,
        'purchase_amount' => 49,
        'status' => 'active',
    ]);
}

/** POST /payment/initiate as checkout sends it (manual bank: no gateway). */
function cofInitiate($test, User $user, string $plan, float $amount, array $metadata = [])
{
    return $test->actingAs($user, 'sanctum')->postJson('/api/payment/initiate', [
        'amount' => $amount,
        'payment_rail' => 'manual_bank',
        'metadata' => array_merge([
            'plan' => $plan,
            'priced_plan' => $plan,
            'card_type_id' => CardType::first()->id,
            'card_quantity' => 1,
            'design_method' => 'template',
        ], $metadata),
    ]);
}

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true, 'admin_role' => 'super_admin'])->save();
    $this->actingAs($admin, 'sanctum')->postJson('/api/admin/system-settings/payment', [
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

    PlanPrice::updateOrCreate(['plan_type' => 'basic'], ['price' => 29, 'currency' => 'MYR', 'is_active' => true,
        'features' => ['Basic Landing Page', 'Basic Analytics']]);
    PlanPrice::updateOrCreate(['plan_type' => 'premium'], ['price' => 49, 'currency' => 'MYR', 'is_active' => true,
        'features' => ['Premium Landing Page', 'Basic Analytics', 'Custom Domain']]);
    CardType::create(['name' => 'PVC', 'slug' => 'pvc', 'price' => 15, 'is_active' => true, 'is_default' => true]);
    CheckoutSetting::current()->update(['shipping_fee' => 5, 'max_card_quantity' => 5]);
});

it('charges an active subscriber for the card only and leaves the subscription alone', function () {
    $user = cofSubscriber('premium');
    $subscription = Subscription::where('user_id', $user->id)->first();
    $periodEnd = $subscription->current_period_end->toDateString();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/payment/plan-change?plan=premium')
        ->assertOk()
        ->assertJsonPath('data.kind', 'add_on');

    // Card 15 + shipping 5; no plan price.
    $response = cofInitiate($this, $user, 'premium', 20, ['order_kind' => 'add_on'])->assertCreated();

    $transaction = Transaction::where('transaction_id', $response->json('transaction.transaction_id'))->firstOrFail();
    expect((float) $transaction->amount)->toBe(20.0)
        ->and($transaction->order->items->pluck('name')->all())->not->toContain('Premium Plan');

    $transaction->update(['status' => 'succeeded']);
    app(OrderFulfilmentService::class)->fulfilForTransaction($transaction->fresh());

    $card = NfcCard::where('user_id', $user->id)->latest('id')->first();
    $subscription->refresh();
    expect($card->subscription_plan)->toBe('premium')
        ->and($card->status)->toBe('payment_verified')
        ->and($subscription->current_period_end->toDateString())->toBe($periodEnd)
        ->and((float) $subscription->amount)->toBe(49.0);
});

it('refuses a client that sends the plan price as a card-only order', function () {
    $user = cofSubscriber('premium');

    // 49 plan + 15 card + 5 shipping is no longer what an extra card costs.
    cofInitiate($this, $user, 'premium', 69)
        ->assertStatus(422)
        ->assertJsonPath('code', 'price_changed')
        ->assertJsonPath('expected_amount', 20);
});

it('refuses an extra-card order once the subscription has lapsed', function () {
    $user = cofSubscriber('premium');
    Subscription::where('user_id', $user->id)->update(['status' => 'expired']);
    $user->forceFill(['subscription_active' => false])->save();

    cofInitiate($this, $user->fresh(), 'premium', 20, ['order_kind' => 'add_on'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'subscription_required');
});

it('needs the downgrade notice confirmed, then moves every card to the lower plan', function () {
    $user = cofSubscriber('premium');
    $oldCard = cofCard($user, 'premium');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/payment/plan-change?plan=basic')
        ->assertOk()
        ->assertJsonPath('data.kind', 'downgrade')
        ->assertJsonPath('data.current_plan', 'premium')
        ->assertJsonPath('data.lost_features', ['Premium Landing Page', 'Custom Domain']);

    // Basic 29 + card 15 + shipping 5.
    cofInitiate($this, $user, 'basic', 49)
        ->assertStatus(422)
        ->assertJsonPath('code', 'downgrade_requires_ack');

    $response = cofInitiate($this, $user, 'basic', 49, ['downgrade_acknowledged' => true])->assertCreated();

    $transaction = Transaction::where('transaction_id', $response->json('transaction.transaction_id'))->firstOrFail();
    $transaction->update(['status' => 'succeeded']);
    app(OrderFulfilmentService::class)->fulfilForTransaction($transaction->fresh());

    $user->refresh();
    expect($user->subscription_plan)->toBe('basic')
        ->and($oldCard->fresh()->subscription_plan)->toBe('basic')
        ->and(NfcCard::where('user_id', $user->id)->pluck('subscription_plan')->unique()->all())->toBe(['basic']);
});

it('no longer creates basic or premium cards outside checkout', function () {
    $user = cofSubscriber('premium');

    $this->actingAs($user, 'sanctum')->postJson('/api/nfc-cards', [
        'card_owner' => 'Owner',
        'billing_address' => 'Somewhere',
        'contact_number' => '0123456789',
        'subscription_plan' => 'premium',
        'purchase_amount' => 1,
    ])->assertStatus(422)->assertJsonPath('code', 'use_checkout');

    expect(NfcCard::where('user_id', $user->id)->count())->toBe(0);
});
