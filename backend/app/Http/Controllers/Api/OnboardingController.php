<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\NfcCard;
use App\Models\NfcTag;
use App\Models\LandingPage;
use App\Services\FileUploadService;
use App\Services\FreeTrialGuard;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OnboardingController extends Controller
{
    protected $fileUploadService;
    protected PaymentService $paymentService;
    protected FreeTrialGuard $freeTrialGuard;

    public function __construct(
        FileUploadService $fileUploadService,
        PaymentService $paymentService,
        FreeTrialGuard $freeTrialGuard
    ) {
        $this->fileUploadService = $fileUploadService;
        $this->paymentService = $paymentService;
        $this->freeTrialGuard = $freeTrialGuard;
    }

    /**
     * Select plan and update user subscription
     */
    public function selectPlan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'plan' => 'required|in:free,basic,premium,business',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $plan = $request->plan;

        // ONE-TIME FREE TRIAL (config payment.subscriptions.trial_days, 14 days).
        // Picking Free starts it now. Picking a paid plan without paying also
        // keeps the account on the trial (counted from registration) until a
        // card is bought. When the abuse rules (one per email / device / IP)
        // refuse it we refuse only the TRIAL, never the account: the user can
        // still pick a paid plan and buy a card. When the window ends with no
        // card, free-plans:deactivate-expired withdraws the free entitlement.
        $trial = $this->freeTrialGuard->grant(
            $request,
            $user,
            $plan === 'free' ? now() : $user->created_at
        );

        if ($plan === 'free' && in_array($trial['state'], ['unavailable', 'ended'], true)) {
            Log::info('Free trial refused', [
                'user_id' => $user->id,
                'code' => $trial['code'] ?? null,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'code' => $trial['code'] ?? 'TRIAL_UNAVAILABLE',
                'message' => $trial['message'] ?? 'Your free trial is no longer available. Please purchase an NFC card to continue.',
                'can_purchase_card' => true,
            ], 403);
        }

        try {
            DB::beginTransaction();

            if ($plan === 'free') {
                // The trial (plan, window, ledger claim) was granted above; hand
                // back the digital card that stores the free profile.
                $digitalCard = app(\App\Services\DigitalCardService::class)->ensureFor($user->refresh());
            } else {
                // PAID plans (basic / premium / business) are NOT activated here.
                //
                // Selecting a plan is only a statement of intent. Entitlement and the
                // physical NFC card are granted later, by the trusted payment flow:
                //   selectPlan -> checkout (/payment/initiate) -> Fiuu gateway
                //   -> signed webhook -> OrderFulfilmentService creates the card(s)
                // The fulfilled card (status payment_verified+) is what unlocks the
                // paid features, so a user must never receive a paid plan, or an
                // active card, simply by selecting it without paying. Until then
                // the account runs on the free trial granted above.
                Log::info("Paid plan selected (awaiting payment) for user {$user->id}", [
                    'plan' => $plan,
                    'free_trial' => $trial['state'],
                ]);
            }

            DB::commit();

            $user->refresh();

            return response()->json([
                'success' => true,
                'message' => $plan === 'free'
                    ? 'Free plan activated successfully'
                    : 'Plan selected. Please complete payment to activate your plan.',
                'data' => [
                    'plan' => $plan,
                    'subscription_active' => (bool) $user->subscription_active,
                    'subscription_end_date' => $user->subscription_end_date,
                    'nfc_card' => $digitalCard ?? null,
                ]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error selecting plan: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to select plan: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Save card information
     */
    public function saveCardInfo(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'position' => 'required|string|max:255',
            'contactNumber' => 'required|string|max:20',
            'email' => 'required|email',
            'website' => 'nullable|url',
            'address' => 'required|string',
            'companyLogo' => 'nullable|string',
            // Premium plan fields
            'companyBackground' => 'nullable|string',
            'services' => 'nullable|string',
            'linkedin' => 'nullable|url',
            'twitter' => 'nullable|url',
            'facebook' => 'nullable|url',
            'instagram' => 'nullable|url',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = $request->user();

            // The user's most recent usable card. During onboarding this is empty:
            // the physical card is created by OrderFulfilmentService only after the
            // payment is verified, so we must not hard-fail when there is no card.
            $nfcCard = $user->nfcCards()
                ->whereNotIn('status', ['cancelled', 'expired'])
                ->latest()
                ->first();

            $cardInfo = [
                'services' => $request->services,
                'social_links' => [
                    'linkedin' => $request->linkedin,
                    'twitter' => $request->twitter,
                    'facebook' => $request->facebook,
                    'instagram' => $request->instagram,
                ]
            ];

            $landingPage = null;
            if ($nfcCard) {
                // Get or create landing page for this NFC card
                $landingPage = $nfcCard->landingPage ?? LandingPage::create([
                    'nfc_card_id' => $nfcCard->id,
                ]);

                // Update landing page with card information
                $landingPage->update([
                    'name' => $request->name,
                    'title' => $request->position,
                    'phone' => $request->contactNumber,
                    'email' => $request->email,
                    'website' => $request->website,
                    'address' => $request->address,
                    'bio' => $request->companyBackground,
                ]);
            }

            // Store additional card info in user settings
            $user->update([
                'settings' => array_merge($user->settings ?? [], ['card_info' => $cardInfo])
            ]);

            return response()->json([
                'success' => true,
                'message' => $nfcCard
                    ? 'Card information saved successfully'
                    : 'Card information saved. It will be applied to your profile once your order is fulfilled.',
                'data' => [
                    'landing_page' => $landingPage,
                    'card_info' => $cardInfo
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Error saving card info: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save card information: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Upload card design files
     */
    public function uploadCardDesign(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'front_design' => 'required|image|mimes:jpeg,png,jpg,gif|max:10240', // 10MB max
            'back_design' => 'required|image|mimes:jpeg,png,jpg,gif|max:10240', // 10MB max
            'design_method' => 'required|in:template,custom',
            'selected_template' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        try {
            DB::beginTransaction();

            // Upload front design
            $frontResult = $this->fileUploadService->uploadCardDesign(
                $request->file('front_design'),
                $user->id,
                'front'
            );

            // Upload back design
            $backResult = $this->fileUploadService->uploadCardDesign(
                $request->file('back_design'),
                $user->id,
                'back'
            );

            // Store design information
            $designInfo = [
                'method' => $request->design_method,
                'template' => $request->selected_template,
                'front_design' => $frontResult['url'],
                'front_path' => $frontResult['path'],
                'back_design' => $backResult['url'],
                'back_path' => $backResult['path'],
                'uploaded_at' => now()->toISOString(),
            ];

            $user->update([
                'settings' => array_merge($user->settings ?? [], ['card_design' => $designInfo])
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Card design uploaded successfully',
                'data' => [
                    'front_url' => $frontResult['url'],
                    'back_url' => $backResult['url'],
                    'design_info' => $designInfo
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollback();
            Log::error('Card design upload failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to upload card design: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get the persisted onboarding funnel draft (null when none exists yet).
     */
    public function getDraft(Request $request)
    {
        $user = $request->user();
        $draft = $user->settings['onboarding_draft'] ?? null;

        // Before drafts were tied to their owner in the browser, logging into a
        // second account in the same tab copied the first account's card info
        // into this account's draft. Drop such a draft (and persist the clean
        // version) so it stops coming back.
        if (is_array($draft) && $this->draftHasForeignUploads($draft, $user->id)) {
            $settings = $user->settings ?? [];
            unset($settings['onboarding_draft']);
            $user->update(['settings' => $settings]);

            Log::info('Dropped onboarding draft holding another account\'s uploads', [
                'user_id' => $user->id,
            ]);

            $draft = null;
        }

        return response()->json([
            'success' => true,
            'draft' => $draft,
        ]);
    }

    /**
     * Uploaded files are named after their owner (FileUploadService:
     * company_{userId}_…, card_{side}_{userId}_…). A draft that points at
     * another user's upload came from another account.
     */
    private function draftHasForeignUploads(array $draft, int $userId): bool
    {
        $urls = [
            $draft['cardInfo']['companyLogo'] ?? null,
            $draft['cardDesign']['front'] ?? null,
            $draft['cardDesign']['back'] ?? null,
        ];

        foreach ($urls as $url) {
            if (!is_string($url)) {
                continue;
            }
            if (preg_match('~/(?:company_|card_(?:front|back)_)(\d+)_\d+\.~', $url, $m)
                && (int) $m[1] !== $userId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Persist the onboarding funnel draft into users.settings.onboarding_draft.
     *
     * Only the keys actually present in the request are merged, so saving a single
     * step never wipes data captured by earlier steps. All other settings keys are
     * preserved.
     */
    public function saveDraft(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'plan' => 'nullable|string|in:free,basic,premium,business',
            'cardInfo' => 'nullable|array',
            'cardDesign' => 'nullable|array',
            // Template ids are numeric in the UI, so accept an int as well as a string.
            'selectedTemplate' => ['nullable', fn ($attr, $v, $fail) => is_string($v) || is_int($v) ? null : $fail('The selected template is invalid.')],
            'designMethod' => 'nullable|string',
            'shipping' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        $settings = $user->settings ?? [];
        $draft = $settings['onboarding_draft'] ?? [];

        foreach (['plan', 'cardInfo', 'cardDesign', 'selectedTemplate', 'designMethod', 'shipping'] as $key) {
            if ($request->has($key)) {
                $draft[$key] = $request->input($key);
            }
        }

        // Never store another account's uploads in this account's draft.
        if ($this->draftHasForeignUploads($draft, $user->id)) {
            return response()->json([
                'success' => false,
                'code' => 'FOREIGN_DRAFT',
                'message' => 'This draft belongs to another account and was not saved.',
            ], 422);
        }

        $settings['onboarding_draft'] = $draft;

        $user->update(['settings' => $settings]);

        return response()->json([
            'success' => true,
            'draft' => $draft,
        ]);
    }

    /**
     * Remove the onboarding funnel draft while preserving all other settings keys.
     */
    public function clearDraft(Request $request)
    {
        $user = $request->user();

        $settings = $user->settings ?? [];
        unset($settings['onboarding_draft']);

        $user->update(['settings' => $settings]);

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Get order status
     */
    public function getOrderStatus(Request $request)
    {
        $user = $request->user();

        $nfcCard = $user->nfcCards()->latest()->first();

        if (!$nfcCard) {
            return response()->json([
                'success' => false,
                'message' => 'No order found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => $nfcCard->id,
                'status' => $nfcCard->status,
                'purchase_date' => $nfcCard->purchase_date,
                'estimated_delivery' => $nfcCard->purchase_date->addDays(7)->format('Y-m-d'),
                'subscription_plan' => $nfcCard->subscription_plan,
                'total_amount' => $nfcCard->purchase_amount,
                'payment_method' => $nfcCard->payment_method,
            ]
        ]);
    }
} 