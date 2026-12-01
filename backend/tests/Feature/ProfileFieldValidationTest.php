<?php

use App\Models\LandingPage;
use App\Models\NfcCard;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Personal biography limits per plan and WhatsApp / phone validation on the
 * profile editor's save endpoint.
 */

function pfvCard(string $plan, ?string $bio = null): array
{
    $user = User::factory()->create();
    $user->forceFill(['subscription_plan' => $plan, 'subscription_active' => true])->save();
    $card = NfcCard::create([
        'user_id' => $user->id,
        'card_owner' => 'Owner',
        'billing_address' => '1 Test St',
        'contact_number' => '+60123456789',
        'status' => 'active',
        'subscription_plan' => $plan,
        'purchase_amount' => 0,
        'purchase_date' => now(),
    ]);
    LandingPage::create(['nfc_card_id' => $card->id, 'name' => 'Owner', 'bio' => $bio]);

    return [$user, $card];
}

dataset('limited plans', ['basic', 'premium']);

it('accepts a 1,000 character biography on Basic and Premium', function (string $plan) {
    [$user, $card] = pfvCard($plan);
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['bio' => str_repeat('a', 1000)])
        ->assertOk();
    expect(mb_strlen($card->landingPage()->first()->bio))->toBe(1000);
})->with('limited plans');

it('rejects 1,001 characters on Basic and Premium', function (string $plan) {
    [$user, $card] = pfvCard($plan);
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['bio' => str_repeat('a', 1001)])
        ->assertStatus(422)
        ->assertJsonPath('errors.bio.0', fn ($m) => str_contains($m, '1,000'));
})->with('limited plans');

it('keeps an existing longer biography when it is saved unchanged', function () {
    $long = str_repeat('b', 1500);
    [$user, $card] = pfvCard('premium', $long);
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['bio' => $long, 'title' => 'Updated'])
        ->assertOk();
    expect(mb_strlen($card->landingPage()->first()->bio))->toBe(1500);
});

it('keeps the 300 character biography limit on Free', function () {
    [$user, $card] = pfvCard('free');
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['bio' => str_repeat('c', 300)])
        ->assertOk();
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['bio' => str_repeat('c', 301)])
        ->assertStatus(422)
        ->assertJsonPath('errors.bio.0', fn ($m) => str_contains($m, '300'));
});

it('does not limit Business biographies', function () {
    [$user, $card] = pfvCard('business');
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['bio' => str_repeat('c', 3000)])
        ->assertOk();
});

it('saves a local WhatsApp number and rejects free text', function () {
    [$user, $card] = pfvCard('premium');
    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['company_whatsapp' => '012-345 6789'])
        ->assertOk();
    expect($card->landingPage()->first()->company_whatsapp)->toBe('012-345 6789');

    $this->actingAs($user, 'sanctum')
        ->putJson("/api/nfc-cards/{$card->id}/landing-page", ['company_whatsapp' => 'call me maybe'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('company_whatsapp');
});

it('builds wa.me digits with the country code', function (string $input, ?string $expected) {
    expect(PhoneNumber::toWhatsAppDigits($input))->toBe($expected);
})->with([
    ['+60 12-345 6789', '60123456789'],
    ['012-345 6789', '60123456789'],
    ['0060123456789', '60123456789'],
    ['+65 9123 4567', '6591234567'],
    ['12345', null],
    ['abc', null],
]);
