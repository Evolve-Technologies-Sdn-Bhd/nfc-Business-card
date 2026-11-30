<?php

namespace App\Services;

use App\Models\Analytics;
use App\Models\NfcCard;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds the profile analytics dashboard from recorded events only.
 *
 * Nothing here is estimated: metrics that cannot be measured from the stored
 * events (e.g. unique visitors before visitor hashing existed) are reported as
 * null together with the date from which they are measurable.
 */
class AnalyticsSummaryService
{
    private const CONTACT_EVENTS = [
        'whatsapp_click' => 'WhatsApp',
        'phone_click' => 'Phone',
        'email_click' => 'Email',
        'website_click' => 'Website',
        'map_click' => 'Map / address',
        'link_click' => 'Social & links',
        'contact_download' => 'Saved contact',
        'profile_share' => 'Shared profile',
    ];

    private const INTERACTION_EVENTS = [
        'link_click', 'website_click', 'whatsapp_click', 'phone_click', 'email_click', 'map_click',
        'contact_download', 'profile_share',
    ];

    /**
     * @param Collection<int, NfcCard> $cards   cards in scope (already authorised)
     */
    public function summarize(Collection $cards, Carbon $from, Carbon $to, string $tz, string $granularity): array
    {
        $cardIds = $cards->pluck('id')->all();
        $fromUtc = $from->copy()->utc();
        $toUtc = $to->copy()->utc();
        $span = $from->diffInSeconds($to);
        $prevFromUtc = $fromUtc->copy()->subSeconds($span + 1);
        $prevToUtc = $fromUtc->copy()->subSecond();

        $current = $this->events($cardIds, $fromUtc, $toUtc);
        $previous = $this->events($cardIds, $prevFromUtc, $prevToUtc);

        $totals = $this->totals($current);
        $previousTotals = $this->totals($previous);

        $firstHashed = Analytics::whereIn('nfc_card_id', $cardIds)->whereNotNull('visitor_hash')->min('created_at');

        return [
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'timezone' => $tz,
                'granularity' => $granularity,
            ],
            'totals' => $totals,
            'previous' => $previousTotals,
            'change' => $this->changes($totals, $previousTotals),
            'unique_visitors_measured_since' => $firstHashed ? Carbon::parse($firstHashed)->setTimezone($tz)->toDateString() : null,
            'series' => $this->series($current, $from, $to, $tz, $granularity),
            'devices' => $this->breakdown($current->where('action', 'profile_view'), 'device_type', 'Unknown'),
            'arrival_sources' => $this->arrivalSources($current),
            'referrers' => $this->referrers($current),
            'contact_breakdown' => $this->contactBreakdown($current),
            'top_links' => $this->topLinks($current),
            'cards' => $this->cardPerformance($cards, $current, $cardIds),
            'recent' => $this->recent($cardIds, $tz),
            'has_any_data' => Analytics::whereIn('nfc_card_id', $cardIds)->exists(),
        ];
    }

    private function events(array $cardIds, Carbon $from, Carbon $to): Collection
    {
        if (empty($cardIds)) {
            return collect();
        }

        return Analytics::query()
            ->whereIn('nfc_card_id', $cardIds)
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'action', 'source', 'target', 'social_link_id', 'nfc_card_id', 'device_type', 'referrer', 'visitor_hash', 'created_at']);
    }

    private function totals(Collection $events): array
    {
        $count = fn (string $action) => $events->where('action', $action)->count();
        $views = $events->where('action', 'profile_view');
        $hashedViews = $views->whereNotNull('visitor_hash');

        $interactions = $events->whereIn('action', self::INTERACTION_EVENTS);
        $visitorsWithView = $hashedViews->pluck('visitor_hash')->unique();
        $visitorsInteracting = $interactions->whereNotNull('visitor_hash')->pluck('visitor_hash')->unique()
            ->intersect($visitorsWithView);

        return [
            'nfc_taps' => $count('nfc_tap'),
            'qr_scans' => $count('qr_scan'),
            'profile_views' => $views->count(),
            // Only views recorded with a visitor hash can be de-duplicated.
            'unique_visitors' => $hashedViews->isEmpty() ? null : $visitorsWithView->count(),
            'link_clicks' => $count('link_click') + $count('website_click'),
            'whatsapp_clicks' => $count('whatsapp_click'),
            'phone_clicks' => $count('phone_click'),
            'email_clicks' => $count('email_click'),
            'map_clicks' => $count('map_click'),
            'contact_downloads' => $count('contact_download'),
            'shares' => $count('profile_share'),
            'interactions' => $interactions->count(),
            // Share of identifiable visitors who did at least one thing on the profile.
            'engagement_rate' => $visitorsWithView->count() > 0
                ? round($visitorsInteracting->count() / $visitorsWithView->count() * 100, 1)
                : null,
        ];
    }

    private function changes(array $current, array $previous): array
    {
        $out = [];
        foreach ($current as $key => $value) {
            $before = $previous[$key] ?? null;
            $out[$key] = (is_numeric($value) && is_numeric($before) && $before > 0 && $key !== 'engagement_rate')
                ? round(($value - $before) / $before * 100, 1)
                : null;
        }

        return $out;
    }

    private function series(Collection $events, Carbon $from, Carbon $to, string $tz, string $granularity): array
    {
        $buckets = [];
        $cursor = $from->copy()->setTimezone($tz);
        $end = $to->copy()->setTimezone($tz);
        $cursor = match ($granularity) {
            'week' => $cursor->startOfWeek(Carbon::MONDAY),
            'month' => $cursor->startOfMonth(),
            default => $cursor->startOfDay(),
        };

        $guard = 0;
        while ($cursor->lte($end) && $guard++ < 400) {
            $key = $this->bucketKey($cursor, $granularity);
            $buckets[$key] = [
                'bucket' => $key,
                'label' => $this->bucketLabel($cursor, $granularity),
                'nfc_taps' => 0,
                'qr_scans' => 0,
                'profile_views' => 0,
                'interactions' => 0,
            ];
            $cursor = match ($granularity) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
                default => $cursor->addDay(),
            };
        }

        foreach ($events as $event) {
            $local = Carbon::parse($event->created_at)->setTimezone($tz);
            $key = $this->bucketKey(match ($granularity) {
                'week' => $local->copy()->startOfWeek(Carbon::MONDAY),
                'month' => $local->copy()->startOfMonth(),
                default => $local->copy()->startOfDay(),
            }, $granularity);
            if (!isset($buckets[$key])) {
                continue;
            }
            match (true) {
                $event->action === 'nfc_tap' => $buckets[$key]['nfc_taps']++,
                $event->action === 'qr_scan' => $buckets[$key]['qr_scans']++,
                $event->action === 'profile_view' => $buckets[$key]['profile_views']++,
                in_array($event->action, self::INTERACTION_EVENTS, true) => $buckets[$key]['interactions']++,
                default => null,
            };
        }

        return array_values($buckets);
    }

    private function bucketKey(Carbon $date, string $granularity): string
    {
        return match ($granularity) {
            'month' => $date->format('Y-m'),
            default => $date->format('Y-m-d'),
        };
    }

    private function bucketLabel(Carbon $date, string $granularity): string
    {
        return match ($granularity) {
            'week' => 'Week of ' . $date->format('j M'),
            'month' => $date->format('M Y'),
            default => $date->format('j M'),
        };
    }

    private function breakdown(Collection $events, string $field, string $unknown): array
    {
        $total = $events->count();

        return $events->groupBy(fn ($e) => $e->{$field} ?: $unknown)
            ->map(fn ($group, $key) => [
                'label' => ucfirst((string) $key),
                'count' => $group->count(),
                'percentage' => $total > 0 ? round($group->count() / $total * 100, 1) : 0,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    private function arrivalSources(Collection $events): array
    {
        $views = $events->where('action', 'profile_view');
        $total = $views->count();
        $labels = ['nfc' => 'NFC tap', 'qr' => 'QR code', 'link' => 'Shared link', 'direct' => 'Direct / typed'];

        return $views->groupBy(fn ($e) => $e->source ?: 'unknown')
            ->map(fn ($group, $key) => [
                'key' => $key,
                'label' => $labels[$key] ?? 'Not recorded',
                'count' => $group->count(),
                'percentage' => $total > 0 ? round($group->count() / $total * 100, 1) : 0,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    private function referrers(Collection $events): array
    {
        return $events->where('action', 'profile_view')
            ->whereNotNull('referrer')
            ->groupBy('referrer')
            ->map(fn ($group, $host) => ['label' => $host, 'count' => $group->count()])
            ->sortByDesc('count')
            ->take(5)
            ->values()
            ->all();
    }

    private function contactBreakdown(Collection $events): array
    {
        $rows = [];
        foreach (self::CONTACT_EVENTS as $action => $label) {
            $rows[] = ['key' => $action, 'label' => $label, 'count' => $events->where('action', $action)->count()];
        }

        return $rows;
    }

    private function topLinks(Collection $events): array
    {
        return $events->whereIn('action', ['link_click', 'website_click'])
            ->groupBy(fn ($e) => ($e->social_link_id ? 'l' . $e->social_link_id : 't' . ($e->target ?: $e->action)))
            ->map(fn ($group) => [
                'label' => $group->first()->target ?: ($group->first()->action === 'website_click' ? 'Website' : 'Link'),
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->take(8)
            ->values()
            ->all();
    }

    private function cardPerformance(Collection $cards, Collection $events, array $cardIds): array
    {
        $byCard = $events->groupBy('nfc_card_id');
        $lastTaps = Analytics::whereIn('nfc_card_id', $cardIds)
            ->where('action', 'nfc_tap')
            ->selectRaw('nfc_card_id, MAX(created_at) as last_tap')
            ->groupBy('nfc_card_id')
            ->pluck('last_tap', 'nfc_card_id');

        return $cards->map(function (NfcCard $card) use ($byCard, $lastTaps) {
            $events = $byCard->get($card->id, collect());

            return [
                'id' => $card->id,
                'reference' => $card->nfc_card_id,
                'label' => trim(($card->card_owner ?: 'Card') . ' · ' . ($card->is_digital ? 'Digital' : 'Physical')),
                'is_digital' => (bool) $card->is_digital,
                'status' => $card->status,
                'nfc_taps' => $events->where('action', 'nfc_tap')->count(),
                'qr_scans' => $events->where('action', 'qr_scan')->count(),
                'profile_views' => $events->where('action', 'profile_view')->count(),
                'interactions' => $events->whereIn('action', self::INTERACTION_EVENTS)->count(),
                'last_tap_at' => isset($lastTaps[$card->id]) ? Carbon::parse($lastTaps[$card->id])->toIso8601String() : null,
            ];
        })
            ->sortByDesc(fn ($row) => [$row['nfc_taps'], $row['profile_views']])
            ->values()
            ->all();
    }

    private function recent(array $cardIds, string $tz): array
    {
        if (empty($cardIds)) {
            return [];
        }

        return Analytics::whereIn('nfc_card_id', $cardIds)
            ->latest('created_at')
            ->limit(15)
            ->get(['action', 'source', 'target', 'device_type', 'nfc_card_id', 'created_at'])
            ->map(fn ($e) => [
                'action' => $e->action,
                'source' => $e->source,
                'target' => $e->target,
                'device' => $e->device_type,
                'card_id' => $e->nfc_card_id,
                'at' => Carbon::parse($e->created_at)->setTimezone($tz)->toIso8601String(),
            ])
            ->all();
    }
}
