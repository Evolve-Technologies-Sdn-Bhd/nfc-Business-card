<?php

use App\Models\NfcCard;
use App\Models\Subscription;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cancelling a subscription ends it on the last paid day: it is not billed
 * again, the account turns inactive and every card drops to the Free plan, so
 * the paid features stop. Until then the customer can change their mind.
 */

function scSubscriber(string $plan = 'premium'): array
{
    $user = User::factory()->create();
    $subscription = Subscription::create([
        'user_id' => $user->id,
        'provider' => 'fiuu',
        'plan_name' => ucfirst($plan) . ' Plan',
        'plan_type' => $plan,
        'amount' => 49,
        'currency' => 'MYR',
        'interval' => 'yearly',
        'status' => 'active',
        'current_period_start' => now()->subMonths(11),
        'current_period_end' => now()->addDays(10),
        'next_billing_date' => now()->addDays(10),
    ]);
    $card = NfcCard::create([
        'user_id' => $user->id,
        'nfc_card_id' => 'NFC-' . strtoupper(uniqid()),
        'card_owner' => 'Owner',
        'billing_address' => 'Somewhere',
        'contact_number' => '0123456789',
        'purchase_date' => now()->subMonths(11),
        'subscription_plan' => $plan,
        'purchase_amount' => 49,
        'status' => 'active',
    ]);

    return [$user->fresh(), $subscription, $card];
}

it('ends a cancelled subscription on its last paid day and moves the cards to Free', function () {
    [$user, $subscription, $card] = scSubscriber();

    $this->actingAs($user, 'sanctum')->postJson('/api/subscription/cancel')->assertOk();

    // Still paid for: nothing changes before the end date.
    expect($subscription->fresh()->status)->toBe('active')
        ->and($card->fresh()->subscription_plan)->toBe('premium')
        ->and(app(EntitlementService::class)->hasPaidAccess($user->fresh()))->toBeTrue();

    $this->travel(11)->days();

    // Not billed, so no renewal / dunning for a customer who left.
    expect(Subscription::dueForBilling()->count())->toBe(0);

    $this->artisan('subscriptions:end-cancelled')->assertSuccessful();

    $user->refresh();
    expect($subscription->fresh()->status)->toBe('cancelled')
        ->and($user->subscription_active)->toBeFalse()
        ->and($card->fresh()->subscription_plan)->toBe('free')
        ->and(app(EntitlementService::class)->hasPaidAccess($user))->toBeFalse();
});

it('does not cancel twice, and lets the customer keep the subscription before it ends', function () {
    [$user, $subscription] = scSubscriber();

    $this->actingAs($user, 'sanctum')->postJson('/api/subscription/cancel')->assertOk();
    $this->actingAs($user, 'sanctum')->postJson('/api/subscription/cancel')->assertStatus(409);

    $this->actingAs($user, 'sanctum')->postJson('/api/subscription/resume')->assertOk();
    expect($subscription->fresh()->cancelled_at)->toBeNull();

    $this->travel(11)->days();
    $this->artisan('subscriptions:end-cancelled')->assertSuccessful();
    expect($subscription->fresh()->status)->toBe('active')
        ->and(Subscription::dueForBilling()->count())->toBe(1);
});

it('moves the cards to Free when a subscription is cancelled immediately', function () {
    [$user, , $card] = scSubscriber();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/subscription/cancel', ['immediate' => true])
        ->assertOk();

    expect($card->fresh()->subscription_plan)->toBe('free');
});

it('keeps the plan on the cards while a payment is past due', function () {
    [, $subscription, $card] = scSubscriber();

    $subscription->update(['status' => 'past_due']);
    expect($card->fresh()->subscription_plan)->toBe('premium');

    $subscription->update(['status' => 'suspended']);
    expect($card->fresh()->subscription_plan)->toBe('free');
});
