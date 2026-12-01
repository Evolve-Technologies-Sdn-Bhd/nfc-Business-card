<?php

use App\Models\Analytics;
use App\Models\LandingPage;
use App\Models\NfcCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * NFC chip link /t/{code}: permanent per card, counted on the server once per
 * visitor per 10 minutes, never for the owner, and the profile view that
 * follows does not count the tap a second time.
 */

function tlCard(array $card = [], array $page = []): array
{
    $user = User::factory()->create();
    $user->forceFill(['subscription_plan' => 'premium', 'subscription_active' => true])->save();
    $nfc = NfcCard::create(array_merge([
        'user_id' => $user->id,
        'nfc_card_id' => 'NFC-' . strtoupper(\Illuminate\Support\Str::random(12)),
        'card_owner' => 'Owner',
        'billing_address' => '1 Test St',
        'contact_number' => '+60123456789',
        'status' => 'active',
        'subscription_plan' => 'premium',
        'purchase_amount' => 0,
        'purchase_date' => now(),
    ], $card));
    LandingPage::create(array_merge(['nfc_card_id' => $nfc->id, 'name' => 'Owner', 'is_active' => true], $page));

    return [$user, $nfc->fresh()];
}

it('gives every new card a permanent short tap code', function () {
    [, $card] = tlCard();
    expect($card->tap_code)->toMatch('/^[2-9A-HJ-NP-Z]{7}$/')
        ->and($card->tap_url)->toBe('/t/' . $card->tap_code);
});

it('counts a tap once and returns the current profile, even after a rename', function () {
    [$owner, $card] = tlCard();
    $owner->forceFill(['name_slug' => 'renamed-person'])->save();

    $first = $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone) Mobile'])->postJson("/api/tap/{$card->tap_code}")->assertOk();
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone) Mobile'])->postJson('/api/tap/' . strtolower($card->tap_code))->assertOk()->assertJson(['counted' => false]);

    expect($first->json('counted'))->toBeTrue()
        ->and($first->json('profile_path'))->toBe($card->fresh()->public_url)
        ->and(Analytics::where('action', 'nfc_tap')->count())->toBe(1);
});

it('does not count the tap again when the profile view follows', function () {
    [, $card] = tlCard();
    $ua = ['User-Agent' => 'Mozilla/5.0 (Android) Mobile'];
    $this->withHeaders($ua)->postJson("/api/tap/{$card->tap_code}")->assertOk();
    $this->withHeaders($ua)->postJson('/api/profile-events', [
        'card_id' => $card->id, 'event' => 'profile_view', 'source' => 'nfc', 'arrival_recorded' => true,
    ])->assertJson(['tracked' => true, 'events' => ['profile_view']]);

    expect(Analytics::where('action', 'nfc_tap')->count())->toBe(1)
        ->and(Analytics::where('action', 'profile_view')->where('source', 'nfc')->count())->toBe(1);
});

it('never counts the owner testing their own card', function () {
    [$owner, $card] = tlCard();
    $this->actingAs($owner, 'sanctum')->postJson("/api/tap/{$card->tap_code}")->assertOk()->assertJson(['counted' => false]);
    $this->actingAs($owner, 'sanctum')->postJson('/api/profile-events', ['card_id' => $card->id, 'event' => 'profile_view', 'source' => 'nfc'])
        ->assertJson(['tracked' => false]);

    expect(Analytics::count())->toBe(0);
});

it('explains unknown and inactive cards', function () {
    [, $card] = tlCard([], ['is_active' => false]);
    $this->postJson('/api/tap/ZZZZZZZ')->assertNotFound()->assertJson(['reason' => 'unknown']);
    $this->postJson("/api/tap/{$card->tap_code}")->assertStatus(410)->assertJson(['reason' => 'inactive']);
    expect(Analytics::count())->toBe(0);
});

it('counts a printed QR scan as a QR scan, not an NFC tap', function () {
    [, $card] = tlCard();
    $ua = ['User-Agent' => 'Mozilla/5.0 (iPhone) Mobile'];

    $this->withHeaders($ua)->postJson("/api/tap/{$card->tap_code}", ['via' => 'qr'])
        ->assertOk()->assertJson(['counted' => true, 'via' => 'qr']);
    $this->withHeaders($ua)->postJson('/api/profile-events', [
        'card_id' => $card->id, 'event' => 'profile_view', 'source' => 'qr', 'arrival_recorded' => true,
    ])->assertJson(['events' => ['profile_view']]);

    expect(Analytics::where('action', 'qr_scan')->count())->toBe(1)
        ->and(Analytics::where('action', 'nfc_tap')->count())->toBe(0)
        ->and(Analytics::where('action', 'profile_view')->where('source', 'qr')->count())->toBe(1);
});

it('returns the permanent link on the public profile for its QR code', function () {
    [, $card] = tlCard();
    $this->getJson("/api/nfc-cards/{$card->id}/landing-page")->assertOk()->assertJsonPath('tap_url', '/t/' . $card->tap_code);
});
