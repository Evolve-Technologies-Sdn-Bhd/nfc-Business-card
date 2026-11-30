<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Physical card types (material + unit price) the customer picks at checkout,
 * and the single-row checkout settings (flat shipping fee, max quantity).
 * Both are managed by admins under Configuration → Plan Pricing and replace
 * the CHECKOUT_* env values, which now only seed the initial rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('material')->nullable();
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('checkout_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('shipping_fee', 10, 2)->default(0);
            $table->string('shipping_label')->nullable();
            $table->unsignedInteger('max_card_quantity')->default(5);
            $table->timestamps();
        });

        $now = now();

        // Classic PVC keeps today's card price so existing checkouts don't change.
        // The other materials start inactive until an admin confirms their price.
        DB::table('card_types')->insert([
            [
                'name' => 'Classic PVC',
                'slug' => 'classic-pvc',
                'material' => 'PVC',
                'description' => 'Durable, affordable and perfect for everyday professional use.',
                'price' => (float) config('payment.checkout.card_unit_price', 15.00),
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Eco Bamboo',
                'slug' => 'eco-bamboo',
                'material' => 'Bamboo',
                'description' => 'Sustainable wood-grain finish. Perfect for eco-conscious brands.',
                'price' => 59.00,
                'is_active' => false,
                'is_default' => false,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Premium Metal',
                'slug' => 'premium-metal',
                'material' => 'Metal',
                'description' => 'Luxurious brushed metal with laser engraving.',
                'price' => 89.00,
                'is_active' => false,
                'is_default' => false,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('checkout_settings')->insert([
            'shipping_fee' => (float) config('payment.checkout.shipping_fee', 5.00),
            'shipping_label' => 'Standard delivery (5-7 business days)',
            'max_card_quantity' => (int) config('payment.checkout.max_card_quantity', 5),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_settings');
        Schema::dropIfExists('card_types');
    }
};
