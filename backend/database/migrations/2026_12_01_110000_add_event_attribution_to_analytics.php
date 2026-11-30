<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attribute every analytics event directly to its card, profile and owner.
 *
 * Events were stored against four different "trackable" models (NfcTag,
 * NfcCard, LandingPage, SocialLink), so dashboards that filtered on one of
 * them silently missed the rest. The new columns let every query filter by
 * owner / card with an index, whatever produced the event.
 *
 * visitor_hash is a salted, daily-rotating hash used to count unique visitors
 * and to suppress reload duplicates without keeping raw IP addresses for new
 * profile events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('analytics', function (Blueprint $table) {
            $table->unsignedBigInteger('owner_user_id')->nullable()->after('trackable_id');
            $table->unsignedBigInteger('nfc_card_id')->nullable()->after('owner_user_id');
            $table->unsignedBigInteger('landing_page_id')->nullable()->after('nfc_card_id');
            $table->unsignedBigInteger('social_link_id')->nullable()->after('landing_page_id');
            $table->string('source', 20)->nullable()->after('action');
            $table->string('target', 255)->nullable()->after('source');
            $table->string('visitor_hash', 64)->nullable()->after('target');

            $table->index(['owner_user_id', 'action', 'created_at'], 'analytics_owner_action_time');
            $table->index(['nfc_card_id', 'action', 'created_at'], 'analytics_card_action_time');
            $table->index(['visitor_hash', 'nfc_card_id', 'action', 'created_at'], 'analytics_dedupe');
        });

        // Backfill: card-level events.
        DB::table('analytics')
            ->where('trackable_type', 'App\\Models\\NfcCard')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $card = DB::table('nfc_cards')->where('id', $row->trackable_id)->first(['id', 'user_id']);
                    if ($card) {
                        DB::table('analytics')->where('id', $row->id)->update([
                            'nfc_card_id' => $card->id,
                            'owner_user_id' => $card->user_id,
                            'source' => $row->action === 'nfc_tap' ? 'nfc' : null,
                        ]);
                    }
                }
            });

        // Tag-level events (physical chip taps).
        DB::table('analytics')
            ->where('trackable_type', 'App\\Models\\NfcTag')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $tag = DB::table('nfc_tags')->where('id', $row->trackable_id)->first(['id', 'user_id', 'nfc_card_id']);
                    // nfc_tags.nfc_card_id holds the card's string reference (NFC-...), not its id.
                    $card = $tag ? DB::table('nfc_cards')->where('nfc_card_id', $tag->nfc_card_id)->first(['id', 'user_id']) : null;
                    if ($tag) {
                        DB::table('analytics')->where('id', $row->id)->update([
                            'nfc_card_id' => $card?->id,
                            'owner_user_id' => $card?->user_id ?? $tag->user_id,
                            'source' => 'nfc',
                        ]);
                    }
                }
            });

        // Profile views.
        DB::table('analytics')
            ->where('trackable_type', 'App\\Models\\LandingPage')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $page = DB::table('landing_pages')->where('id', $row->trackable_id)->first(['id', 'nfc_card_id']);
                    $card = $page ? DB::table('nfc_cards')->where('id', $page->nfc_card_id)->first(['id', 'user_id']) : null;
                    if ($page) {
                        DB::table('analytics')->where('id', $row->id)->update([
                            'landing_page_id' => $page->id,
                            'nfc_card_id' => $card?->id,
                            'owner_user_id' => $card?->user_id,
                            'action' => $row->action === 'landing_page_view' ? 'profile_view' : $row->action,
                        ]);
                    }
                }
            });

        // Link clicks.
        DB::table('analytics')
            ->where('trackable_type', 'App\\Models\\SocialLink')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $link = DB::table('social_links')->where('id', $row->trackable_id)->first(['id', 'landing_page_id', 'platform', 'title']);
                    $page = $link ? DB::table('landing_pages')->where('id', $link->landing_page_id)->first(['id', 'nfc_card_id']) : null;
                    $card = $page ? DB::table('nfc_cards')->where('id', $page->nfc_card_id)->first(['id', 'user_id']) : null;
                    if ($link) {
                        DB::table('analytics')->where('id', $row->id)->update([
                            'social_link_id' => $link->id,
                            'landing_page_id' => $page?->id,
                            'nfc_card_id' => $card?->id,
                            'owner_user_id' => $card?->user_id,
                            'target' => mb_substr($link->title ?: $link->platform ?: 'Link', 0, 255),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('analytics', function (Blueprint $table) {
            $table->dropIndex('analytics_owner_action_time');
            $table->dropIndex('analytics_card_action_time');
            $table->dropIndex('analytics_dedupe');
            $table->dropColumn(['owner_user_id', 'nfc_card_id', 'landing_page_id', 'social_link_id', 'source', 'target', 'visitor_hash']);
        });
    }
};
