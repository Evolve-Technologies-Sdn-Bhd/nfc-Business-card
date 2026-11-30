<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * System maintenance mode.
 *
 * Two ways to switch it on, both set from Admin → System Configuration → Maintenance:
 *  - Manual: an admin flips it on and it stays on until switched off.
 *  - Scheduled: a start/end window (stored in UTC). It is active only while
 *    "now" is inside the window, and turns itself off when the window ends.
 *
 * While active, only Super Admins (`admin_role = super_admin`) can sign in or use the
 * API. Everyone else gets HTTP 503 with code MAINTENANCE_MODE.
 *
 * Settings live in the same cache store as the other system settings.
 */
class MaintenanceService
{
    public const CACHE_KEY = 'admin_system_settings:maintenance';

    public const DEFAULT_MESSAGE = 'We are performing scheduled maintenance to improve NFCGo. Please check back shortly.';

    public function defaults(): array
    {
        return [
            'manual_enabled' => false,
            'scheduled_enabled' => false,
            'scheduled_start' => null, // ISO-8601 UTC
            'scheduled_end' => null,   // ISO-8601 UTC
            'message' => self::DEFAULT_MESSAGE,
            'allow_public_profiles' => true,
            'updated_by' => null,
            'updated_at' => null,
        ];
    }

    public function settings(): array
    {
        return array_merge($this->defaults(), Cache::get(self::CACHE_KEY, []));
    }

    public function save(array $data, ?User $by = null): array
    {
        $settings = array_merge($this->settings(), $data, [
            'updated_by' => $by ? trim(($by->first_name ?? '') . ' ' . ($by->last_name ?? '')) ?: $by->email : null,
            'updated_at' => now()->toIso8601String(),
        ]);

        Cache::forever(self::CACHE_KEY, $settings);

        return $settings;
    }

    /**
     * Which mode is in force right now: 'manual', 'scheduled' or null (off).
     */
    public function activeMode(?array $settings = null): ?string
    {
        $s = $settings ?? $this->settings();

        if (!empty($s['manual_enabled'])) {
            return 'manual';
        }

        if (!empty($s['scheduled_enabled']) && $s['scheduled_start'] && $s['scheduled_end']) {
            $now = now();
            $start = Carbon::parse($s['scheduled_start']);
            $end = Carbon::parse($s['scheduled_end']);
            if ($now->greaterThanOrEqualTo($start) && $now->lessThan($end)) {
                return 'scheduled';
            }
        }

        return null;
    }

    public function isActive(): bool
    {
        return $this->activeMode() !== null;
    }

    /**
     * Who may get past maintenance mode: Super Admins only.
     */
    public function canBypass(?User $user): bool
    {
        return $user !== null && $user->isSuperAdmin();
    }

    /**
     * Public-safe status for the frontend (maintenance page, login, banners).
     */
    public function publicStatus(): array
    {
        $s = $this->settings();
        $mode = $this->activeMode($s);

        $upcoming = false;
        if ($mode === null && !empty($s['scheduled_enabled']) && $s['scheduled_start'] && $s['scheduled_end']) {
            $upcoming = Carbon::parse($s['scheduled_start'])->isFuture();
        }

        return [
            'active' => $mode !== null,
            'mode' => $mode,
            'message' => $s['message'] ?: self::DEFAULT_MESSAGE,
            // An end time is only meaningful for a scheduled window.
            'starts_at' => ($mode === 'scheduled' || $upcoming) ? $s['scheduled_start'] : null,
            'ends_at' => ($mode === 'scheduled' || $upcoming) ? $s['scheduled_end'] : null,
            'upcoming' => $upcoming,
            'allow_public_profiles' => (bool) $s['allow_public_profiles'],
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * The JSON body returned to blocked requests.
     */
    public function blockedResponse()
    {
        $status = $this->publicStatus();

        $response = response()->json([
            'success' => false,
            'code' => 'MAINTENANCE_MODE',
            'message' => $status['message'],
            'maintenance' => $status,
        ], 503);

        if ($status['ends_at']) {
            $seconds = max(60, Carbon::parse($status['ends_at'])->diffInSeconds(now(), true));
            $response->headers->set('Retry-After', (string) (int) $seconds);
        }

        return $response;
    }
}
