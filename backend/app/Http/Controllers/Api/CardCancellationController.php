<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\NfcCard;
use App\Models\Refund;
use App\Services\CardCancellationPolicy;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Customer-side "cancel order / request refund" for one card in My Cards.
 * Every rule lives in CardCancellationPolicy so the button the customer
 * sees and what the server accepts can never disagree.
 */
class CardCancellationController extends Controller
{
    public function __construct(
        protected CardCancellationPolicy $policy,
        protected NotificationService $notificationService,
    ) {
    }

    /**
     * GET /api/nfc-cards/cancellation-options — one evaluation per card the
     * user manages, keyed by card id.
     */
    public function options(Request $request)
    {
        $user = $request->user();
        $cards = NfcCard::where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if ($user->isBusinessAccount()) {
                    $q->orWhere('business_account_id', $user->id);
                }
            })
            ->with('transaction')
            ->get();

        return response()->json([
            'success' => true,
            'options' => $this->policy->evaluateMany($cards, $user),
            'reasons' => RefundController::REASONS,
        ]);
    }

    /**
     * POST /api/nfc-cards/{nfcCard}/cancel — cancel an unpaid order, or send
     * a refund request for a paid card whose production has not started.
     */
    public function cancel(Request $request, NfcCard $nfcCard)
    {
        $user = $request->user();
        $option = $this->policy->evaluate($nfcCard, $user);

        if (!$option['eligible']) {
            return response()->json(['success' => false, 'message' => $option['reason'], 'option' => $option], 422);
        }

        if ($option['action'] === 'cancel_order') {
            return $this->cancelUnpaidOrder($request, $nfcCard, $user);
        }

        // request_refund: same rules and notifications as an invoice refund
        // request, for this card's share of the payment.
        $request->merge([
            'invoice_id' => $option['invoice_id'],
            'amount' => $option['refund_amount'],
        ]);
        $response = app(RefundController::class)->store($request);

        if ($response->getStatusCode() === 201) {
            $refundId = $response->getData(true)['refund']['refund_id'] ?? null;
            $refund = $refundId ? Refund::where('refund_id', $refundId)->first() : null;
            if ($refund) {
                $refund->update(['metadata' => array_merge($refund->metadata ?? [], [
                    'nfc_card_id' => $nfcCard->id,
                    'card_reference' => $nfcCard->card_id,
                    'requested_via' => 'my_cards',
                    'cancel_card_on_approval' => true,
                ])]);
            }

            $payload = $response->getData(true);
            $payload['message'] = 'Cancellation request sent. Production is on hold while our team reviews it, and we will notify you of the decision.';
            $payload['option'] = $this->policy->evaluate($nfcCard->fresh(), $user);

            return response()->json($payload, 201);
        }

        return $response;
    }

    private function cancelUnpaidOrder(Request $request, NfcCard $nfcCard, $user)
    {
        $validator = Validator::make($request->all(), [
            'notes' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $reason = 'Cancelled by customer before payment' . ($request->filled('notes') ? ': ' . trim($request->input('notes')) : '');

        DB::transaction(function () use ($nfcCard, $user, $reason) {
            $nfcCard->update([
                'status' => 'cancelled',
                'cancelled_by' => $user->id,
                'cancelled_reason' => $reason,
            ]);

            $transaction = $this->policy->transactionFor($nfcCard);
            if ($transaction && !in_array($transaction->status, ['succeeded', 'partially_refunded', 'refunded'], true)) {
                $transaction->update(['status' => 'cancelled', 'failure_message' => $reason]);
            }
        });

        try {
            ActivityLog::logActivity($user, 'nfc_card_cancelled', "Cancelled unpaid card order {$nfcCard->card_id}", [
                'entity_type' => 'nfc_card',
                'entity_id' => $nfcCard->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Card cancellation not audited: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Your order has been cancelled. You were not charged.',
            'nfc_card' => $nfcCard->fresh(),
            'option' => $this->policy->evaluate($nfcCard->fresh(), $user),
        ]);
    }
}
