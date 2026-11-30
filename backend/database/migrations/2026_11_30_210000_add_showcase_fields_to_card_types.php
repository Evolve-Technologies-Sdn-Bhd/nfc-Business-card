<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets the homepage "Premium card materials" section come from card_types:
 * optional front/back photos, a badge, the CSS finish used when there is no
 * photo, and whether the type is shown on the homepage at all (independent of
 * whether it can be ordered yet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_types', function (Blueprint $table) {
            $table->string('front_image_url')->nullable()->after('price');
            $table->string('back_image_url')->nullable()->after('front_image_url');
            $table->string('badge', 50)->nullable()->after('back_image_url');
            $table->string('finish', 20)->default('pvc')->after('badge');
            $table->boolean('show_on_homepage')->default(true)->after('is_default');
        });

        // Match what the homepage showed before it was linked to this table.
        $seed = [
            'classic-pvc' => ['badge' => 'Most Popular', 'finish' => 'pvc', 'sort_order' => 1],
            'premium-metal' => ['badge' => 'Premium', 'finish' => 'metal', 'sort_order' => 2],
            'eco-bamboo' => ['badge' => 'Eco-Friendly', 'finish' => 'bamboo', 'sort_order' => 3],
        ];
        foreach ($seed as $slug => $values) {
            DB::table('card_types')->where('slug', $slug)->update($values);
        }
        DB::table('card_types')->where('slug', 'premium-metal')
            ->update(['description' => 'Luxurious brushed metal with laser engraving. Unforgettable in hand.']);
    }

    public function down(): void
    {
        Schema::table('card_types', function (Blueprint $table) {
            $table->dropColumn(['front_image_url', 'back_image_url', 'badge', 'finish', 'show_on_homepage']);
        });
    }
};
