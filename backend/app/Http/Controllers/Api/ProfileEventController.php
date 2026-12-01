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
            // The tap was already counted by POST /tap/{code}; record the view only.
            'arrival_recorded' => 'nullable|boolean',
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

        if ($this->isOwner($card)) {
            return response()->json(['success' => true, 'tracked' => false, 'reason' => 'owner']);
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
        if ($event === 'profile_view' && !$request->boolean('arrival_recorded')) {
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

    /**
     * POST /api/tap/{code} — the card's permanent link /t/{code}.
     *
     * The NFC chip opens /t/{code}; the printed QR code opens /t/{code}?via=qr
     * (sent here as via=qr), so taps and scans stay separate metrics. The
     * arrival is counted here on the server (one per visitor per 10 minutes,
     * never the card owner's own), then the visitor is sent to the card's
     * current profile. The code never changes when the owner renames their
     * profile, so a locked chip or printed QR keeps working.
     */
    public function tap(Request $request, string $code)
    {
        $card = NfcCard::with('landingPage')->where('tap_code', strtoupper(trim($code)))->first();
        $page = $card?->landingPage;

        if (!$card) {
            return response()->json(['success' => false, 'reason' => 'unknown', 'message' => 'This card link is not recognised.'], 404);
        }
        if (!$page || !$page->is_active || ($card->is_digital && $card->status !== 'active') || in_array($card->status, ['cancelled', 'rejected'], true)) {
            return response()->json(['success' => false, 'reason' => 'inactive', 'message' => 'This card is not active right now.'], 410);
        }

        $viaQr = strtolower((string) $request->input('via')) === 'qr';
        $counted = false;
        if (!$this->isOwner($card)) {
            $counted = $viaQr
                ? (bool) $this->tracker->record($card, 'qr_scan', $request, ['source' => 'qr'])
                : (bool) $this->tracker->record($card, 'nfc_tap', $request, ['source' => 'nfc']);
            if ($counted && !$viaQr) {
                $this->touchTag($card);
            }
        }

        return response()->json([
            'success' => true,
            'counted' => $counted,
            'via' => $viaQr ? 'qr' : 'nfc',
            'profile_path' => $card->public_url,
        ]);
    }

    /** The signed-in visitor owns this card (bearer token sent by the app). */
    private function isOwner(NfcCard $card): bool
    {
        $viewer = auth('sanctum')->user();

        return $viewer && (int) $viewer->id === (int) $card->user_id;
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
