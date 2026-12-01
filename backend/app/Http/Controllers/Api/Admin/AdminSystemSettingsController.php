<?php

namespace App\Http\Controllers\Api\Admin;

use App\Models\SystemSetting;
use App\Http\Controllers\Controller;
use App\Services\FileUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AdminSystemSettingsController extends Controller
{
    protected string $cachePrefix = 'admin_system_settings:';
    protected FileUploadService $fileUploadService;

    /**
     * System-wide colour themes. Kept in sync with the frontend theme
     * registry in `frontend/composables/useTheme.js`. The first entry is the
     * default fallback (Ink & Brass) applied when nothing has been chosen.
     */
    protected array $allowedThemes = [
        'zoraPro',
        'holographicPurple',
        'landingPage',
        'cyberExecutive',
        'obsidianGlass',
        'onyxPlatinum',
    ];

    protected string $defaultTheme = 'zoraPro';

    public function __construct(FileUploadService $fileUploadService)
    {
        $this->fileUploadService = $fileUploadService;
    }

    /**
     * Get the correct base URL (scheme + host) from the current request.
     * Falls back to APP_URL only when no request context is available (CLI).
     */
    private function getBaseUrl(): string
    {
        $request = request();
        if ($request && $request->getSchemeAndHttpHost()) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }
        return rtrim(Config::get('app.url'), '/');
    }

    /**
     * Correct a stored asset URL if it references localhost or wrong scheme.
     * Ensures URLs always match the current request's domain and protocol.
     */
    private function correctAssetUrl(string $url): string
    {
        if (empty($url)) {
            return $url;
        }

        $base = $this->getBaseUrl();

        // If the URL already matches the current base, return as-is
        if (str_starts_with($url, $base . '/')) {
            return $url;
        }

        // Extract the path portion: everything from /storage/... onwards
        $path = null;
        if (preg_match('#(/storage/.+)$#', $url, $matches)) {
            $path = $matches[1];
        }

        if ($path) {
            return $base . $path;
        }

        return $url;
    }

    /**
     * Get general system settings
     */
    public function getGeneralSettings()
    {
        try {
            $defaults = [
                'app_name' => 'NFCGo',
                'app_url' => 'https://nfcgo.com',
                'support_email' => 'support@nfcgo.com',
                'support_phone' => '+60 12-345 6789',
                'company_name' => 'NFCGo Sdn Bhd',
                'company_address' => '',
                'company_reg_no' => '',
                'company_tax_id' => '',
                'default_currency' => 'MYR',
                'default_language' => 'en',
                'default_timezone' => 'Asia/Kuala_Lumpur',
                'system_logo_url' => '',
                'system_favicon_url' => '',
            ];

            $saved = SystemSetting::getGroup('general');
            $brand = SystemSetting::getGroup('brand');
            $data = array_merge($defaults, $saved, $brand);

            // Correct brand asset URLs for current request context
            foreach (['system_logo_url', 'system_logo_public_url', 'system_favicon_url', 'system_favicon_public_url'] as $key) {
                if (!empty($data[$key])) {
                    $data[$key] = $this->correctAssetUrl($data[$key]);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get general settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load settings',
            ], 500);
        }
    }

    /**
     * Save general system settings
     */
    public function saveGeneralSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'app_name' => 'required|string|max:255',
            'app_url' => 'nullable|url|max:255',
            'support_email' => 'nullable|email|max:255',
            'support_phone' => 'nullable|string|max:50',
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string|max:1000',
            'company_reg_no' => 'nullable|string|max:100',
            'company_tax_id' => 'nullable|string|max:100',
            'default_currency' => 'required|string|in:MYR,SGD,USD',
            'default_language' => 'required|string|in:en,ms,zh',
            'default_timezone' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $data = $validator->validated();
            SystemSetting::putGroup('general', $data, auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'General settings saved successfully',
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save general settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save settings: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Payment configuration.
     *
     * Returns the admin-editable, non-secret options that checkout honours
     * plus a read-only, masked view of the gateway credentials, which live in
     * the environment (.env) and are never stored or returned in full.
     */
    public function getPaymentSettings(\App\Services\PaymentSettings $paymentSettings)
    {
        return response()->json([
            'success' => true,
            'data' => $paymentSettings->all(),
            'gateway' => $paymentSettings->gatewayStatus(),
            'available_methods' => [
                'card' => $paymentSettings->isRailEnabled('card'),
                'fpx' => $paymentSettings->isRailEnabled('fpx'),
                'duitnow' => $paymentSettings->isRailEnabled('duitnow'),
                'ewallet' => $paymentSettings->isRailEnabled('ewallet'),
                'manual_bank' => $paymentSettings->isRailEnabled('manual_bank'),
            ],
        ]);
    }

    public function savePaymentSettings(Request $request, \App\Services\PaymentSettings $paymentSettings)
    {
        $validator = Validator::make($request->all(), [
            'online_payment_enabled' => 'required|boolean',
            'bank_transfer_enabled' => 'required|boolean',
            'bank_name' => 'nullable|string|max:100',
            'bank_account_name' => 'nullable|string|max:150',
            'bank_account_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9\- ]*$/'],
            'bank_swift' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9]*$/'],
            'ewallet_tng' => 'required|boolean',
            'ewallet_grabpay' => 'required|boolean',
            'ewallet_boost' => 'required|boolean',
            'ewallet_shopeepay' => 'required|boolean',
            'payment_instructions' => 'nullable|string|max:1000',
        ], [
            'bank_account_number.regex' => 'Account number may contain digits, spaces and dashes only.',
            'bank_swift.regex' => 'SWIFT code may contain letters and digits only.',
        ]);

        $validator->after(function ($v) use ($request) {
            if (trim((string) $request->bank_account_number) !== '') {
                if (trim((string) $request->bank_name) === '' || trim((string) $request->bank_account_name) === '') {
                    $v->errors()->add('bank_name', 'Bank name and account holder are required with an account number.');
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $before = $paymentSettings->all();
        $data = array_merge(\App\Services\PaymentSettings::defaults(), $validator->validated());
        foreach (['online_payment_enabled', 'bank_transfer_enabled', 'ewallet_tng', 'ewallet_grabpay', 'ewallet_boost', 'ewallet_shopeepay'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        foreach (['bank_name', 'bank_account_name', 'bank_account_number', 'bank_swift', 'payment_instructions'] as $text) {
            $data[$text] = trim((string) ($data[$text] ?? ''));
        }
        $data['bank_swift'] = strtoupper($data['bank_swift']);

        // putGroup replaces the whole group, which also drops any gateway
        // secrets an older version of this page stored.
        SystemSetting::putGroup('payment', $data, auth()->id());

        $this->auditSettingsChange('payment', $before, $data);

        return response()->json([
            'success' => true,
            'message' => 'Payment settings saved. Checkout uses them immediately.',
            'data' => $data,
            'gateway' => $paymentSettings->gatewayStatus(),
        ]);
    }

    /**
     * Invoice letterhead settings (company contact lines, footer, bank block).
     * Company name, address, registration and tax numbers come from General.
     */
    public function getInvoiceSettings(\App\Services\InvoiceService $invoiceService)
    {
        $letterhead = $invoiceService->getCompanyDetails();
        $letterhead['has_logo'] = !empty($letterhead['logo_data_uri']);
        unset($letterhead['logo_data_uri']);

        return response()->json([
            'success' => true,
            'data' => SystemSetting::getGroup('invoice', \App\Services\InvoiceService::brandingDefaults()),
            'letterhead' => $letterhead,
        ]);
    }

    public function saveInvoiceSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'company_phone' => 'nullable|string|max:50',
            'company_email' => 'nullable|email|max:150',
            'company_website' => 'nullable|url|max:200',
            'footer_note' => 'nullable|string|max:300',
            'payment_notes' => 'nullable|string|max:600',
            'terms' => 'nullable|string|max:600',
            'show_bank_details' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $before = SystemSetting::getGroup('invoice', \App\Services\InvoiceService::brandingDefaults());
        $data = array_merge(\App\Services\InvoiceService::brandingDefaults(), $validator->validated());
        $data['show_bank_details'] = $request->boolean('show_bank_details');
        foreach (['company_phone', 'company_email', 'company_website', 'footer_note', 'payment_notes', 'terms'] as $key) {
            $data[$key] = trim((string) ($data[$key] ?? ''));
        }

        SystemSetting::putGroup('invoice', $data, auth()->id());
        $this->auditSettingsChange('invoice', $before, $data);

        return response()->json([
            'success' => true,
            'message' => 'Invoice settings saved. They apply to invoices issued from now on.',
            'data' => $data,
        ]);
    }

    /**
     * Sample PDF rendered from the current settings. Nothing is stored.
     */
    public function previewInvoiceBranding(\App\Services\InvoiceService $invoiceService)
    {
        try {
            return $invoiceService->brandingPreview();
        } catch (\Throwable $e) {
            Log::error('Invoice branding preview failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'The preview could not be generated.',
            ], 500);
        }
    }

    /**
     * Record a settings change in the admin audit log (account numbers masked).
     */
    private function auditSettingsChange(string $group, array $before, array $after): void
    {
        $user = auth()->user();
        if (!$user) {
            return;
        }

        $mask = function (array $values) {
            if (isset($values['bank_account_number'])) {
                $values['bank_account_number'] = \App\Services\PaymentSettings::mask((string) $values['bank_account_number']);
            }

            return $values;
        };

        $old = $mask($before);
        $new = $mask($after);
        $changed = array_keys(array_filter($new, fn ($value, $key) => ($old[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        if (empty($changed)) {
            return;
        }

        try {
            \App\Models\ActivityLog::logActivity($user, 'system_settings_updated', 'Updated ' . $group . ' settings: ' . implode(', ', $changed), [
                'entity_type' => 'system_settings',
                'old_values' => array_intersect_key($old, array_flip($changed)),
                'new_values' => array_intersect_key($new, array_flip($changed)),
                'metadata' => ['group' => $group],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }


    /**
     * Get email system settings
     */
    public function getEmailSettings()
    {
        try {
            $defaults = [
                'smtp_host' => env('MAIL_HOST', ''),
                'smtp_port' => env('MAIL_PORT', 587),
                'smtp_username' => env('MAIL_USERNAME', ''),
                'smtp_password' => env('MAIL_PASSWORD', ''),
                'smtp_encryption' => env('MAIL_ENCRYPTION', 'tls'),
                'mailer' => env('MAIL_MAILER', 'smtp'),
                'from_name' => env('MAIL_FROM_NAME', 'NFCGo'),
                'from_email' => env('MAIL_FROM_ADDRESS', 'no-reply@nfcgo.com'),
            ];

            $saved = SystemSetting::getGroup('email');
            $data = array_merge($defaults, $saved);

            // Don't return actual password in full, just a placeholder if it exists
            if (!empty($data['smtp_password'])) {
                $data['smtp_password'] = '********';
            }

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get email settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load settings',
            ], 500);
        }
    }

    /**
     * Save email system settings
     */
    public function saveEmailSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'smtp_host' => 'nullable|string|max:255',
            'smtp_port' => 'nullable|integer|min:1|max:65535',
            'smtp_username' => 'nullable|string|max:255',
            'smtp_password' => 'nullable|string|max:255',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,',
            'mailer' => 'required|string|in:smtp,sendmail,log',
            'from_name' => 'required|string|max:255',
            'from_email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $existing = SystemSetting::getGroup('email');
            $data = $validator->validated();

            // Handle password masking - if it's ********, use existing stored password
            if ($data['smtp_password'] === '********') {
                if (isset($existing['smtp_password_raw'])) {
                    $data['smtp_password_raw'] = $existing['smtp_password_raw'];
                } elseif (!empty(env('MAIL_PASSWORD'))) {
                    $data['smtp_password_raw'] = env('MAIL_PASSWORD');
                } else {
                    $data['smtp_password_raw'] = '';
                }
            } else {
                $data['smtp_password_raw'] = $data['smtp_password'];
            }

            SystemSetting::putGroup('email', $data, auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'Email settings saved successfully',
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save email settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save settings: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Send test email
     */
    public function sendTestEmail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'to' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $to = $validator->validated()['to'];
            $emailSettings = SystemSetting::getGroup('email');
            $fromName = $emailSettings['from_name'] ?? env('MAIL_FROM_NAME', 'NFCGo');
            $fromEmail = $emailSettings['from_email'] ?? env('MAIL_FROM_ADDRESS', 'no-reply@nfcgo.com');

            // Send a simple test email
            Mail::raw("This is a test email from NFCGo System Configuration.\n\nIf you received this, your email settings are working correctly!\n\nTime: " . now()->toDateTimeString(), function ($message) use ($to, $fromName, $fromEmail) {
                $message->to($to)
                    ->from($fromEmail, $fromName)
                    ->subject('NFCGo - Test Email');
            });

            return response()->json([
                'success' => true,
                'message' => 'Test email sent successfully to ' . $to,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send test email: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to send test email: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload system logo
     */
    public function uploadLogo(Request $request)
    {
        // Clean any stray PHP startup notices / warnings before emitting JSON
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');

        $validator = Validator::make($request->all(), [
            'logo' => 'nullable|file|mimes:png,jpg,jpeg,svg,webp|max:2048',
            'system_logo' => 'nullable|file|mimes:png,jpg,jpeg,svg,webp|max:2048',
            'brand_logo' => 'nullable|file|mimes:png,jpg,jpeg,svg,webp|max:2048',
            'image' => 'nullable|file|mimes:png,jpg,jpeg,svg,webp|max:2048',
            'file' => 'nullable|file|mimes:png,jpg,jpeg,svg,webp|max:2048',
        ], [
            'logo.max' => 'Logo file size must not exceed 2MB',
            'logo.mimes' => 'Logo must be PNG, JPG, SVG, or WebP format',
            'system_logo.max' => 'Logo file size must not exceed 2MB',
            'system_logo.mimes' => 'Logo must be PNG, JPG, SVG, or WebP format',
            'brand_logo.max' => 'Logo file size must not exceed 2MB',
            'brand_logo.mimes' => 'Logo must be PNG, JPG, SVG, or WebP format',
            'image.max' => 'Logo file size must not exceed 2MB',
            'image.mimes' => 'Logo must be PNG, JPG, SVG, or WebP format',
            'file.max' => 'Logo file size must not exceed 2MB',
            'file.mimes' => 'Logo must be PNG, JPG, SVG, or WebP format',
        ]);

        if ($validator->fails()) {
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422)->header('Content-Type', 'application/json; charset=utf-8');
        }

        try {
            // Accept multiple field names (backward compat). Prefer "logo"
            // but also accept "system_logo", "brand_logo", "image", "file"
            // because some older upload components & Axios FormData
            // serialise with different keys.
            $file = null;
            foreach (['logo', 'system_logo', 'brand_logo', 'image', 'file'] as $field) {
                if ($request->hasFile($field) && $request->file($field)->isValid()) {
                    $file = $request->file($field);
                    break;
                }
            }

            if (!$file) {
                if (ob_get_level() > 0) {
                    @ob_end_clean();
                }
                return response()->json([
                    'success' => false,
                    'message' => 'No valid logo file uploaded',
                ], 422)->header('Content-Type', 'application/json; charset=utf-8');
            }
            $filename = 'system_logo_' . time() . '.' . $file->getClientOriginalExtension();
            $path = 'brand/' . $filename;

            Storage::disk('public')->makeDirectory('brand');

            // Write file to disk with MULTIPLE fallbacks because different
            // Laravel 12 / Flysystem 3.x environments support different
            // UploadedFile::storeAs signatures.
            //
            // STRATEGY (safe order):
            //   1) $file->storeAs('brand', $filename, 'public') — signature
            //      (dir, name, disk-string) — 100% compatible across L9-12.
            //   2) If that fails, use Storage::disk('public')->put() with
            //      fopen() stream (respects binary safety, avoids PHP
            //      file_get_contents stream wrapper issues on Windows).
            //   3) If that also fails, return a specific error instead of
            //      generic 500.
            $storedPath = false;
            $storageFailReason = null;
            try {
                /** @var \Illuminate\Http\UploadedFile $file */
                $storedPath = $file->storeAs('brand', $filename, 'public');
            } catch (\Throwable $e) {
                $storageFailReason = 'storeAs(string-disk): ' . $e->getMessage();
                Log::warning('uploadLogo storeAs(string-disk) fallback: ' . $storageFailReason);
                $storedPath = false;
            }

            if ($storedPath === false || $storedPath === null) {
                try {
                    // Explicit visibility set AFTER write, so even when
                    // a symlink-less fallback route reads the file, the
                    // underlying filesystem permissions are world-readable
                    // for Nginx/Apache on Linux aaPanel.
                    $handle = $file->getRealPath() ? fopen($file->getRealPath(), 'rb') : false;
                    if ($handle !== false) {
                        $written = Storage::disk('public')->put($path, $handle);
                        if (is_resource($handle)) {
                            fclose($handle);
                        }
                        if ($written) {
                            try {
                                Storage::disk('public')->setVisibility($path, 'public');
                            } catch (\Throwable) {
                                // ignore — some local filesystems don't
                                // support visibility calls; read still works.
                            }
                            $storedPath = $path;
                        } else {
                            $storageFailReason = ($storageFailReason ? $storageFailReason . ' | ' : '') . 'put(stream): returned false';
                        }
                    } else {
                        $storageFailReason = ($storageFailReason ? $storageFailReason . ' | ' : '') . 'put(stream): fopen failed';
                    }
                } catch (\Throwable $e2) {
                    $storageFailReason = ($storageFailReason ? $storageFailReason . ' | ' : '') . 'put(stream): ' . $e2->getMessage();
                    Log::warning('uploadLogo put(stream) also failed: ' . $storageFailReason);
                    $storedPath = false;
                }
            }

            // Final existence check — regardless of method, confirm bytes
            // actually landed on the public disk before returning success.
            $fileExistsNow = false;
            try {
                $fileExistsNow = (bool) Storage::disk('public')->exists($path);
            } catch (\Throwable) {
                $fileExistsNow = false;
            }
            if (!$fileExistsNow) {
                if (ob_get_level() > 0) {
                    @ob_end_clean();
                }
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to write logo file to storage disk',
                    'debug' => [
                        'attempted_path' => $path,
                        'filename' => $filename,
                        'size_bytes' => $file->getSize(),
                        'original_name' => $file->getClientOriginalName(),
                        'storage_fail_reason' => $storageFailReason,
                        'disk_root' => Storage::disk('public')->path(''),
                    ],
                ], 500)->header('Content-Type', 'application/json; charset=utf-8');
            }

            // Build the final URL. Prefer Storage::disk('public')->url() so
            // filesystems.php config is the single source of truth
            // (including custom URLs, S3 driver swaps, etc.). For local
            // dev we also return an alternative `public_url` that points
            // at the fallback /storage/{path} route, so the SPA on a
            // different port (3000 vs 8000) can always hit the image
            // regardless of whether storage:link symlink exists on disk.
            $url = Storage::disk('public')->url($path);

            // Determine a "public reachable URL" that definitely works
            // from the SPA origin. Use the current request's scheme+host
            // so URLs are always correct regardless of APP_URL value.
            $absoluteRoot = $this->getBaseUrl();
            $publicPath = '/storage/' . ltrim($path, '/');
            $publicFallbackUrl = $absoluteRoot . $publicPath;

            // Also correct the Storage-generated URL in case APP_URL in filesystems config is stale
            $url = $this->correctAssetUrl($url);

            // Remove old logo if exists
            $brand = SystemSetting::getGroup('brand');
            if (!empty($brand['system_logo_path']) && $brand['system_logo_path'] !== $path) {
                try {
                    $this->fileUploadService->deleteFile($brand['system_logo_path']);
                } catch (\Throwable $e) {
                    Log::warning('Failed to delete old system logo: ' . $e->getMessage());
                }
            }

            $brand['system_logo_url'] = $url;
            $brand['system_logo_public_url'] = $publicFallbackUrl;
            $brand['system_logo_path'] = $path;
            SystemSetting::putGroup('brand', $brand, auth()->id());

            // Immediately evict framework-level caches that may contain
            // stale config / settings snapshots (route, config, view cache
            // all live under bootstrap/cache on Laravel 12 — harmless if
            // missing on dev, critical when page cache was warmed pre-upload).
            try {
                // General settings live in system_settings now; forgetting them here used to erase company details.
            } catch (\Throwable $e) {
                // ignore — cache driver unavailable
            }

            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => true,
                'message' => 'System logo uploaded successfully',
                'url' => $url,
                'public_url' => $publicFallbackUrl,
                'path' => $path,
            ], 200)->header('Content-Type', 'application/json; charset=utf-8');
        } catch (\Exception $e) {
            Log::error('Failed to upload system logo: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload logo: ' . $e->getMessage(),
                'debug' => [
                    'class'   => get_class($e),
                    'file'    => $e->getFile(),
                    'line'    => $e->getLine(),
                    'trace'   => collect($e->getTrace())
                        ->take(8)
                        ->map(fn ($t) => ($t['file'] ?? '?') . ':' . ($t['line'] ?? '?') . ' :: ' . ($t['function'] ?? '?'))
                        ->values()
                        ->all(),
                ],
            ], 500)->header('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Remove system logo
     */
    public function removeLogo()
    {
        // Clean any stray PHP startup notices / warnings before emitting JSON
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');

        try {
            $brand = SystemSetting::getGroup('brand');

            if (!empty($brand['system_logo_path'])) {
                try {
                    $this->fileUploadService->deleteFile($brand['system_logo_path']);
                } catch (\Throwable $e) {
                    Log::warning('Failed to delete old system logo: ' . $e->getMessage());
                }
            }

            unset($brand['system_logo_url']);
            unset($brand['system_logo_public_url']);
            unset($brand['system_logo_path']);
            SystemSetting::putGroup('brand', $brand, auth()->id());

            try {
                // General settings live in system_settings now; forgetting them here used to erase company details.
            } catch (\Throwable $e) {
                // ignore — cache driver unavailable
            }

            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => true,
                'message' => 'System logo removed successfully',
            ], 200)->header('Content-Type', 'application/json; charset=utf-8');
        } catch (\Exception $e) {
            Log::error('Failed to remove system logo: ' . $e->getMessage());
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove logo: ' . $e->getMessage(),
            ], 500)->header('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Upload system favicon
     */
    public function uploadFavicon(Request $request)
    {
        // Clean any stray PHP startup notices / warnings before emitting JSON
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');

        $validator = Validator::make($request->all(), [
            'favicon' => 'nullable|file|mimes:png,ico|max:500',
            'icon'    => 'nullable|file|mimes:png,ico|max:500',
            'image'   => 'nullable|file|mimes:png,ico|max:500',
            'file'    => 'nullable|file|mimes:png,ico|max:500',
            'system_favicon' => 'nullable|file|mimes:png,ico|max:500',
        ], [
            'favicon.max' => 'Favicon file size must not exceed 500KB',
            'favicon.mimes' => 'Favicon must be PNG or ICO format',
            'icon.max' => 'Favicon file size must not exceed 500KB',
            'icon.mimes' => 'Favicon must be PNG or ICO format',
            'image.max' => 'Favicon file size must not exceed 500KB',
            'image.mimes' => 'Favicon must be PNG or ICO format',
            'file.max' => 'Favicon file size must not exceed 500KB',
            'file.mimes' => 'Favicon must be PNG or ICO format',
            'system_favicon.max' => 'Favicon file size must not exceed 500KB',
            'system_favicon.mimes' => 'Favicon must be PNG or ICO format',
        ]);

        if ($validator->fails()) {
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422)->header('Content-Type', 'application/json; charset=utf-8');
        }

        try {
            $file = null;
            foreach (['favicon', 'system_favicon', 'icon', 'image', 'file'] as $field) {
                if ($request->hasFile($field) && $request->file($field)->isValid()) {
                    $file = $request->file($field);
                    break;
                }
            }
            if (!$file) {
                if (ob_get_level() > 0) {
                    @ob_end_clean();
                }
                return response()->json([
                    'success' => false,
                    'message' => 'No valid favicon file uploaded',
                ], 422)->header('Content-Type', 'application/json; charset=utf-8');
            }
            $filename = 'system_favicon_' . time() . '.' . $file->getClientOriginalExtension();
            $path = 'brand/' . $filename;

            Storage::disk('public')->makeDirectory('brand');

            $storedPath = false;
            $storageFailReason = null;
            try {
                /** @var \Illuminate\Http\UploadedFile $file */
                $storedPath = $file->storeAs('brand', $filename, 'public');
            } catch (\Throwable $e) {
                $storageFailReason = 'storeAs(string-disk): ' . $e->getMessage();
                Log::warning('uploadFavicon storeAs fallback: ' . $storageFailReason);
                $storedPath = false;
            }
            if ($storedPath === false || $storedPath === null) {
                try {
                    $handle = $file->getRealPath() ? fopen($file->getRealPath(), 'rb') : false;
                    if ($handle !== false) {
                        $written = Storage::disk('public')->put($path, $handle);
                        if (is_resource($handle)) {
                            fclose($handle);
                        }
                        if ($written) {
                            try {
                                Storage::disk('public')->setVisibility($path, 'public');
                            } catch (\Throwable) {
                            }
                            $storedPath = $path;
                        } else {
                            $storageFailReason = ($storageFailReason ? $storageFailReason . ' | ' : '') . 'put(stream): returned false';
                        }
                    } else {
                        $storageFailReason = ($storageFailReason ? $storageFailReason . ' | ' : '') . 'put(stream): fopen failed';
                    }
                } catch (\Throwable $e2) {
                    $storageFailReason = ($storageFailReason ? $storageFailReason . ' | ' : '') . 'put(stream): ' . $e2->getMessage();
                    Log::warning('uploadFavicon put(stream) also failed: ' . $storageFailReason);
                    $storedPath = false;
                }
            }
            $fileExistsNow = false;
            try {
                $fileExistsNow = (bool) Storage::disk('public')->exists($path);
            } catch (\Throwable) {
                $fileExistsNow = false;
            }
            if (!$fileExistsNow) {
                if (ob_get_level() > 0) {
                    @ob_end_clean();
                }
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to write favicon file to storage disk',
                    'debug' => [
                        'attempted_path' => $path,
                        'filename' => $filename,
                        'size_bytes' => $file->getSize(),
                        'original_name' => $file->getClientOriginalName(),
                        'storage_fail_reason' => $storageFailReason,
                        'disk_root' => Storage::disk('public')->path(''),
                    ],
                ], 500)->header('Content-Type', 'application/json; charset=utf-8');
            }

            $url = Storage::disk('public')->url($path);
            $absoluteRoot = $this->getBaseUrl();
            $publicPath = '/storage/' . ltrim($path, '/');
            $publicFallbackUrl = $absoluteRoot . $publicPath;

            // Correct the Storage-generated URL in case APP_URL in filesystems config is stale
            $url = $this->correctAssetUrl($url);

            // Remove old favicon if exists
            $brand = SystemSetting::getGroup('brand');
            if (!empty($brand['system_favicon_path']) && $brand['system_favicon_path'] !== $path) {
                try {
                    $this->fileUploadService->deleteFile($brand['system_favicon_path']);
                } catch (\Throwable) {
                }
            }

            $brand['system_favicon_url'] = $url;
            $brand['system_favicon_public_url'] = $publicFallbackUrl;
            $brand['system_favicon_path'] = $path;
            SystemSetting::putGroup('brand', $brand, auth()->id());

            try {
                // General settings live in system_settings now; forgetting them here used to erase company details.
            } catch (\Throwable) {
            }

            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => true,
                'message' => 'System favicon uploaded successfully',
                'url' => $url,
                'public_url' => $publicFallbackUrl,
                'path' => $path,
            ], 200)->header('Content-Type', 'application/json; charset=utf-8');
        } catch (\Exception $e) {
            Log::error('Failed to upload system favicon: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload favicon: ' . $e->getMessage(),
                'debug' => [
                    'class'   => get_class($e),
                    'file'    => $e->getFile(),
                    'line'    => $e->getLine(),
                    'trace'   => collect($e->getTrace())
                        ->take(8)
                        ->map(fn ($t) => ($t['file'] ?? '?') . ':' . ($t['line'] ?? '?') . ' :: ' . ($t['function'] ?? '?'))
                        ->values()
                        ->all(),
                ],
            ], 500)->header('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Remove system favicon
     */
    public function removeFavicon()
    {
        // Clean any stray PHP startup notices / warnings before emitting JSON
        if (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @ini_set('display_errors', '0');
        @ini_set('display_startup_errors', '0');

        try {
            $brand = SystemSetting::getGroup('brand');

            if (!empty($brand['system_favicon_path'])) {
                $this->fileUploadService->deleteFile($brand['system_favicon_path']);
            }

            unset($brand['system_favicon_url']);
            unset($brand['system_favicon_public_url']);
            unset($brand['system_favicon_path']);
            SystemSetting::putGroup('brand', $brand, auth()->id());

            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => true,
                'message' => 'System favicon removed successfully',
            ], 200)->header('Content-Type', 'application/json; charset=utf-8');
        } catch (\Exception $e) {
            Log::error('Failed to remove system favicon: ' . $e->getMessage());
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove favicon: ' . $e->getMessage(),
            ], 500)->header('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Get the system-wide appearance settings (admin-controlled theme)
     */
    public function getAppearanceSettings()
    {
        try {
            $saved = SystemSetting::getGroup('appearance');
            $theme = $saved['system_theme'] ?? $this->defaultTheme;

            if (!in_array($theme, $this->allowedThemes, true)) {
                $theme = $this->defaultTheme;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'system_theme' => $theme,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get appearance settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load settings',
            ], 500);
        }
    }

    /**
     * Save the system-wide appearance theme (admin only).
     * Applies to every visitor — end users cannot change the system theme.
     */
    public function saveAppearanceSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'system_theme' => 'required|string|in:' . implode(',', $this->allowedThemes),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $appearance = SystemSetting::getGroup('appearance');
            $appearance['system_theme'] = $validator->validated()['system_theme'];
            SystemSetting::putGroup('appearance', $appearance, auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'Appearance settings saved successfully',
                'data' => [
                    'system_theme' => $appearance['system_theme'],
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save appearance settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save settings: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get maintenance mode settings plus the live status.
     */
    public function getMaintenanceSettings(\App\Services\MaintenanceService $maintenance)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'settings' => $maintenance->settings(),
                'status' => $maintenance->publicStatus(),
            ],
        ]);
    }

    /**
     * Save maintenance mode settings.
     * Times arrive as ISO-8601 strings (with offset) and are stored in UTC.
     */
    public function saveMaintenanceSettings(Request $request, \App\Services\MaintenanceService $maintenance)
    {
        $validator = Validator::make($request->all(), [
            'manual_enabled' => 'required|boolean',
            'scheduled_enabled' => 'required|boolean',
            'scheduled_start' => 'nullable|required_if:scheduled_enabled,true|date',
            'scheduled_end' => 'nullable|required_if:scheduled_enabled,true|date|after:scheduled_start',
            'message' => 'nullable|string|max:1000',
            'allow_public_profiles' => 'required|boolean',
        ], [
            'scheduled_start.required_if' => 'Pick a start time for the scheduled maintenance.',
            'scheduled_end.required_if' => 'Pick an end time for the scheduled maintenance.',
            'scheduled_end.after' => 'The end time must be after the start time.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        if ($data['scheduled_enabled'] && \Carbon\Carbon::parse($data['scheduled_end'])->isPast()) {
            return response()->json([
                'success' => false,
                'message' => 'The scheduled end time is already in the past.',
                'errors' => ['scheduled_end' => ['The scheduled end time is already in the past.']],
            ], 422);
        }

        foreach (['scheduled_start', 'scheduled_end'] as $key) {
            $data[$key] = !empty($data[$key])
                ? \Carbon\Carbon::parse($data[$key])->utc()->toIso8601String()
                : null;
        }
        $data['message'] = trim((string) ($data['message'] ?? '')) ?: \App\Services\MaintenanceService::DEFAULT_MESSAGE;

        try {
            $settings = $maintenance->save($data, $request->user());

            Log::info('Maintenance settings updated', [
                'by' => $request->user()?->id,
                'manual_enabled' => $settings['manual_enabled'],
                'scheduled_enabled' => $settings['scheduled_enabled'],
                'scheduled_start' => $settings['scheduled_start'],
                'scheduled_end' => $settings['scheduled_end'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Maintenance settings saved',
                'data' => [
                    'settings' => $settings,
                    'status' => $maintenance->publicStatus(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save maintenance settings: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save maintenance settings',
            ], 500);
        }
    }

    /**
     * Public maintenance status (no auth).
     */
    public function publicMaintenanceStatus(\App\Services\MaintenanceService $maintenance)
    {
        return response()->json([
            'success' => true,
            'data' => $maintenance->publicStatus(),
        ]);
    }

    /**
     * Public brand info endpoint (for non-admin pages like login/home)
     * Also exposes the admin-controlled system theme so every visitor
     * (authenticated or not) applies the same palette.
     */
    public function publicBrandInfo()
    {
        try {
            $defaults = [
                'app_name' => 'NFCGo',
                'system_logo_url' => '',
                'system_favicon_url' => '',
                'system_theme' => $this->defaultTheme,
            ];
            $general = SystemSetting::getGroup('general');
            $brand = SystemSetting::getGroup('brand');
            $appearance = SystemSetting::getGroup('appearance');
            $data = array_merge($defaults, array_intersect_key($general, ['app_name' => true]), $brand, $appearance);

            // Never leak an invalid/stale theme key to the client.
            if (!in_array($data['system_theme'] ?? null, $this->allowedThemes, true)) {
                $data['system_theme'] = $this->defaultTheme;
            }

            // Correct brand asset URLs for current request context
            foreach (['system_logo_url', 'system_logo_public_url', 'system_favicon_url', 'system_favicon_public_url'] as $key) {
                if (!empty($data[$key])) {
                    $data[$key] = $this->correctAssetUrl($data[$key]);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get public brand info: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'data' => [
                    'app_name' => 'NFCGo',
                    'system_logo_url' => '',
                    'system_favicon_url' => '',
                ],
            ], 500);
        }
    }
}
