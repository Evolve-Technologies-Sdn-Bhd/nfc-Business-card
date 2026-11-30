<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Durable store for admin System Configuration groups (general, brand,
 * payment, invoice, ...).
 *
 * These groups previously lived only in Cache::forever(), so `cache:clear`,
 * a cache-driver change or a logo upload (which forgot the "general" key)
 * silently wiped company details and payment configuration. Existing cached
 * values are copied in here so nothing an admin already saved is lost.
 */
return new class extends Migration
{
    private const LEGACY_PREFIX = 'admin_system_settings:';
    private const GROUPS = ['general', 'brand', 'payment', 'email', 'appearance', 'invoice'];

    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (self::GROUPS as $group) {
            try {
                $legacy = Cache::get(self::LEGACY_PREFIX . $group);
            } catch (\Throwable $e) {
                $legacy = null;
            }

            if (is_array($legacy) && !empty($legacy)) {
                \DB::table('system_settings')->insert([
                    'key' => $group,
                    'value' => json_encode($legacy),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
