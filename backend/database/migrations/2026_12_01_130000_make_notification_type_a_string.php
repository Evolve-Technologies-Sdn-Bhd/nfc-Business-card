<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * notifications.type was a MySQL ENUM frozen at the types known in Nov 2025.
 * NotificationService has gained many types since (payment verified, refunds,
 * subscription ending / ended / renewed, …), and on MySQL in strict mode an
 * insert with a type outside the ENUM fails, so those notifications were
 * never stored. The service's TEMPLATES list is what decides valid types, so
 * the column only needs to hold the name.
 *
 * SQLite (local/tests) never had the ENUM restriction enforced.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE notifications MODIFY type VARCHAR(64) NOT NULL');
    }

    public function down(): void
    {
        // Deliberately not narrowed back to the ENUM: rows written since would
        // be truncated or rejected.
    }
};
