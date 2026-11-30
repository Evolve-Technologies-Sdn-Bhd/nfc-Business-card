<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link a card template to the card-designer design it was rendered from, so
 * saving the design can re-render the template automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('card_templates', 'card_design_id')) {
            return;
        }

        Schema::table('card_templates', function (Blueprint $table) {
            $table->unsignedBigInteger('card_design_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('card_templates', 'card_design_id')) {
            return;
        }

        Schema::table('card_templates', function (Blueprint $table) {
            $table->dropIndex(['card_design_id']);
            $table->dropColumn('card_design_id');
        });
    }
};
