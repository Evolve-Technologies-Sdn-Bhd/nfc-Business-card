<?php

namespace App\Http\Middleware;

use App\Services\MaintenanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks every API request from anyone but Super Admins while maintenance mode is on
 * (manual or inside a scheduled window). See MaintenanceService.
 */
class CheckMaintenanceMode
{
    /**
     * Always reachable, even during maintenance. Login and OAuth exchange do
     * their own check so that Super Admins can still sign in.
     */
    protected array $alwaysOpen = [
        'api/maintenance/status',
        'api/system-settings/brand/public',
        'api/login',
        'api/logout',
        'api/me',
        'api/auth/*',
        'api/password-reset*',
        'api/verify-reset-token/*',
        'api/legal/*',
        // Payment gateway + automation callbacks must keep landing.
        'api/webhooks/*',
    ];

    /**
     * Visitor-facing profile endpoints (someone tapping an NFC card). Kept open
     * when the admin leaves "Keep public profiles online" switched on.
     */
    protected array $publicProfile = [
        'api/nfc-cards/*/landing-page',
        'api/nfc-cards/*/track-tap',
        'api/nfc-cards/*/contact',
        'api/links/*/click',
        'api/analytics/track',
        'api/nfc/tap/*',
    ];

    public function __construct(protected MaintenanceService $maintenance)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $settings = $this->maintenance->settings();
        if ($this->maintenance->activeMode($settings) === null) {
            return $next($request);
        }

        if ($request->is(...$this->alwaysOpen)) {
            return $next($request);
        }

        if (!empty($settings['allow_public_profiles']) && $request->is(...$this->publicProfile)) {
            return $next($request);
        }

        // Resolve the bearer token directly — this runs before route-level auth.
        $user = Auth::guard('sanctum')->user();
        if ($this->maintenance->canBypass($user)) {
            return $next($request);
        }

        return $this->maintenance->blockedResponse();
    }
}
