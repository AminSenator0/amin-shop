<?php

namespace App\Http\Requests\User;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class StoreExchangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order $order */
        $order = $this->route('order');

        return $order && (int) $order->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        /** @var Order $order */
        $order = $this->route('order');
        $order->loadMissing('items');

        $rules = [
            'items' => ['required', 'array', 'min:1'],
        ];

        // برای هر قلم سفارش: تعداد مجاز بین ۰ تا تعداد خریداری‌شده
        foreach ($order->items as $item) {
            $rules["items.{$item->id}"] = ['nullable', 'integer', 'min:0', 'max:'.(int) $item->quantity];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'items.required' => 'حداقل یک قلم از سفارش را برای تعویض انتخاب کنید.',
            'items.array' => 'اقلام انتخاب‌شده معتبر نیستند.',
        ];
    }

    /**
     * حداقل یک قلم با تعداد بیشتر از صفر انتخاب شده باشد.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $selected = collect($this->input('items', []))
                ->filter(fn ($qty) => (int) $qty > 0);

            if ($selected->isEmpty()) {
                $validator->errors()->add('items', 'حداقل یک قلم با تعداد بیشتر از صفر انتخاب کنید.');
            }
        });
    }

    /**
     * خروجی نرمال‌شده برای ExchangeService::create()
     *
     * @return array<int, array{order_item_id: int, quantity: int}>
     */
    public function selectedItems(): array
    {
        return collect($this->validated('items', []))
            ->filter(fn ($qty) => (int) $qty > 0)
            ->map(fn ($qty, $itemId) => [
                'order_item_id' => (int) $itemId,
                'quantity' => (int) $qty,
            ])
            ->values()
            ->all();
    }
}