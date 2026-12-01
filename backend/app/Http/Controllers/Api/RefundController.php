<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\PaymentService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Refunds.
 *
 * Customers request a refund for one of their paid invoices; every request is
 * reviewed by an admin with the billing.refunds permission (there is no
 * auto-approval: a physical card may already be printed or shipped). Approving
 * sends the money back through Fiuu, or — for manual bank transfers — records
 * the admin's payout reference. Customer and admins are notified at each step.
 */
class RefundController extends Controller
{
    public const REASONS = [
        'duplicate' => 'I was charged twice',
        'error' => 'Payment or order error',
        'requested' => 'I no longer need it',
        'fraudulent' => "I didn't make this payment",
        'other' => 'Other',
    ];

    public function __construct(
        protected PaymentService $paymentService,
        protected NotificationService $notificationService,
    ) {
    }

    /**
     * POST /api/refunds — customer requests a refund for one of their invoices.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'invoice_id' => 'required|integer',
            'reason' => 'required|in:' . implode(',', array_keys(self::REASONS)),
            'notes' => 'required_if:reason,other|nullable|string|max:1000',
            'amount' => 'nullable|numeric|min:0.01',
            'accept_policy' => 'accepted',
        ], [
            'notes.required_if' => 'Please tell us why you are requesting a refund.',
            'accept_policy.accepted' => 'Please confirm you have read the refund policy.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        $invoice = Invoice::where('id', $request->integer('invoice_id'))->where('user_id', $user->id)->first();
        $transaction = $invoice?->transaction;

        if (!$invoice || !$transaction || $transaction->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }

        if (!in_array($transaction->status, ['succeeded', 'partially_refunded'], true)) {
            return response()->json(['success' => false, 'message' => 'Only paid invoices can be refunded.'], 422);
        }

        $refundable = (float) $transaction->refundable_amount;
        if ($refundable <= 0) {
            return response()->json(['success' => false, 'message' => 'This invoice has already been fully refunded.'], 422);
        }

        $amount = round((float) ($request->input('amount') ?? $refundable), 2);
        if ($amount > $refundable + 0.001) {
            return response()->json(['success' => false, 'message' => 'The amount is more than can be refunded (RM ' . number_format($refundable, 2) . ').'], 422);
        }

        // One open request per payment, so it can never be refunded twice.
        $open = Refund::where('transaction_id', $transaction->id)->whereIn('status', ['pending', 'processing'])->exists();
        if ($open) {
            return response()->json(['success' => false, 'message' => 'A refund request for this invoice is already being reviewed.'], 409);
        }

        $refund = Refund::create([
            'transaction_id' => $transaction->id,
            'user_id' => $user->id,
            'provider' => $transaction->provider,
            'amount' => $amount,
            'currency' => $transaction->currency ?: 'MYR',
            'status' => 'pending',
            'reason' => $request->input('reason'),
            'notes' => trim((string) $request->input('notes')) ?: null,
            'metadata' => [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'requested_via' => 'customer_portal',
            ],
        ]);

        $this->audit($user, 'refund_requested', "Requested a refund of {$refund->currency} " . number_format($amount, 2) . " for invoice {$invoice->invoice_number}", $refund);

        $this->notifySafely(fn () => $this->notificationService->create($user, 'system_message', [
            'system_message' => "We received your refund request for invoice {$invoice->invoice_number} (RM " . number_format($amount, 2) . '). Our team will review it and let you know.',
            'icon' => '↩️',
            'action_url' => '/dashboard/invoices',
            'action_text' => 'View invoices',
        ]));

        $admins = User::where('is_admin', true)->get()->filter(fn (User $a) => $a->hasAdminPermission('billing.refunds'))->pluck('id')->all();
        if ($admins) {
            $this->notifySafely(fn () => $this->notificationService->createForMultiple($admins, 'system_message', [
                'system_message' => "New refund request from {$user->email}: invoice {$invoice->invoice_number}, RM " . number_format($amount, 2) . ' (' . self::REASONS[$refund->reason] . ').',
                'icon' => '↩️',
                'priority' => 'high',
                'action_url' => '/AdminManagement/refunds',
                'action_text' => 'Review refund',
            ]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Refund request sent. We will review it and notify you.',
            'refund' => $this->present($refund),
        ], 201);
    }

    /**
     * Legacy entry point by transaction reference. Same rules as store().
     */
    public function requestRefund(Request $request, $transactionId)
    {
        $transaction = Transaction::where('transaction_id', $transactionId)->where('user_id', $request->user()->id)->first();
        $invoice = $transaction ? Invoice::where('transaction_id', $transaction->id)->whereNull('parent_invoice_id')->first() : null;
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Invoice not found.'], 404);
        }
        $request->merge(['invoice_id' => $invoice->id]);

        return $this->store($request);
    }

    /**
     * GET /api/refunds — the customer's own refund requests.
     */
    public function index(Request $request)
    {
        $refunds = Refund::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'refunds' => $refunds->map(fn (Refund $r) => $this->present($r))->values(),
            'reasons' => self::REASONS,
        ]);
    }

    /**
     * GET /api/refunds/{refundId}
     */
    public function show(Request $request, $refundId)
    {
        $refund = Refund::where('refund_id', $refundId)->where('user_id', $request->user()->id)->first();
        if (!$refund) {
            return response()->json(['success' => false, 'message' => 'Refund not found.'], 404);
        }

        return response()->json(['success' => true, 'refund' => $this->present($refund)]);
    }

    /**
     * POST /api/admin/payments/refunds/{refund}/process — approve or reject.
     */
    public function processRefund(Request $request, $refundId)
    {
        $refund = Refund::where('refund_id', $refundId)->with(['transaction', 'user'])->first();
        if (!$refund) {
            return response()->json(['success' => false, 'message' => 'Refund not found.'], 404);
        }

        $isGateway = $refund->transaction?->provider === 'fiuu';
        $validator = Validator::make($request->all(), [
            'action' => 'required|in:approve,reject',
            'notes' => 'required_if:action,reject|nullable|string|max:1000',
            // Money for manual bank transfers is sent by the admin outside the
            // system; the transfer reference is the proof that it was sent.
            'payout_reference' => ($isGateway ? 'nullable' : 'required_if:action,approve') . '|nullable|string|max:100',
        ], [
            'notes.required_if' => 'Tell the customer why the refund is rejected.',
            'payout_reference.required_if' => 'Enter the bank transfer reference for the money you sent back.',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        // A refund the gateway refused stays open: the admin can retry it or reject it.
        if (!in_array($refund->status, ['pending', 'failed'], true)) {
            return response()->json(['success' => false, 'message' => 'This refund has already been processed.'], 409);
        }

        $admin = $request->user();
        $invoiceNumber = $refund->metadata['invoice_number'] ?? null;
        $what = $invoiceNumber ? "invoice {$invoiceNumber}" : 'your payment';

        if ($request->input('action') === 'reject') {
            $refund->update([
                'status' => 'cancelled',
                'notes' => $refund->notes,
                'processed_by' => $admin->id,
                'processed_at' => now(),
                'metadata' => array_merge($refund->metadata ?? [], ['decision_note' => $request->input('notes')]),
            ]);
            $this->audit($admin, 'refund_rejected', "Rejected refund {$refund->refund_id}", $refund);
            if ($refund->user) {
                $this->notifySafely(fn () => $this->notificationService->create($refund->user, 'system_message', [
                    'system_message' => "Your refund request for {$what} was not approved. Reason: " . $request->input('notes'),
                    'icon' => '↩️',
                    'priority' => 'high',
                    'action_url' => '/dashboard/invoices',
                    'action_text' => 'View invoices',
                ]));
            }

            return response()->json(['success' => true, 'message' => 'Refund rejected and the customer was notified.', 'refund' => $this->present($refund->fresh())]);
        }

        try {
            $refund = $this->paymentService->processRefund($refund->transaction, [
                'amount' => (float) $refund->amount,
                'reason' => $refund->reason,
                'notes' => $refund->notes,
                'processed_by' => $admin->id,
                'decision_note' => $request->input('notes'),
                'payout_reference' => $request->input('payout_reference'),
            ], $refund);
        } catch (Exception $e) {
            Log::error('Refund approval failed', ['refund_id' => $refund->refund_id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'The refund could not be processed: ' . $e->getMessage()], 500);
        }

        if ($refund->status !== 'succeeded') {
            $this->audit($admin, 'refund_failed', "Refund {$refund->refund_id} failed at the gateway", $refund);

            // 422, not 502: a 502 from the app is indistinguishable from the
            // server being down, and Nginx / Cloudflare can replace its body,
            // so the admin never saw why the gateway refused.
            return response()->json([
                'success' => false,
                'code' => 'gateway_refused',
                'message' => 'The payment gateway did not accept the refund. It is marked as failed; nothing was changed on the payment.' . ($refund->failure_message ? ' Gateway said: ' . $refund->failure_message : ''),
                'refund' => $this->present($refund),
            ], 422);
        }

        // A cancellation sent from My Cards: the refunded card is cancelled,
        // and the plan that came with it ends (unless another paid card keeps it).
        $endedPlan = null;
        $cardId = $refund->metadata['nfc_card_id'] ?? null;
        if ($cardId && !empty($refund->metadata['cancel_card_on_approval'])) {
            $card = \App\Models\NfcCard::find($cardId);
            if ($card && $card->canCancel()) {
                $card->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $admin->id,
                    'cancelled_reason' => "Cancelled by customer request, refunded ({$refund->refund_id})",
                ]);
            }
            if ($card && $card->status === 'cancelled') {
                try {
                    $endedPlan = app(\App\Services\CardCancellationPolicy::class)
                        ->endPlanForRefundedCard($card, "Card {$card->card_id} cancelled and refunded ({$refund->refund_id})");
                } catch (\Throwable $e) {
                    Log::error('Plan not ended after card refund', ['refund_id' => $refund->refund_id, 'error' => $e->getMessage()]);
                }
            }
        }

        $this->audit($admin, 'refund_approved', "Approved refund {$refund->refund_id} ({$refund->currency} " . number_format((float) $refund->amount, 2) . ')', $refund);
        if ($refund->user) {
            $this->notifySafely(fn () => $this->notificationService->create($refund->user, 'system_message', [
                'system_message' => "Your refund of RM " . number_format((float) $refund->amount, 2) . " for {$what} was approved. "
                    . ($isGateway ? 'It goes back to your original payment method; banks usually take 5–14 working days.' : 'The money has been transferred to your bank account.')
                    . ($endedPlan ? ' Your card is cancelled and the ' . ucfirst($endedPlan) . ' plan that came with it has ended.' : ''),
                'icon' => '✅',
                'priority' => 'high',
                'action_url' => '/dashboard/invoices',
                'action_text' => 'View invoices',
            ]));
        }

        return response()->json([
            'success' => true,
            'message' => 'Refund approved and the customer was notified.' . ($endedPlan ? ' The card is cancelled and the customer\'s ' . ucfirst($endedPlan) . ' plan has ended.' : ''),
            'refund' => $this->present($refund),
            'plan_ended' => $endedPlan,
        ]);
    }

    private function present(Refund $refund): array
    {
        $meta = $refund->metadata ?? [];

        return [
            'id' => $refund->id,
            'refund_id' => $refund->refund_id,
            'transaction_id' => $refund->transaction_id,
            'invoice_id' => $meta['invoice_id'] ?? null,
            'invoice_number' => $meta['invoice_number'] ?? null,
            'amount' => (float) $refund->amount,
            'currency' => $refund->currency,
            'status' => $refund->status,
            'reason' => $refund->reason,
            'reason_label' => self::REASONS[$refund->reason] ?? ucfirst((string) $refund->reason),
            'notes' => $refund->notes,
            'decision_note' => $meta['decision_note'] ?? null,
            'failure_message' => $refund->failure_message,
            'nfc_card_id' => $meta['nfc_card_id'] ?? null,
            'card_reference' => $meta['card_reference'] ?? null,
            'requested_via' => $meta['requested_via'] ?? null,
            'processed_at' => $refund->processed_at,
            'created_at' => $refund->created_at,
        ];
    }

    private function audit(User $actor, string $type, string $description, Refund $refund): void
    {
        try {
            ActivityLog::logActivity($actor, $type, $description, [
                'entity_type' => 'refund',
                'entity_id' => $refund->id,
                'metadata' => ['refund_id' => $refund->refund_id, 'amount' => (float) $refund->amount, 'status' => $refund->status],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notifySafely(callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $e) {
            Log::warning('Refund notification failed: ' . $e->getMessage());
        }
    }

    /**
     * Pending refunds for the admin review page.
     */
    public function getPendingRefunds(Request $request)
    {
        try {
            $admin = auth()->user();
            
            if (!$admin->is_admin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Admin access required.',
                ], 403);
            }

            $perPage = (int) $request->get('per_page', 20);
            $perPage = max(1, min(100, $perPage));

            $query = Refund::whereIn('status', ['pending', 'failed'])
                ->with(['user', 'transaction']);

            if ($search = $request->query('search')) {
                $query->where(function ($q) use ($search) {
                    $q->where('refund_id', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($uq) use ($search) {
                            $uq->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        })
                        ->orWhereHas('transaction', function ($tq) use ($search) {
                            $tq->where('transaction_id', 'like', "%{$search}%");
                        });
                });
            }

            $refunds = $query->orderBy('created_at', 'asc')->paginate($perPage);

            $pendingTotal = (float) Refund::whereIn('status', ['pending', 'failed'])->sum('amount');

            return response()->json([
                'success' => true,
                'refunds' => $refunds,
                'pending_total' => $pendingTotal,
            ]);

        } catch (Exception $e) {
            Log::error('Failed to fetch pending refunds', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch pending refunds',
            ], 500);
        }
    }
}
