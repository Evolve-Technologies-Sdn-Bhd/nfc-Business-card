<?php

namespace App\Services;

use App\Models\Analytics;
use App\Models\LandingPage;
use App\Models\NfcCard;
use App\Models\SocialLink;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Single entry point for recording profile analytics events.
 *
 * Every event is written to the `analytics` table with its card, profile and
 * owner, so dashboards can filter by owner or card regardless of origin.
 *
 * Event vocabulary (the `action` column):
 *   nfc_tap          a visitor arrived by tapping a programmed NFC card
 *   qr_scan          a visitor arrived by scanning the card's QR code
 *   profile_view     the public profile was opened (any source)
 *   link_click       a social / custom link on the profile was opened
 *   website_click    the website button was opened
 *   whatsapp_click   the WhatsApp button was opened
 *   phone_click      a phone number was dialled
 *   email_click      an email address was opened
 *   map_click        the address / map link was opened
 *   contact_download the vCard was saved
 *   profile_share    the visitor used Share profile
 *
 * One NFC tap produces exactly one `nfc_tap` and one `profile_view`; they are
 * different metrics and are never added together.
 */
class AnalyticsTracker
{
    public const ARRIVAL_EVENTS = ['nfc_tap', 'qr_scan'];

    public const CLICK_EVENTS = [
        'link_click', 'website_click', 'whatsapp_click', 'phone_click', 'email_click', 'map_click',
    ];

    public const EVENTS = [
        'nfc_tap', 'qr_scan', 'profile_view',
        'link_click', 'website_click', 'whatsapp_click', 'phone_click', 'email_click', 'map_click',
        'contact_download', 'profile_share',
    ];

    public const SOURCES = ['nfc', 'qr', 'link', 'direct'];

    /** Repeat events from the same visitor inside this window are ignored. */
    private const DEDUPE_MINUTES = [
        'nfc_tap' => 10,
        'qr_scan' => 10,
        'profile_view' => 30,
        'contact_download' => 5,
        'profile_share' => 2,
        'default' => 1,
    ];

    /**
     * Record a profile event. Returns the stored row, or null when it was a
     * duplicate or not countable.
     */
    public function record(NfcCard $card, string $event, Request $request, array $context = []): ?Analytics
    {
        if (!in_array($event, self::EVENTS, true)) {
            return null;
        }

        $landingPage = $card->relationLoaded('landingPage') ? $card->landingPage : $card->landingPage()->first();
        $link = $context['link'] ?? null;
        $source = in_array($context['source'] ?? null, self::SOURCES, true) ? $context['source'] : null;
        $visitor = $this->visitorHash($request);
        $now = Carbon::now();

        $window = self::DEDUPE_MINUTES[$event] ?? self::DEDUPE_MINUTES['default'];
        $duplicate = Analytics::query()
            ->where('visitor_hash', $visitor)
            ->where('nfc_card_id', $card->id)
            ->where('action', $event)
            ->when($link instanceof SocialLink, fn ($q) => $q->where('social_link_id', $link->id))
            ->when(!($link instanceof SocialLink) && !empty($context['target']), fn ($q) => $q->where('target', $this->cleanTarget($context['target'])))
            ->where('created_at', '>=', $now->copy()->subMinutes($window))
            ->exists();
        if ($duplicate) {
            return null;
        }

        $userAgent = (string) $request->userAgent();
        $trackable = $link instanceof SocialLink ? $link : ($landingPage ?: $card);

        return Analytics::create([
            'trackable_type' => get_class($trackable),
            'trackable_id' => $trackable->id,
            'owner_user_id' => $card->user_id,
            'nfc_card_id' => $card->id,
            'landing_page_id' => $landingPage?->id,
            'social_link_id' => $link instanceof SocialLink ? $link->id : null,
            'action' => $event,
            'source' => $source,
            'target' => $this->cleanTarget($context['target'] ?? ($link instanceof SocialLink ? ($link->title ?: $link->platform) : null)),
            'visitor_hash' => $visitor,
            // Raw IP and user agent are not stored for profile events.
            'ip_address' => null,
            'user_agent' => null,
            'device_type' => self::deviceType($userAgent),
            'browser' => self::browser($userAgent),
            'platform' => self::platform($userAgent),
            'referrer' => $this->referrerHost($context['referrer'] ?? $request->headers->get('referer')),
        ]);
    }

    /**
     * Daily-rotating salted hash of IP + user agent: lets us count unique
     * visitors per day and drop reload duplicates without keeping the IP.
     */
    public function visitorHash(Request $request): string
    {
        return hash('sha256', implode('|', [
            config('app.key'),
            now()->format('Y-m-d'),
            $request->ip(),
            (string) $request->userAgent(),
        ]));
    }

    private function cleanTarget($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : mb_substr($value, 0, 120);
    }

    /** Keep only the referrer host (e.g. "linkedin.com"), never the full URL. */
    private function referrerHost(?string $referrer): ?string
    {
        if (!$referrer) {
            return null;
        }
        $host = parse_url($referrer, PHP_URL_HOST);
        if (!$host) {
            return null;
        }
        $host = preg_replace('/^www\./', '', strtolower($host));
        $own = array_filter([
            parse_url((string) config('app.frontend_url'), PHP_URL_HOST),
            parse_url((string) config('app.url'), PHP_URL_HOST),
        ]);
        foreach ($own as $ownHost) {
            if ($host === preg_replace('/^www\./', '', strtolower($ownHost))) {
                return null;
            }
        }

        return mb_substr($host, 0, 255);
    }

    public static function deviceType(string $userAgent): string
    {
        if (preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $userAgent)) {
            return 'tablet';
        }
        if (preg_match('/Mobile|Android|iPhone|iPod|Windows Phone/i', $userAgent)) {
            return 'mobile';
        }

        return $userAgent === '' ? 'unknown' : 'desktop';
    }

    public static function browser(string $userAgent): string
    {
        return match (true) {
            (bool) preg_match('/Edg\//', $userAgent) => 'Edge',
            (bool) preg_match('/SamsungBrowser/', $userAgent) => 'Samsung Internet',
            (bool) preg_match('/OPR\/|Opera/', $userAgent) => 'Opera',
            (bool) preg_match('/Firefox|FxiOS/', $userAgent) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/', $userAgent) => 'Chrome',
            (bool) preg_match('/Safari/', $userAgent) => 'Safari',
            default => 'Other',
        };
    }

    public static function platform(string $userAgent): string
    {
        return match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/', $userAgent) => 'iOS',
            (bool) preg_match('/Android/', $userAgent) => 'Android',
            (bool) preg_match('/Windows/', $userAgent) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/', $userAgent) => 'macOS',
            (bool) preg_match('/Linux/', $userAgent) => 'Linux',
            default => 'Other',
        };
    }
}
