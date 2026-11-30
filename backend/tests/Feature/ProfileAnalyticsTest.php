<?php

use App\Models\Analytics;
use App\Models\LandingPage;
use App\Models\NfcCard;
use App\Models\NfcTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Profile analytics: events are recorded per card and owner, an NFC arrival
 * is one tap plus one view (never interchangeable), reloads are not double
 * counted, and owners only ever see their own numbers.
 */

function paCard(string $plan = 'premium'): array
{
    $user = User::factory()->create();
    $user->forceFill(['subscription_plan' => $plan, 'subscription_active' => true])->save();
    $card = NfcCard::create([
        'user_id' => $user->id,
        // Assigned at fulfilment in real orders; tags link to cards by it.
        'nfc_card_id' => 'NFC-' . strtoupper(\Illuminate\Support\Str::random(12)),
        'card_owner' => 'Owner',
        'billing_address' => '1 Test St',
        'contact_number' => '+60123456789',
        'status' => 'active',
        'subscription_plan' => $plan,
        'purchase_amount' => 0,
        'purchase_date' => now(),
    ]);
    LandingPage::create(['nfc_card_id' => $card->id, 'name' => 'Owner', 'is_active' => true]);

    return [$user, $card->fresh()];
}

function paEvent($test, NfcCard $card, array $body, string $ua = 'Mozilla/5.0 (iPhone) Mobile Safari')
{
    return $test->withHeaders(['User-Agent' => $ua])->postJson('/api/profile-events', array_merge(['card_id' => $card->id], $body));
}

it('records an NFC arrival as one tap and one view, attributed to card and owner', function () {
    [$owner, $card] = paCard();

    paEvent($this, $card, ['event' => 'profile_view', 'source' => 'nfc'])
        ->assertOk()->assertJson(['tracked' => true, 'events' => ['nfc_tap', 'profile_view']]);

    expect(Analytics::where('nfc_card_id', $card->id)->where('owner_user_id', $owner->id)->pluck('action')->sort()->values()->all())
        ->toBe(['nfc_tap', 'profile_view']);
    expect(Analytics::whereNotNull('ip_address')->count())->toBe(0);
});

it('does not double count a reload from the same visitor', function () {
    [, $card] = paCard();
    paEvent($this, $card, ['event' => 'profile_view', 'source' => 'nfc']);
    paEvent($this, $card, ['event' => 'profile_view', 'source' => 'nfc'])->assertJson(['tracked' => false]);

    expect(Analytics::where('action', 'nfc_tap')->count())->toBe(1)
        ->and(Analytics::where('action', 'profile_view')->count())->toBe(1);
});

it('refuses a forged tap without a view and events for unknown cards', function () {
    [, $card] = paCard();
    paEvent($this, $card, ['event' => 'nfc_tap'])->assertJson(['tracked' => false]);
    $this->postJson('/api/profile-events', ['card_id' => 999999, 'event' => 'profile_view'])->assertJson(['tracked' => false]);
    $this->postJson('/api/profile-events', ['card_id' => $card->id, 'event' => 'bogus'])->assertStatus(422);

    expect(Analytics::count())->toBe(0);
});

it('attributes legacy tag taps to the card through the model hook', function () {
    [$owner, $card] = paCard();
    $tag = NfcTag::create(['user_id' => $owner->id, 'nfc_id' => 'chip-1', 'status' => 'active', 'nfc_card_id' => $card->nfc_card_id]);

    Analytics::create(['trackable_type' => NfcTag::class, 'trackable_id' => $tag->id, 'action' => 'nfc_tap']);

    $row = Analytics::first();
    expect($row->nfc_card_id)->toBe($card->id)->and($row->owner_user_id)->toBe($owner->id);
});

it('summarises only measured numbers and only for the owner', function () {
    [$owner, $card] = paCard();
    [$stranger] = paCard();
    paEvent($this, $card, ['event' => 'profile_view', 'source' => 'qr']);
    paEvent($this, $card, ['event' => 'whatsapp_click', 'target' => 'WhatsApp']);
    paEvent($this, $card, ['event' => 'contact_download']);

    $data = $this->actingAs($owner, 'sanctum')
        ->getJson('/api/analytics/summary?period=7d&tz=Asia/Kuala_Lumpur')
        ->assertOk()
        ->json('data');

    expect($data['totals']['qr_scans'])->toBe(1)
        ->and($data['totals']['nfc_taps'])->toBe(0)
        ->and($data['totals']['profile_views'])->toBe(1)
        ->and($data['totals']['whatsapp_clicks'])->toBe(1)
        ->and($data['totals']['contact_downloads'])->toBe(1)
        ->and($data['totals']['engagement_rate'])->toEqual(100)
        ->and($data['change']['profile_views'])->toBeNull(); // nothing to compare with

    $this->actingAs($stranger, 'sanctum')
        ->getJson("/api/analytics/summary?card_id={$card->id}")
        ->assertForbidden();
});
