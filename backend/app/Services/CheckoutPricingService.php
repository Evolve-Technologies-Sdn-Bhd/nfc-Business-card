<?php

namespace App\Services;

use App\Models\CardType;
use App\Models\CheckoutSetting;
use App\Models\PlanPrice;
use Illuminate\Validation\ValidationException;

/**
 * Server-side price of an onboarding checkout (plan + physical cards + shipping).
 *
 * The checkout page shows the same numbers, but the payment amount is checked
 * against this quote so a tampered request can't change what is charged.
 */
class CheckoutPricingService
{
    /**
     * @return array{priced_plan: string, plan_price: float, card_type_id: int, card_type: string,
     *               card_type_slug: string, card_unit_price: float, card_quantity: int,
     *               card_total: float, shipping_cost: float, subtotal: float}
     *
     * @throws ValidationException when the plan or card type can't be ordered
     */
    public function quote(?string $planType, $cardTypeId, $quantity): array
    {
        $plan = PlanPrice::active()->where('plan_type', (string) $planType)->first();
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
