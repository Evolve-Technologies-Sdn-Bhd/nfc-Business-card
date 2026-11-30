<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Single-row checkout settings: flat shipping fee and max cards per order.
 */
class CheckoutSetting extends Model
{
    protected $fillable = [
        'shipping_fee',
        'shipping_label',
        'max_card_quantity',
    ];

    protected $casts = [
        'shipping_fee' => 'decimal:2',
        'max_card_quantity' => 'integer',
    ];

    /**
     * The settings row, created from the config defaults when missing.
     */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first()
            ?? static::create([
                'shipping_fee' => (float) config('payment.checkout.shipping_fee', 5.00),
                'shipping_label' => 'Standard delivery (5-7 business days)',
                'max_card_quantity' => (int) config('payment.checkout.max_card_quantity', 5),
            ]);
    }
}
