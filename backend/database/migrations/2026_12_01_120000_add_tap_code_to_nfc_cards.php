<?php

use App\Models\NfcCard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A short, permanent code per card for the URL written on the NFC chip
 * (/t/{tap_code}). Unlike the profile URL it never changes when the owner
 * renames their profile, so a locked chip keeps working for the card's life.
 * Every existing card gets a code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfc_cards', function (Blueprint $table) {
            $table->string('tap_code', 12)->nullable()->unique()->after('nfc_card_id');
        });

        DB::table('nfc_cards')->whereNull('tap_code')->orderBy('id')->select('id')->chunkById(200, function ($cards) {
            foreach ($cards as $card) {
                DB::table('nfc_cards')->where('id', $card->id)->update(['tap_code' => NfcCard::generateTapCode()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('nfc_cards', function (Blueprint $table) {
            $table->dropUnique(['tap_code']);
            $table->dropColumn('tap_code');
        });
    }
};
