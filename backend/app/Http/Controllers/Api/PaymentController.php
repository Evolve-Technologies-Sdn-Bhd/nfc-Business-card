<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use App\Services\PaymentSettings;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Exception;

class PaymentController extends Controller
{
    protected $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    /**
     * Get available payment methods/rails
     */
    public function getPaymentRails()
    {
        try {
            $rails = [];
            $settings = app(PaymentSettings::class);

            // Card payments
            if ($settings->isRailEnabled('card')) {
                $rails['card'] = [
                    'enabled' => true,
                    'name' => 'Credit/Debit Card',
                    'description' => 'Visa, Mastercard, AMEX',
                    'icon' => '💳',
                    'min_amount' => config('payment.rails.card.min_amount'),
                    'max_amount' => config('payment.rails.card.max_amount'),
                    'fee_percentage' => config('payment.rails.card.fee_percentage'),
                    'fee_fixed' => config('payment.rails.card.fee_fixed'),
                ];
            }

            // FPX
            if ($settings->isRailEnabled('fpx')) {
                $rails['fpx'] = [
                    'enabled' => true,
                    'name' => 'FPX Online Banking',
                    'description' => 'Malaysian banks',
                    'icon' => '🏦',
                    'min_amount' => config('payment.rails.fpx.min_amount'),
                    'max_amount' => config('payment.rails.fpx.max_amount'),
                    'fee_percentage' => config('payment.rails.fpx.fee_percentage'),
                    'banks' => config('payment.rails.fpx.banks'),
                ];
            }

            // DuitNow
            if ($settings->isRailEnabled('duitnow')) {
                $rails['duitnow'] = [
                    'enabled' => true,
                    'name' => 'DuitNow Online Banking',
                    'description' => 'Instant bank transfer',
                    'icon' => '💰',
                    'min_amount' => config('payment.rails.duitnow.min_amount'),
                    'max_amount' => config('payment.rails.duitnow.max_amount'),
                ];
            }

            // E-wallets
            if ($settings->isRailEnabled('ewallet')) {
                $wallets = [];
                foreach (config('payment.rails.ewallet.wallets') as $key => $wallet) {
                    if (!$settings->isWalletEnabled($key)) {
                        continue;
                    }
                    $wallets[$key] = [
                        'name' => $wallet['name'],
                        'logo' => $wallet['logo'],
                        'enabled' => true,
                    ];
                }

                $rails['ewallet'] = [
                    'enabled' => true,
                    'name' => 'E-Wallet',
                    'description' => 'Touch n Go, GrabPay, Boost, ShopeePay',
                    'icon' => '📱',
                    'min_amount' => config('payment.rails.ewallet.min_amount'),
                    'max_amount' => config('payment.rails.ewallet.max_amount'),
                    'wallets' => $wallets,
                ];
            }

            // Manual bank transfer
            if ($settings->isRailEnabled('manual_bank')) {
                $rails['manual_bank'] = [
                    'enabled' => true,
                    'name' => 'Manual Bank Transfer',
                    'description' => 'Direct transfer to our bank account',
                    'icon' => '🏛️',
                    'accounts' => $settings->bankAccounts(),
                    'instructions' => $settings->instructions() ?: null,
                    'verification_required' => config('payment.rails.manual_bank.verification_required'),
                ];
            }

            return response()->json([
                'success' => true,
                'payment_rails' => $rails,
            ]);

        } catch (Exception $e) {
            Log::error('Error fetching payment rails', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment methods',
            ], 500);
        }
    }

    /**
     * Public checkout configuration.
     *
     * Exposes the physical-card unit price, flat shipping fee and the maximum
     * per-order card quantity so the frontend order summary stays in sync with
     * the backend pricing configuration (config/payment.php → 'checkout').
     */
    public function getCheckoutConfig()
    {
        $settings = \App\Models\CheckoutSetting::current();
        $cardTypes = \App\Models\CardType::active()->ordered()->get();
        $default = $cardTypes->firstWhere('is_default', true) ?? $cardTypes->first();

        return response()->json([
            'success' => true,
            'data' => [
                'currency' => config('payment.currency', 'MYR'),
                // Kept for older clients: the default card type's price.
                'card_unit_price' => $default ? (float) $default->price : null,
                'default_card_type_id' => $default?->id,
                'card_types' => $cardTypes->map(fn ($type) => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'slug' => $type->slug,
                    'material' => $type->material,
                    'description' => $type->description,
                    'price' => (float) $type->price,
                ])->values(),
                'shipping_fee' => (float) $settings->shipping_fee,
                'shipping_label' => $settings->shipping_label,
                'max_card_quantity' => (int) $settings->max_card_quantity,
            ],
        ]);
    }

    /**
     * What buying ?plan= means for the signed-in account, so checkout can price
     * an extra card without the plan and show the downgrade notice up front.
     */
    public function planChange(Request $request)
    {
        $request->validate(['plan' => 'required|in:basic,premium,business']);

        return response()->json([
            'success' => true,
            'data' => app(\App\Services\CheckoutPricingService::class)
                ->planChange($request->user(), $request->query('plan')),
        ]);
    }

    /** Price and dates for renewing the signed-in account's plan. */
    public function renewalQuote(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => app(\App\Services\CheckoutPricingService::class)->renewalQuote($request->user()),
        ]);
    }

    /**
     * Initiate a payment
     */
    public function initiatePayment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'payment_rail' => 'required|in:card,fpx,duitnow,ewallet,manual_bank',
            'description' => 'nullable|string|max:500',
            'metadata' => 'nullable|array',

            // For Fiuu redirect-based flow, these are optional since user selects on Fiuu's page
            // Card specific - optional for redirect flow
            'payment_method_id' => 'nullable|string',

            // FPX specific - optional for redirect flow (user selects bank on Fiuu page)
            'bank_code' => 'nullable|string',

            // E-wallet specific - optional for redirect flow (user selects wallet on Fiuu page)
            'wallet_type' => 'nullable|in:tng,grabpay,boost,shopeepay',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        // Refuse a method the admin (or the environment) has switched off.
        $paymentSettings = app(PaymentSettings::class);
        if (!$paymentSettings->isRailEnabled($request->payment_rail)) {
            return response()->json([
                'success' => false,
                'message' => 'This payment method is not available right now. Please choose another one.',
            ], 422);
        }
        if ($request->payment_rail === 'ewallet' && $request->filled('wallet_type') && !$paymentSettings->isWalletEnabled($request->wallet_type)) {
            return response()->json([
                'success' => false,
                'message' => 'This e-wallet is not available right now. Please choose another one.',
            ], 422);
        }

        $data = $request->all();

        // Onboarding card checkout: price it on the server and refuse an amount
        // that doesn't match, instead of trusting the prices the client sent.
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        // Renewing the account's own plan: plan price only, no card. Priced
        // and checked here like a card checkout.
        if (($metadata['order_kind'] ?? null) === \App\Services\CheckoutPricingService::KIND_RENEWAL) {
            $pricing = app(\App\Services\CheckoutPricingService::class);
            $renewal = $pricing->renewalQuote(auth()->user());

            if (!$renewal['can_renew']) {
                return response()->json([
                    'success' => false,
                    'code' => 'cannot_renew',
                    'message' => $renewal['reason'],
                ], 422);
            }

            $expected = round($renewal['plan_price'] + $pricing->railFee($renewal['plan_price'], $request->payment_rail), 2);
            if (abs($expected - (float) $request->amount) > 0.015) {
                return response()->json([
                    'success' => false,
                    'code' => 'price_changed',
                    'message' => 'Prices have changed since this page was loaded. Please refresh the page and try again.',
                    'expected_amount' => $expected,
                ], 422);
            }

            $data['amount'] = $expected;
            // Only server-decided values: the client cannot pick the plan or period.
            $data['metadata'] = [
                'order_kind' => \App\Services\CheckoutPricingService::KIND_RENEWAL,
                'plan' => $renewal['plan'],
                'plan_price' => $renewal['plan_price'],
                'renew_subscription_id' => $renewal['subscription_id'],
            ];
            $data['description'] = ucfirst($renewal['plan']) . ' plan renewal';
            $metadata = [];
        }

        $isCardCheckout = array_key_exists('plan', $metadata)
            || array_key_exists('card_quantity', $metadata)
            || array_key_exists('card_type_id', $metadata);

        if ($isCardCheckout) {
            $pricing = app(\App\Services\CheckoutPricingService::class);
            $pricedPlan = $metadata['priced_plan'] ?? $metadata['plan'] ?? null;

            // What this purchase means for the account is decided here, never
            // by the client: an extra card on the plan already active is
            // charged for the cards only; a lower plan needs the customer to
            // have seen what they lose.
            $change = $pricing->planChange(auth()->user(), $pricedPlan);

            if (($metadata['order_kind'] ?? null) === $pricing::KIND_ADD_ON
                && $change['kind'] !== $pricing::KIND_ADD_ON) {
                return response()->json([
                    'success' => false,
                    'code' => 'subscription_required',
                    'message' => 'Your subscription is no longer active on this plan. Please choose a plan to order a card.',
                    'plan_change' => $change,
                ], 422);
            }

            if ($change['kind'] === $pricing::KIND_DOWNGRADE
                && !filter_var($metadata['downgrade_acknowledged'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return response()->json([
                    'success' => false,
                    'code' => 'downgrade_requires_ack',
                    'message' => 'Moving to a lower plan changes what your cards and profile can do. Please review and confirm the change.',
                    'plan_change' => $change,
                ], 422);
            }

            $quote = $pricing->quote(
                $pricedPlan,
                $metadata['card_type_id'] ?? null,
                $metadata['card_quantity'] ?? 1,
                $change['kind'] === $pricing::KIND_ADD_ON
            );
            $fee = $pricing->railFee($quote['subtotal'], $request->payment_rail);
            $expected = round($quote['subtotal'] + $fee, 2);

            if (abs($expected - (float) $request->amount) > 0.015) {
                Log::warning('Checkout amount mismatch', [
                    'user_id' => auth()->id(),
                    'sent' => (float) $request->amount,
                    'expected' => $expected,
                    'quote' => $quote,
                ]);

                return response()->json([
                    'success' => false,
                    'code' => 'price_changed',
                    'message' => 'Prices have changed since this page was loaded. Please refresh the page and try again.',
                    'expected_amount' => $expected,
                ], 422);
            }

            $data['amount'] = $expected;
            unset($quote['subtotal'], $quote['card_total']);
            $data['metadata'] = array_merge($metadata, $quote, [
                // Server-decided; fulfilment reads these, so the client's values are replaced.
                'plan' => $quote['priced_plan'],
                'order_kind' => $change['kind'],
                'previous_plan' => $change['current_plan'],
            ]);
        }

        try {
            $user = auth()->user();

            // Dispatch to appropriate payment method
            $transaction = match ($request->payment_rail) {
                'card' => $this->paymentService->processCardPayment($user, $data),
                'fpx' => $this->paymentService->processFPXPayment($user, $data),
                'ewallet' => $this->paymentService->processEWalletPayment($user, $data),
                'manual_bank' => $this->paymentService->createManualBankTransfer($user, $data),
                default => throw new Exception('Unsupported payment rail'),
            };

            // Order lifecycle record created alongside the transaction.
            $order = $transaction->order;

            // Log transaction initiation
            Log::info('Payment initiated', [
                'transaction_id' => $transaction->transaction_id,
                'user_id' => $user->id,
                'amount' => $transaction->amount,
                'rail' => $request->payment_rail,
            ]);

            // Manual bank transfer: return the reference code + bank accounts so
            // the checkout can render the transfer instructions and the receipt
            // upload form. Without this the frontend's `bank_details` is undefined
            // and the upload step never appears.
            $bankDetails = null;
            if ($request->payment_rail === 'manual_bank') {
                $accounts = $paymentSettings->bankAccounts();
                $bankDetails = [
                    'reference_code' => $transaction->bank_reference_code,
                    'instructions' => $paymentSettings->instructions() ?: null,
                    'account_name' => $accounts[0]['account_name'] ?? null,
                    'banks' => array_map(fn ($account) => [
                        'name' => $account['bank_name'] ?? '',
                        'account_number' => $account['account_number'] ?? '',
                        'swift' => $account['swift'] ?? null,
                    ], $accounts),
                ];
            }

            return response()->json([
                'success' => true,
                'message' => 'Payment initiated successfully',
                'bank_details' => $bankDetails,
                'order' => $order ? [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'type' => $order->type,
                    'total' => $order->total,
                    'currency' => $order->currency,
                ] : null,
                'order_number' => $order?->order_number,
                'transaction' => [
                    'id' => $transaction->id,
                    'transaction_id' => $transaction->transaction_id,
                    'order_id' => $order?->id,
                    'order_number' => $order?->order_number,
                    'amount' => $transaction->amount,
                    'currency' => $transaction->currency,
                    'status' => $transaction->status,
                    'payment_rail' => $transaction->payment_rail,
                    'client_secret' => $transaction->client_secret ?? null, // For 3DS (Stripe legacy)
                    'requires_action' => $transaction->status === 'pending',
                    'metadata' => $transaction->metadata,
                    'created_at' => $transaction->created_at,
                    // Fiuu specific - redirect URL and form data
                    'redirect_url' => $transaction->metadata['redirect_url'] ?? null,
                    'payment_form_data' => $transaction->metadata['payment_form_data'] ?? null,
                ],
            ], 201);

        } catch (Exception $e) {
            Log::error('Payment initiation failed', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Confirm payment after 3DS authentication
     */
    public function confirmPayment(Request $request, $transactionId)
    {
        $validator = Validator::make($request->all(), [
            'payment_intent_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = auth()->user();
            $transaction = Transaction::where('transaction_id', $transactionId)
                ->where('user_id', $user->id)
                ->firstOrFail();

            // Verify the payment intent matches
            if ($transaction->provider_transaction_id !== $request->payment_intent_id) {
                throw new Exception('Payment intent mismatch');
            }

            // For Stripe, the webhook will update the status
            // Here we just return the current status
            $transaction->refresh();

            return response()->json([
                'success' => true,
                'transaction' => [
                    'id' => $transaction->id,
                    'transaction_id' => $transaction->transaction_id,
                    'status' => $transaction->status,
                    'amount' => $transaction->amount,
                    'currency' => $transaction->currency,
                ],
            ]);

        } catch (Exception $e) {
            Log::error('Payment confirmation failed', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to confirm payment',
            ], 500);
        }
    }

    /**
     * Get transaction details
     */
    public function getTransaction($transactionId)
    {
        try {
            $user = auth()->user();
            $transaction = Transaction::where('transaction_id', $transactionId)
                ->where('user_id', $user->id)
                ->with(['paymentMethod', 'refunds'])
                ->firstOrFail();

            return response()->json([
                'success' => true,
                'transaction' => [
                    'id' => $transaction->id,
                    'transaction_id' => $transaction->transaction_id,
                    'type' => $transaction->type,
                    'payment_rail' => $transaction->payment_rail,
                    'amount' => $transaction->amount,
                    'currency' => $transaction->currency,
                    'fee' => $transaction->fee,
                    'net_amount' => $transaction->net_amount,
                    'status' => $transaction->status,
                    'description' => $transaction->description,
                    'card_last4' => $transaction->card_last4,
                    'bank_name' => $transaction->bank_name,
                    'ewallet_type' => $transaction->ewallet_type,
                    'bank_reference_code' => $transaction->bank_reference_code,
                    'payment_proof_url' => $transaction->payment_proof_url,
                    'refunds' => $transaction->refunds,
                    'refundable_amount' => $transaction->refundable_amount,
                    'created_at' => $transaction->created_at,
                    'updated_at' => $transaction->updated_at,
                ],
            ]);

        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction not found',
            ], 404);
        }
    }

    /**
     * Get transaction history
     */
    public function getTransactionHistory(Request $request)
    {
        try {
            $user = auth()->user();
            $perPage = $request->get('per_page', 15);

            $query = Transaction::where('user_id', $user->id)
                ->with(['paymentMethod', 'refunds']);

            // Filters
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('payment_rail')) {
                $query->where('payment_rail', $request->payment_rail);
            }

            if ($request->has('type')) {
                $query->where('type', $request->type);
            }

            // Date range
            if ($request->has('from_date')) {
                $query->where('created_at', '>=', $request->from_date);
            }

            if ($request->has('to_date')) {
                $query->where('created_at', '<=', $request->to_date);
            }

            $transactions = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return response()->json([
                'success' => true,
                'transactions' => $transactions,
            ]);

        } catch (Exception $e) {
            Log::error('Failed to fetch transaction history', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch transactions',
            ], 500);
        }
    }

    /**
     * Upload payment proof for manual bank transfer
     */
    public function uploadPaymentProof(Request $request, $transactionId)
    {
        $validator = Validator::make($request->all(), [
            'proof_file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120', // 5MB
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = auth()->user();
            $transaction = Transaction::where('transaction_id', $transactionId)
                ->where('user_id', $user->id)
                ->whereIn('payment_rail', ['manual_bank', 'manual_bank_transfer'])
                ->firstOrFail();

            // Upload file
            $file = $request->file('proof_file');
            $filename = 'payment_proof_' . $transaction->transaction_id . '_' . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('payment_proofs', $filename, 'public');
            $fileUrl = '/storage/' . $path;

            // Update transaction
            $transaction = $this->paymentService->uploadPaymentProof($transaction, $fileUrl);

            // Auto sync linked NFC Card order
            if ($transaction->nfc_card_id) {
                $nfcCard = \App\Models\NfcCard::find($transaction->nfc_card_id);
                if ($nfcCard && in_array($nfcCard->status, ['pending_payment', 'awaiting_payment_verification'])) {
                    $nfcCard->update([
                        'status' => 'awaiting_payment_verification',
                    ]);
                }
            }

            Log::info('Payment proof uploaded', [
                'transaction_id' => $transaction->transaction_id,
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Payment proof uploaded successfully. Awaiting verification.',
                'transaction' => [
                    'id' => $transaction->id,
                    'transaction_id' => $transaction->transaction_id,
                    'status' => $transaction->status,
                    'payment_proof_url' => $transaction->payment_proof_url,
                    'payment_proof_uploaded_at' => $transaction->payment_proof_uploaded_at,
                ],
            ]);

        } catch (Exception $e) {
            Log::error('Payment proof upload failed', [
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to upload payment proof',
            ], 500);
        }
    }

    /**
     * Calculate payment fees
     */
    public function calculateFees(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:1',
            'payment_rail' => 'required|in:card,fpx,duitnow,ewallet,manual_bank,manual_bank_transfer',
        ]);

        if ($validator->fails()) {
            Log::warning('calculate-fees rejected', ['input' => $request->only('amount', 'currency', 'payment_rail'), 'errors' => $validator->errors()->toArray()]);
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $amount = $request->amount;
            $rail = $request->payment_rail;

            // Handle manual_bank_transfer alias
            if ($rail === 'manual_bank_transfer') {
                $rail = 'manual_bank';
            }

            $railConfig = config("payment.rails.{$rail}");

            if (!$railConfig) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid payment rail',
                ], 400);
            }

            $feePercentage = $railConfig['fee_percentage'] ?? 0;
            $feeFixed = $railConfig['fee_fixed'] ?? 0;

            $percentageFee = ($amount * $feePercentage / 100);
            $fee = $percentageFee + $feeFixed;
            $totalAmount = $amount + $fee;
            $netAmount = $amount - $fee;

            return response()->json([
                'success' => true,
                'calculation' => [
                    'amount' => round($amount, 2),
                    'subtotal' => round($amount, 2),
                    'fee' => round($fee, 2),
                    'fees' => [
                        'percentage_fee' => round($percentageFee, 2),
                        'fixed_fee' => round($feeFixed, 2),
                        'total_fee' => round($fee, 2),
                    ],
                    'fee_percentage' => $feePercentage,
                    'fee_fixed' => $feeFixed,
                    'total' => round($totalAmount, 2),
                    'total_amount' => round($totalAmount, 2),
                    'net_amount' => round($netAmount, 2),
                    'currency' => config('payment.currency', 'MYR'),
                ],
            ]);

        } catch (Exception $e) {
            Log::error('Fee calculation error', [
                'error' => $e->getMessage(),
                'amount' => $request->amount ?? null,
                'rail' => $request->payment_rail ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to calculate fees',
            ], 500);
        }
    }
}
