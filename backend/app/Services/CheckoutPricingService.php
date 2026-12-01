<?php

namespace App\Services;

use App\Models\CardType;
use App\Models\CheckoutSetting;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Server-side price of an onboarding checkout (plan + physical cards + shipping).
 *
 * The checkout page shows the same numbers, but the payment amount is checked
 * against this quote so a tampered request can't change what is charged.
 */
class CheckoutPricingService
{
    /** Plan tiers, lowest first, used to tell an upgrade from a downgrade. */
    public const PLAN_RANK = ['free' => 0, 'basic' => 1, 'premium' => 2, 'business' => 3];

    public const KIND_NEW = 'new';
    public const KIND_ADD_ON = 'add_on';
    public const KIND_UPGRADE = 'upgrade';
    public const KIND_DOWNGRADE = 'downgrade';
    public const KIND_RENEWAL = 'renewal';

    /**
     * Renewing the customer's own plan: the plan price only, no card. The new
     * period starts when the current one ends (early renewal adds on), or now
     * when it has already ended.
     *
     * @return array{can_renew: bool, reason: ?string, subscription_id: ?int, plan: ?string,
     *               plan_price: float, currency: string, status: ?string,
     *               current_period_end: ?string, cancelled_at: ?string, new_period_end: ?string}
     */
    public function renewalQuote(User $user): array
    {
        $subscription = Subscription::where('user_id', $user->id)
            ->latest('created_at')
            ->latest('id')
            ->first();

        $quote = [
            'can_renew' => false,
            'reason' => null,
            'subscription_id' => $subscription?->id,
            'plan' => $subscription ? strtolower((string) $subscription->plan_type) : null,
            'plan_price' => 0.0,
            'currency' => $subscription?->currency ?: config('payment.currency', 'MYR'),
            'status' => $subscription?->status,
            'current_period_end' => $subscription?->current_period_end?->toIso8601String(),
            'cancelled_at' => $subscription?->cancelled_at?->toIso8601String(),
            'new_period_end' => null,
        ];

        if (!$subscription) {
            return ['reason' => 'You have no plan to renew. Choose a plan to get started.'] + $quote;
        }
        // Business is set up and billed by NFCGo; Free has nothing to pay for.
        if (!in_array($quote['plan'], ['basic', 'premium'], true)) {
            return ['reason' => 'This plan is renewed through NFCGo. Please contact support.'] + $quote;
        }

        $price = PlanPrice::active()->where('plan_type', $quote['plan'])->first();
        if (!$price) {
            return ['reason' => 'This plan can no longer be renewed. Please choose another plan.'] + $quote;
        }

        $start = $this->renewalStart($subscription);

        return array_merge($quote, [
            'can_renew' => true,
            'plan_price' => round((float) $price->price, 2),
            'currency' => $price->currency ?: $quote['currency'],
            'new_period_end' => $this->addInterval($start, $subscription->interval)->toIso8601String(),
        ]);
    }

    /** When a renewal's paid period begins. */
    public function renewalStart(Subscription $subscription): \Illuminate\Support\Carbon
    {
        $end = $subscription->current_period_end;

        return in_array($subscription->status, ['active', 'past_due'], true) && $end && $end->isFuture()
            ? $end->copy()
            : now();
    }

    public function addInterval(\Illuminate\Support\Carbon $from, ?string $interval): \Illuminate\Support\Carbon
    {
        return match (strtolower((string) $interval)) {
            'monthly' => $from->copy()->addMonth(),
            'weekly' => $from->copy()->addWeek(),
            default => $from->copy()->addYear(),
        };
    }

    /**
     * What buying $targetPlan means for this account right now.
     *
     *  - new       : no active paid subscription; the plan is bought in full.
     *  - add_on    : the subscription is active on this same plan; only the
     *                cards (and shipping) are charged, the subscription is untouched.
     *  - upgrade   : active on a lower plan; the new plan is bought in full.
     *  - downgrade : active on a higher plan; the customer must be told what
     *                they lose before paying, and every card moves to the new plan.
     *
     * @return array{kind: string, current_plan: ?string, target_plan: string, lost_features: array<int, string>}
     */
    public function planChange(?User $user, ?string $targetPlan): array
    {
        $target = strtolower((string) $targetPlan);
        $current = null;

        if ($user && app(EntitlementService::class)->hasActiveSubscription($user)) {
            $current = strtolower((string) $user->subscription_plan);
        }

        $kind = self::KIND_NEW;
        if ($current !== null && isset(self::PLAN_RANK[$target], self::PLAN_RANK[$current])) {
            $kind = match (true) {
                $target === $current => self::KIND_ADD_ON,
                self::PLAN_RANK[$target] > self::PLAN_RANK[$current] => self::KIND_UPGRADE,
                default => self::KIND_DOWNGRADE,
            };
        }

        return [
            'kind' => $kind,
            'current_plan' => $current,
            'target_plan' => $target,
            'lost_features' => $kind === self::KIND_DOWNGRADE
                ? $this->lostFeatures($current, $target)
                : [],
        ];
    }

    /**
     * Features listed on the current plan that the target plan does not list,
     * from the admin-managed plan prices.
     */
    protected function lostFeatures(string $from, string $to): array
    {
        $features = PlanPrice::whereIn('plan_type', [$from, $to])
            ->get()
            ->mapWithKeys(fn ($plan) => [$plan->plan_type => array_values(array_filter((array) $plan->features, 'is_string'))]);

        $keep = array_map('mb_strtolower', $features[$to] ?? []);

        return array_values(array_filter(
            $features[$from] ?? [],
            fn ($feature) => !in_array(mb_strtolower($feature), $keep, true)
        ));
    }

    /**
     * @return array{priced_plan: string, plan_price: float, card_type_id: int, card_type: string,
     *               card_type_slug: string, card_unit_price: float, card_quantity: int,
     *               card_total: float, shipping_cost: float, subtotal: float}
     *
     * @throws ValidationException when the plan or card type can't be ordered
     */
    public function quote(?string $planType, $cardTypeId, $quantity, bool $cardsOnly = false): array
    {
        // An extra card on an active subscription: the plan is already paid
        // for, so only the cards and shipping are charged. Business team cards
        // come out of the company's card quota instead (POST /nfc-cards).
        $plan = $cardsOnly
            ? (in_array($planType, ['basic', 'premium'], true) ? (object) ['plan_type' => $planType, 'price' => 0] : null)
            : PlanPrice::active()->where('plan_type', (string) $planType)->first();
        if (!$plan) {
            throw ValidationException::withMessages([
                'metadata.plan' => 'This plan is not available for checkout.',
            ]);
        }

        $cardType = $cardTypeId
            ? CardType::active()->find($cardTypeId)
            : CardType::defaultActive();
        if (!$cardType) {
            throw ValidationException::withMessages([
                'metadata.card_type_id' => 'The selected card type is not available.',
            ]);
        }

        $settings = CheckoutSetting::current();
        $max = max(1, (int) $settings->max_card_quantity);
        $quantity = (int) $quantity;
        if ($quantity < 1 || $quantity > $max) {
            throw ValidationException::withMessages([
                'metadata.card_quantity' => "Card quantity must be between 1 and {$max}.",
            ]);
        }

        $planPrice = round((float) $plan->price, 2);
        $unitPrice = round((float) $cardType->price, 2);
        $cardTotal = round($unitPrice * $quantity, 2);
        $shipping = round((float) $settings->shipping_fee, 2);

        return [
            'priced_plan' => $plan->plan_type,
            'plan_price' => $planPrice,
            'card_type_id' => $cardType->id,
            'card_type' => $cardType->name,
            'card_type_slug' => $cardType->slug,
            'card_unit_price' => $unitPrice,
            'card_quantity' => $quantity,
            'card_total' => $cardTotal,
            'shipping_cost' => $shipping,
            'subtotal' => round($planPrice + $cardTotal + $shipping, 2),
        ];
    }

    /**
     * Gateway fee for a rail, same formula as PaymentController::calculateFees.
     * Manual bank transfers carry no fee.
     */
    public function railFee(float $amount, string $rail): float
    {
        if (in_array($rail, ['manual_bank', 'manual_bank_transfer'], true)) {
            return 0.0;
        }

        $config = config("payment.rails.{$rail}", []);
        $pct = (float) ($config['fee_percentage'] ?? 0);
        $fixed = (float) ($config['fee_fixed'] ?? 0);

        return round(($amount * $pct / 100) + $fixed, 2);
    }
}
