<?php

namespace App\Services;

use App\Models\CardTemplate;
use App\Models\LandingPage;
use App\Models\User;

/**
 * Builds the purchase-time design snapshot stored on nfc_cards.card_design:
 * what production prints (template artwork + live-data layout + the
 * customer's details), frozen so later template edits don't change it.
 */
class CardDesignSnapshot
{
    /** Snapshot for a template-based card. */
    public static function forTemplate(?CardTemplate $template, array $data): array
    {
        return [
            'method' => 'template',
            'template_id' => $template?->id,
            'template_name' => $template?->name,
            'card_size' => $template?->card_size ?: '90x54',
            'front_image_url' => $template?->front_image_url,
            'back_image_url' => $template?->back_image_url,
            'front_layout' => $template?->front_layout,
            'back_layout' => $template?->back_layout,
            'data' => $data,
            'captured_at' => now()->toISOString(),
        ];
    }

    /** Snapshot for a card printed from the customer's own artwork. */
    public static function forCustom(?string $front, ?string $back, array $data): array
    {
        return [
            'method' => 'custom',
            'front_image_url' => self::absoluteUrl($front),
            'back_image_url' => self::absoluteUrl($back),
            'data' => $data,
            'captured_at' => now()->toISOString(),
        ];
    }

    /**
     * A printable logo URL: hosted URLs are kept, app-relative storage paths
     * ("/storage/…" or "storage/…") are made absolute, data: URLs and
     * anything else are dropped.
     */
    public static function absoluteUrl($url): ?string
    {
        if (! is_string($url) || ($url = trim($url)) === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (preg_match('#^/?storage/#', $url)) {
            return url('/' . ltrim($url, '/'));
        }

        return null;
    }

    /**
     * The logo to print when the order itself carried none: the company logo
     * already on the customer's (or their business's) profile page.
     */
    public static function fallbackLogo(User $user): ?string
    {
        $ownerIds = array_values(array_filter([$user->id, $user->parent_business_id ?? null]));

        $logo = LandingPage::query()
            ->whereHas('nfcCard', fn ($q) => $q->whereIn('user_id', $ownerIds))
            ->whereNotNull('company_logo')
            ->latest('updated_at')
            ->value('company_logo');

        return self::absoluteUrl($logo);
    }
}
