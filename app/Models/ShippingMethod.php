<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingMethod extends Model
{
    public const PRICING_FIXED = 'fixed';
    public const PRICING_TIERS = 'tiers';

    /**
     * بازه‌های آماده تعداد اقلام — ساختار ثابت، ادمین فقط قیمت هر بازه را وارد می‌کند.
     *
     * @var array<string, array{min: int, max: int|null, label: string}>
     */
    public const TIER_DEFINITIONS = [
        '1'     => ['min' => 1,  'max' => 1,    'label' => '۱ قلم'],
        '2'     => ['min' => 2,  'max' => 2,    'label' => '۲ قلم'],
        '3-5'   => ['min' => 3,  'max' => 5,    'label' => '۳ تا ۵ قلم'],
        '6-10'  => ['min' => 6,  'max' => 10,   'label' => '۶ تا ۱۰ قلم'],
        '11-15' => ['min' => 11, 'max' => 15,   'label' => '۱۱ تا ۱۵ قلم'],
        '16+'   => ['min' => 16, 'max' => null, 'label' => '۱۶ قلم به بالا'],
    ];

    protected $fillable = [
        'name',
        'description',
        'cost',
        'pricing_type',
        'tier_prices',
        'free_above',
        'estimated_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'tier_prices' => 'array',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function usesTierPricing(): bool
    {
        return $this->pricing_type === self::PRICING_TIERS;
    }

    /**
     * محاسبه هزینه ارسال.
     *
     * @param  int  $subtotal  جمع مبلغ سفارش (برای آستانه ارسال رایگان)
     * @param  int|null  $quantity  تعداد اقلام — فقط در حالت پلکانی استفاده می‌شود
     */
    public function calculateCost(int $subtotal, ?int $quantity = null): int
    {
        if ($this->free_above && $subtotal >= $this->free_above) {
            return 0;
        }

        if ($this->usesTierPricing()) {
            return $this->tierPriceForQuantity($quantity ?? 1);
        }

        return (int) $this->cost;
    }

    /**
     * قیمت بازه متناظر با تعداد اقلام (فقط حالت پلکانی).
     */
    public function tierPriceForQuantity(int $quantity): int
    {
        $prices = $this->tier_prices ?? [];
        $quantity = max(1, $quantity);

        foreach (self::TIER_DEFINITIONS as $key => $tier) {
            $max = $tier['max'] ?? PHP_INT_MAX;

            if ($quantity >= $tier['min'] && $quantity <= $max) {
                return (int) ($prices[$key] ?? 0);
            }
        }

        // fallback امن: بالاترین بازه
        return (int) ($prices['16+'] ?? 0);
    }

    /**
     * برچسب فارسی یک بازه (برای نمایش در ادمین و فروشگاه).
     */
    public static function tierLabel(string $key): string
    {
        return self::TIER_DEFINITIONS[$key]['label'] ?? $key;
    }
}