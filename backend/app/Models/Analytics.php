<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Analytics extends Model
{
    use HasFactory;

    protected $fillable = [
        'trackable_type',
        'trackable_id',
        'owner_user_id',
        'nfc_card_id',
        'landing_page_id',
        'social_link_id',
        'action',
        'source',
        'target',
        'visitor_hash',
        'ip_address',
        'user_agent',
        'device_type',
        'browser',
        'platform',
        'country',
        'city',
        'referrer',
        'data',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    public function trackable()
    {
        return $this->morphTo();
    }

    /**
     * Fill card / profile / owner attribution for writers that only set the
     * trackable (legacy tap and click endpoints), so every event is visible
     * to the owner- and card-based dashboard queries.
     */
    protected static function booted(): void
    {
        static::creating(function (Analytics $event) {
            if ($event->action === 'landing_page_view') {
                $event->action = 'profile_view';
            }
            if ($event->nfc_card_id && $event->owner_user_id) {
                return;
            }

            try {
                $card = null;
                switch ($event->trackable_type) {
                    case NfcCard::class:
                        $card = NfcCard::find($event->trackable_id);
                        break;
                    case NfcTag::class:
                        $tag = NfcTag::find($event->trackable_id);
                        $card = $tag?->nfcCard;
                        $event->owner_user_id ??= $tag?->user_id;
                        $event->source ??= 'nfc';
                        break;
                    case LandingPage::class:
                        $page = LandingPage::find($event->trackable_id);
                        $event->landing_page_id ??= $page?->id;
                        $card = $page?->nfcCard;
                        break;
                    case SocialLink::class:
                        $link = SocialLink::find($event->trackable_id);
                        $event->social_link_id ??= $link?->id;
                        $event->landing_page_id ??= $link?->landing_page_id;
                        $card = $link?->landingPage?->nfcCard;
                        break;
                }

                if ($card) {
                    $event->nfc_card_id ??= $card->id;
                    $event->owner_user_id ??= $card->user_id;
                }
            } catch (\Throwable $e) {
                // Attribution is best effort; never block the write.
            }
        });
    }

    public function scopeByAction($query, $action)
    {
        return $query->where('action', $action);
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    public function scopeByTrackable($query, $trackableType, $trackableId)
    {
        return $query->where('trackable_type', $trackableType)
                    ->where('trackable_id', $trackableId);
    }
}
