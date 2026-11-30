<?php

use App\Models\FreeTrialClaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function newVerifiedUser(array $attrs = []): User
{
    return User::factory()->create(array_merge(['email_verified_at' => now()], $attrs))->fresh();
}

it('starts the 14-day trial for a new account that has not picked a plan', function () {
    $user = newVerifiedUser();
    Sanctum::actingAs($user);

    $this->getJson('/api/nfc-cards')
        ->assertOk()
        ->assertJsonPath('free_trial.state', 'active')
        ->assertJsonPath('nfc_cards.0.is_digital', true)
        ->assertJsonPath('nfc_cards.0.status', 'active');

    $user->refresh();
    expect($user->subscription_active)->toBeTrue()
        ->and(now()->diffInDays($user->getRawOriginal('subscription_end_date'), false))->toBeGreaterThan(13);
});

it('keeps a user who picked basic without paying on the free trial', function () {
    $user = newVerifiedUser();
    Sanctum::actingAs($user);

    $this->postJson('/api/onboarding/select-plan', ['plan' => 'basic'])->assertOk();

    $this->getJson('/api/nfc-cards')
        ->assertOk()
        ->assertJsonPath('free_trial.state', 'active')
        ->assertJsonPath('nfc_cards.0.is_digital', true);
});

it('lets a user on an automatic trial pick Free without being refused', function () {
    $user = newVerifiedUser();
    Sanctum::actingAs($user);

    $this->getJson('/api/nfc-cards')->assertJsonPath('free_trial.state', 'active');
    $this->postJson('/api/onboarding/select-plan', ['plan' => 'free'])->assertOk();

    expect(FreeTrialClaim::count())->toBe(1);
});

it('counts the automatic trial from registration, not from the first visit', function () {
    $user = newVerifiedUser(['created_at' => now()->subDays(20)]);
    Sanctum::actingAs($user);

    $this->getJson('/api/nfc-cards')->assertJsonPath('free_trial.state', 'ended');
});

it('reports an unverified email as not started, not as ended', function () {
    $user = User::factory()->unverified()->create()->fresh();
    Sanctum::actingAs($user);

    $this->getJson('/api/nfc-cards')
        ->assertJsonPath('free_trial.state', 'unavailable')
        ->assertJsonPath('free_trial.code', 'EMAIL_NOT_VERIFIED');
});

it('deactivates a free account once its 14-day window has passed, not 28', function () {
    $user = newVerifiedUser();
    $user->forceFill([
        'subscription_plan' => 'free',
        'subscription_active' => true,
        'subscription_start_date' => now()->subDays(15),
        'subscription_end_date' => now()->subDay(),
    ])->save();

    $fresh = newVerifiedUser();
    $fresh->forceFill([
        'subscription_plan' => 'free',
        'subscription_active' => true,
        'subscription_start_date' => now(),
        'subscription_end_date' => now()->addDays(14),
    ])->save();

    $this->artisan('free-plans:deactivate-expired')->assertSuccessful();

    expect((bool) $user->fresh()->getRawOriginal('subscription_active'))->toBeFalse()
        ->and((bool) $fresh->fresh()->getRawOriginal('subscription_active'))->toBeTrue();
});
