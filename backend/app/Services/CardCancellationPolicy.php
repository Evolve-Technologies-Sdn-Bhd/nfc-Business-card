<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\NfcCard;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a customer may do to cancel one card, per the Refund Policy
 * (version of 30 November 2026):
 *
 *  - §2 Before production: cancel for a full refund. After the design is
 *    approved the order goes into production ("processing") and can no
 *    longer be cancelled.
 *  - §3 Damaged / defective / wrong item: claim within 7 days of delivery,
 *    with photos — reviewed by support, not self-service.
 *  - §4 Lost parcel: contact us if not arrived within 14 days of shipping;
 *    refunded only after a courier investigation — not self-service.
 *  - §5 Subscriptions (digital cards): no refund for the current period.
 *
 * So the customer gets a button in exactly two cases:
 *  - cancel_order:   not paid yet (pending_payment) — nothing to refund.
 *  - request_refund: paid, production not started (payment_verified) — a
 *                    refund request the team reviews; approving it cancels
 *                    the card.
 * Everything else returns a reason (and where relevant, how to contact us).
 */
class CardCancellationPolicy
{
    public const POLICY_URL = '/legal/refund';

    public function evaluate(NfcCard $card, User $user): array
    {
        $base = [
            'card_id' => $card->id,
            'action' => null,
            'eligible' => false,
            'reason' => null,
            'policy_section' => null,
            'policy_url' => self::POLICY_URL,
            'refund_amount' => null,
            'currency' => 'MYR',
            'open_refund' => null,
        ];

        $isOwner = (int) $card->user_id === (int) $user->id;
        $isBusinessAdmin = $user->isBusinessAccount() && (int) $card->business_account_id === (int) $user->id;
        if (!$isOwner && !$isBusinessAdmin) {
            return ['reason' => 'You do not manage this card.'] + $base;
        }

        if ($card->is_digital) {
            return [
                'reason' => 'Digital cards are part of your subscription. Cancelling keeps access until the end of the paid period; the current period is not refunded.',
                'policy_section' => '5',
            ] + $base;
        }

        $transaction = $this->transactionFor($card);
        $openRefund = $transaction
            ? Refund::where('transaction_id', $transaction->id)->whereIn('status', ['pending', 'processing', 'failed'])->latest('id')->first()
            : null;
        if ($openRefund) {
            return [
                'reason' => 'Your refund request for this card is being reviewed. We will notify you of the decision.',
                'open_refund' => [
                    'refund_id' => $openRefund->refund_id,
                    'status' => $openRefund->status,
                    'amount' => (float) $openRefund->amount,
                    'created_at' => $openRefund->created_at,
                ],
            ] + $base;
        }

        switch ($card->status) {
            case 'pending_payment':
                return [
                    'action' => 'cancel_order',
                    'eligible' => true,
                    'reason' => 'You have not paid for this order yet, so cancelling costs nothing.',
                    'policy_section' => '2',
                ] + $base;

            case 'awaiting_payment_verification':
                return [
                    'reason' => 'We are checking your payment. Once it is verified you can cancel for a full refund, as long as production has not started.',
                    'policy_section' => '2',
                ] + $base;

            case 'payment_verified':
                return $this->refundOption($card, $user, $transaction, $base);

            case 'processing':
                return [
                    'reason' => 'Production has started. Each card is custom-made, so the order can no longer be cancelled or refunded.',
                    'policy_section' => '2',
                ] + $base;

            case 'shipped':
                return [
                    'reason' => 'Your card is on its way. If it has not arrived within 14 days of shipping, contact us and we will check with the courier; a confirmed lost parcel is replaced or fully refunded.',
                    'policy_section' => '4',
                ] + $base;

            case 'delivered':
            case 'active':
            case 'inactive':
                return [
                    'reason' => 'Delivered cards cannot be cancelled. If the card arrived damaged, defective or wrong, contact us within 7 days of delivery with photos for a free replacement or refund.',
                    'policy_section' => '3',
                ] + $base;

            default:
                return ['reason' => 'This card can no longer be cancelled.'] + $base;
        }
    }

    /**
     * Policy evaluations for many cards at once (one per card id).
     */
    public function evaluateMany(iterable $cards, User $user): array
    {
        $out = [];
        foreach ($cards as $card) {
            $out[$card->id] = $this->evaluate($card, $user);
        }

        return $out;
    }

    /**
     * After a card refund is approved: end the plan that card's purchase gave
     * (a card order includes a year of Basic/Premium). The plan stays when the
     * customer still has another paid physical card, since that card's
     * purchase also grants it. Business plans are managed by admins and are
     * never touched here. Returns the plan that was ended, or null.
     */
    public function endPlanForRefundedCard(NfcCard $card, string $reason): ?string
    {
        $user = $card->user;
        if (!$user || $this->hasOtherPaidCard($card, $user)) {
            return null;
        }

        // Prefer the subscription this card's order created; else the live one.
        $order = $this->transactionFor($card)?->order;
        $subscription = $order?->subscription_id ? Subscription::find($order->subscription_id) : null;
        if (!$subscription || !in_array($subscription->status, ['active', 'past_due', 'trialing'], true)) {
            $subscription = Subscription::where('user_id', $user->id)
                ->whereIn('status', ['active', 'past_due', 'trialing'])
                ->latest('id')
                ->first();
        }

        $plan = strtolower((string) ($subscription->plan_type ?? $user->subscription_plan));
        if (!in_array($plan, ['basic', 'premium'], true)) {
            return null;
        }

        DB::transaction(function () use ($subscription, $user, $reason) {
            $subscription?->cancel($reason);
            // Set after the subscription observer's write-through, and make
            // sure the hourly users ↔ subscriptions sync cannot revive it.
            $user->update([
                'subscription_plan' => 'free',
                'subscription_active' => false,
                'subscription_end_date' => now(),
            ]);
        });

        return $plan;
    }

    /** The plan that would end if this card's refund were approved, or null. */
    public function planWouldEnd(NfcCard $card, User $user): ?string
    {
        if ($this->hasOtherPaidCard($card, $user)) {
            return null;
        }
        $plan = strtolower((string) $user->subscription_plan);

        return in_array($plan, ['basic', 'premium'], true) ? $plan : null;
    }

    private function hasOtherPaidCard(NfcCard $card, User $user): bool
    {
        return NfcCard::where('user_id', $user->id)
            ->where('id', '!=', $card->id)
            ->physical()
            ->whereIn('status', ['payment_verified', 'processing', 'shipped', 'delivered', 'active'])
            ->exists();
    }

    public function transactionFor(NfcCard $card): ?Transaction
    {
        return $card->transaction ?? Transaction::where('nfc_card_id', $card->id)->latest('id')->first();
    }

    public function invoiceFor(Transaction $transaction): ?Invoice
    {
        return Invoice::where('transaction_id', $transaction->id)
            ->doesntHave('regeneratedVersions')
            ->latest('id')
            ->first();
    }

    private function refundOption(NfcCard $card, User $user, ?Transaction $transaction, array $base): array
    {
        $contact = 'Please contact us with your order number and we will cancel it for you.';

        if (!$transaction || !in_array($transaction->status, ['succeeded', 'partially_refunded'], true)) {
            return ['reason' => 'We could not find the payment for this card. ' . $contact, 'policy_section' => '2'] + $base;
        }
        // The refund goes back to whoever paid.
        if ((int) $transaction->user_id !== (int) $user->id) {
            return ['reason' => 'This card was paid for by another account. The account that paid can cancel it.', 'policy_section' => '2'] + $base;
        }
        $invoice = $this->invoiceFor($transaction);
        if (!$invoice || (int) $invoice->user_id !== (int) $user->id) {
            return ['reason' => 'We could not find the invoice for this card. ' . $contact, 'policy_section' => '2'] + $base;
        }

        $refundable = round((float) $transaction->refundable_amount, 2);
        if ($refundable <= 0) {
            return ['reason' => 'This payment has already been refunded.', 'policy_section' => '2'] + $base;
        }

        // One payment can cover several cards: refund this card's share.
        $cardAmount = (float) $card->purchase_amount;
        $amount = $cardAmount > 0 ? min($cardAmount, $refundable) : $refundable;

        $planEnds = $this->planWouldEnd($card, $user);

        return [
            'action' => 'request_refund',
            'eligible' => true,
            'reason' => 'Production has not started, so you can cancel this card for a full refund. Our team reviews the request before the money is sent back.'
                . ($planEnds ? ' If it is approved, the ' . ucfirst($planEnds) . ' plan that came with this card also ends.' : ''),
            'plan_ends' => $planEnds,
            'policy_section' => '2',
            'refund_amount' => round($amount, 2),
            'currency' => $transaction->currency ?: 'MYR',
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ] + $base;
    }
}
