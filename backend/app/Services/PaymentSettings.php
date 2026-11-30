<?php

namespace App\Services;

use App\Models\SystemSetting;

/**
 * Admin-managed, non-secret payment configuration layered over config/payment.php.
 *
 * Gateway credentials (Fiuu merchant ID, verify key, secret key, sandbox flag)
 * stay in the environment and are read through config(); they are never stored
 * here or returned by the API. What admins control:
 *   - whether online payment (Fiuu: card / FPX / DuitNow / e-wallet) is offered
 *   - whether manual bank transfer is offered, and the account shown to customers
 *   - which e-wallets are listed
 *   - customer-facing payment instructions
 * A method is offered only when BOTH the environment and the admin allow it.
 */
class PaymentSettings
{
    public const ONLINE_RAILS = ['card', 'fpx', 'duitnow', 'ewallet'];

    /** Keys that must never be persisted from the admin form. */
    public const SECRET_KEYS = ['fiuu_merchant_id', 'fiuu_verify_key', 'fiuu_secret_key', 'fiuu_environment'];

    public static function defaults(): array
    {
        return [
            'online_payment_enabled' => true,
            'bank_transfer_enabled' => true,
            'bank_name' => '',
            'bank_account_name' => '',
            'bank_account_number' => '',
            'bank_swift' => '',
            'ewallet_tng' => true,
            'ewallet_grabpay' => true,
            'ewallet_boost' => true,
            'ewallet_shopeepay' => true,
            'payment_instructions' => '',
        ];
    }

    public function all(): array
    {
        $saved = SystemSetting::getGroup('payment');

        // Older saves used "fiuu_enabled" for the online-payment switch.
        if (!array_key_exists('online_payment_enabled', $saved) && array_key_exists('fiuu_enabled', $saved)) {
            $saved['online_payment_enabled'] = (bool) $saved['fiuu_enabled'];
        }

        $data = array_merge(self::defaults(), array_intersect_key($saved, self::defaults()));

        return $data;
    }

    /** Whether the gateway itself is configured in the environment. */
    public function gatewayConfigured(): bool
    {
        return (bool) config('payment.providers.fiuu.enabled')
            && !empty(config('payment.providers.fiuu.merchant_id'))
            && !empty(config('payment.providers.fiuu.verify_key'));
    }

    public function isRailEnabled(string $rail): bool
    {
        if (!config("payment.rails.{$rail}.enabled")) {
            return false;
        }

        $settings = $this->all();

        if (in_array($rail, self::ONLINE_RAILS, true)) {
            return (bool) $settings['online_payment_enabled'];
        }

        if ($rail === 'manual_bank') {
            return (bool) $settings['bank_transfer_enabled'] && count($this->bankAccounts()) > 0;
        }

        return true;
    }

    public function isWalletEnabled(string $wallet): bool
    {
        $settings = $this->all();

        return (bool) ($settings['ewallet_' . $wallet] ?? true);
    }

    /**
     * Bank accounts customers transfer to: the admin-configured account when
     * one is set, otherwise the environment accounts that have a number.
     */
    public function bankAccounts(): array
    {
        $settings = $this->all();

        if (trim((string) $settings['bank_account_number']) !== '') {
            return [[
                'bank_name' => $settings['bank_name'],
                'account_name' => $settings['bank_account_name'],
                'account_number' => $settings['bank_account_number'],
                'swift' => $settings['bank_swift'] ?: null,
            ]];
        }

        return array_values(array_filter(
            config('payment.rails.manual_bank.accounts', []),
            fn ($account) => !empty($account['account_number'])
        ));
    }

    public function instructions(): string
    {
        return (string) $this->all()['payment_instructions'];
    }

    /**
     * Read-only gateway status for the admin page. Values are masked.
     */
    public function gatewayStatus(): array
    {
        $merchant = (string) config('payment.providers.fiuu.merchant_id', '');

        return [
            'provider' => 'Fiuu (Razer Merchant Services)',
            'source' => 'environment',
            'enabled_in_environment' => (bool) config('payment.providers.fiuu.enabled'),
            'environment' => config('payment.providers.fiuu.sandbox', true) ? 'sandbox' : 'production',
            'merchant_id_masked' => self::mask($merchant),
            'verify_key_set' => !empty(config('payment.providers.fiuu.verify_key')),
            'secret_key_set' => !empty(config('payment.providers.fiuu.secret_key')),
            'configured' => $this->gatewayConfigured(),
            'env_keys' => ['FIUU_ENABLED', 'FIUU_MERCHANT_ID', 'FIUU_VERIFY_KEY', 'FIUU_SECRET_KEY', 'FIUU_SANDBOX'],
        ];
    }

    public static function mask(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (strlen($value) <= 4) {
            return str_repeat('•', strlen($value));
        }

        return str_repeat('•', max(strlen($value) - 4, 4)) . substr($value, -4);
    }
}
