<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('drops a stored draft that holds another account\'s logo', function () {
    $user = User::factory()->create();
    $user->update(['settings' => ['onboarding_draft' => [
        'cardInfo' => ['name' => 'Someone Else', 'companyLogo' => 'https://x.test/storage/company-logos/company_' . ($user->id + 100) . '_1796002614.png'],
    ], 'theme' => 'dark']]);
    Sanctum::actingAs($user);

    $this->getJson('/api/onboarding/draft')->assertOk()->assertJsonPath('draft', null);

    $settings = $user->fresh()->settings;
    expect($settings)->not->toHaveKey('onboarding_draft')
        ->and($settings['theme'])->toBe('dark');
});

it('keeps a draft whose uploads are the account\'s own', function () {
    $user = User::factory()->create();
    $logo = 'https://x.test/storage/company-logos/company_' . $user->id . '_1796002614.png';
    $user->update(['settings' => ['onboarding_draft' => ['cardInfo' => ['name' => 'Me', 'companyLogo' => $logo]]]]);
    Sanctum::actingAs($user);

    $this->getJson('/api/onboarding/draft')->assertJsonPath('draft.cardInfo.companyLogo', $logo);
});

it('refuses to save another account\'s uploads into this draft', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/onboarding/draft', [
        'cardInfo' => ['companyLogo' => '/storage/company-logos/company_' . ($user->id + 1) . '_123.png'],
    ])->assertStatus(422)->assertJsonPath('code', 'FOREIGN_DRAFT');

    expect($user->fresh()->settings['onboarding_draft'] ?? null)->toBeNull();
});
