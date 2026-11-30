<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NfcCard;
use App\Models\SocialLink;
use App\Services\AnalyticsTracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * POST /api/profile-events — public, called by the profile page.
 *
 * profile_view carries how the visitor arrived (source=nfc|qr|link|direct).
 * An NFC arrival records one nfc_tap and one profile_view; a QR arrival one
 * qr_scan and one profile_view. Clicks are counted only when the owner's
 * Click Analytics is on (plan + owner switch), as before.
 */
class ProfileEventController extends Controller
{
    public function __construct(private AnalyticsTracker $tracker)
    {
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'card_id' => 'required|integer',
            'event' => 'required|string|in:' . implode(',', AnalyticsTracker::EVENTS),
            'source' => 'nullable|string|in:' . implode(',', AnalyticsTracker::SOURCES),
            'target' => 'nullable|string|max:120',
            'link_id' => 'nullable|integer',
            'referrer' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $card = NfcCard::with('landingPage')->find($request->integer('card_id'));
        $landingPage = $card?->landingPage;

        // Only a live profile is countable; answer quietly otherwise so the
        // page never shows an error to a visitor.
        if (!$card || !$landingPage || !$landingPage->is_active || ($card->is_digital && $card->status !== 'active')) {
            return response()->json(['success' => true, 'tracked' => false]);
        }

        $event = $request->input('event');
        // Arrival events are derived from profile_view's source, never sent directly,
        // so a crafted request cannot inflate taps without a view.
        if (in_array($event, AnalyticsTracker::ARRIVAL_EVENTS, true)) {
            return response()->json(['success' => true, 'tracked' => false]);
        }

        $link = null;
        if ($request->filled('link_id')) {
            $link = SocialLink::where('id', $request->integer('link_id'))
                ->where('landing_page_id', $landingPage->id)
                ->where('is_active', true)
                ->first();
            if (!$link) {
                return response()->json(['success' => true, 'tracked' => false]);
            }
        }

        if (in_array($event, AnalyticsTracker::CLICK_EVENTS, true)
            && !NfcCardController::linkSettings($card, $landingPage)['click_tracking']) {
            return response()->json(['success' => true, 'tracked' => false]);
        }

        $context = [
            'source' => $request->input('source'),
            'target' => $request->input('target'),
            'link' => $link,
            'referrer' => $request->input('referrer'),
        ];

        $recorded = [];
        if ($event === 'profile_view') {
            $arrival = match ($request->input('source')) {
                'nfc' => 'nfc_tap',
                'qr' => 'qr_scan',
                default => null,
            };
            if ($arrival && $this->tracker->record($card, $arrival, $request, $context)) {
                $recorded[] = $arrival;
                if ($arrival === 'nfc_tap') {
                    $this->touchTag($card);
                }
            }
        }

        if ($this->tracker->record($card, $event, $request, $context)) {
            $recorded[] = $event;
            if ($link && $event === 'link_click') {
                $link->incrementClickCount();
            }
        }

        return response()->json(['success' => true, 'tracked' => !empty($recorded), 'events' => $recorded]);
    }

    /** Keep the physical tag's own counters in step with real taps. */
    private function touchTag(NfcCard $card): void
    {
        $tag = $card->nfcTag;
        if ($tag && $tag->status === 'active') {
            $tag->increment('tap_count');
            $tag->forceFill(['last_tapped_at' => now()])->save();
        }
    }
}
