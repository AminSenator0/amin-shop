<?php

namespace App\Http\Requests\Admin;

use App\Models\ShippingMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShippingMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'pricing_type' => ['required', 'string', Rule::in([ShippingMethod::PRICING_FIXED, ShippingMethod::PRICING_TIERS])],
            'cost' => ['nullable', 'integer', 'min:0', 'required_if:pricing_type,' . ShippingMethod::PRICING_FIXED],
            'tier_prices' => ['nullable', 'array'],
            'free_above' => ['nullable', 'integer', 'min:1'],
            'estimated_days' => ['nullable', 'integer', 'min:1'],
        ];

        // در حالت پلکانی، هر ۶ بازه آماده باید قیمت داشته باشد
        foreach (array_keys(ShippingMethod::TIER_DEFINITIONS) as $tierKey) {
            $rules["tier_prices.{$tierKey}"] = [
                'nullable',
                'integer',
                'min:0',
                'required_if:pricing_type,' . ShippingMethod::PRICING_TIERS,
            ];
        }

        return $rules;
    }

    public function attributes(): array
    {
        $attributes = [
            'name' => 'نام روش',
            'description' => 'توضیحات',
            'pricing_type' => 'نوع قیمت‌گذاری',
            'cost' => 'هزینه پایه',
            'free_above' => 'آستانه ارسال رایگان',
            'estimated_days' => 'زمان تحویل',
        ];

        foreach (ShippingMethod::TIER_DEFINITIONS as $tierKey => $tier) {
            $attributes["tier_prices.{$tierKey}"] = 'قیمت بازه ' . $tier['label'];
        }

        return $attributes;
    }

    protected function prepareForValidation(): void
    {
        $cost = $this->input('cost');
        $freeAbove = $this->input('free_above');
        $estimatedDays = $this->input('estimated_days');
        $pricingType = trim((string) $this->input('pricing_type', ShippingMethod::PRICING_FIXED));

        $merged = [
            'name' => trim((string) $this->input('name', '')),
            'pricing_type' => $pricingType,
            'cost' => $cost !== null && trim((string) $cost) !== ''
                ? (int) normalize_numeric_string((string) $cost)
                : null,
            'free_above' => $freeAbove !== null && trim((string) $freeAbove) !== ''
                ? (int) normalize_numeric_string((string) $freeAbove)
                : null,
            'estimated_days' => $estimatedDays !== null && trim((string) $estimatedDays) !== ''
                ? (int) normalize_numeric_string((string) $estimatedDays)
                : null,
        ];

        // نرمال‌سازی قیمت بازه‌ها (پشتیبانی از اعداد فارسی/عربی)
        $tierPrices = [];
        $rawTiers = (array) $this->input('tier_prices', []);

        foreach (array_keys(ShippingMethod::TIER_DEFINITIONS) as $tierKey) {
            $raw = $rawTiers[$tierKey] ?? null;
            $tierPrices[$tierKey] = $raw !== null && trim((string) $raw) !== ''
                ? (int) normalize_numeric_string((string) $raw)
                : null;
        }

        $merged['tier_prices'] = $tierPrices;

        // پاک‌سازی متقابل: در هر حالت، فیلدهای حالت دیگر بی‌اثر می‌شوند
        if ($pricingType === ShippingMethod::PRICING_TIERS) {
            $merged['cost'] = 0;
        } else {
            $merged['tier_prices'] = null;
        }

        $this->merge($merged);
    }
}