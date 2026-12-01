<?php

use App\Models\SystemSetting;
use App\Services\PaymentSettings;
use Illuminate\Database\Migrations\Migration;

/**
 * The old admin Payment Settings form stored the Fiuu merchant ID, verify key
 * and secret key in plain text even though the gateway only ever reads them
 * from the environment. Remove them; the old "fiuu_enabled" switch is kept as
 * the new "online_payment_enabled" so admin choices carry over.
 */
return new class extends Migration
{
    public function up(): void
    {
        SystemSetting::flushMemo();
        $payment = SystemSetting::getGroup('payment');
        if (empty($payment)) {
            return;
        }

        if (!array_key_exists('online_payment_enabled', $payment) && array_key_exists('fiuu_enabled', $payment)) {
            $payment['online_payment_enabled'] = (bool) $payment['fiuu_enabled'];
        }

        foreach (array_merge(PaymentSettings::SECRET_KEYS, ['fiuu_enabled', 'ewallet_duitnow']) as $key) {
            unset($payment[$key]);
        }

        SystemSetting::putGroup('payment', $payment);
    }

    public function down(): void
    {
        // Secrets are intentionally not restored.
    }
};
