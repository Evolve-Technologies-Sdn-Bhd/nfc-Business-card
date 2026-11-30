<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A physical NFC card type (material) the customer can order, with its unit price.
 */
class CardType extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'material',
        'description',
        'price',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The card type checkout falls back to: the active default, else the first active one.
     */
    public static function defaultActive(): ?self
    {
        return static::active()->where('is_default', true)->ordered()->first()
            ?? static::active()->ordered()->first();
    }
}
