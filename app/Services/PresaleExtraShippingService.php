<?php

namespace App\Services;

use App\Enums\WalletReferenceType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PresaleExtraShipping;
use App\Models\ShippingMethod;
use App\Models\Wallet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PresaleExtraShippingService
{
    /**
     * پرداخت‌های معلق قدیمی‌تر از این مقدار، منقضی محسوب می‌شوند
     * تا کتاب‌هایشان دوباره قابل انتخاب شوند.
     */
    public const PENDING_TTL_MINUTES = 60;

public function __construct(
    private WalletService $wallets,
    private GatewayManager $gateway,
) {}
    /**
     * آیتم‌های آماده ارسال: وضعیت چاپ «آماده عرضه» + بدون پست اضافی فعال قبلی.
     *
     * @return Collection<int, OrderItem>
     */
    public function readyItems(Order $order): Collection
    {
        $usedItemIds = $this->usedOrderItemIds($order);

        return $order->items()
            ->with('presaleProduct')
            ->get()
            ->filter(function (OrderItem $item) use ($usedItemIds) {
                if (in_array((int) $item->id, $usedItemIds, true)) {
                    return false;
                }

                $presaleProduct = $item->presaleProduct;

                return $presaleProduct && $presaleProduct->isReadyForRelease();
            })
            ->values();
    }

    public function hasReadyItems(Order $order): bool
    {
        return $this->readyItems($order)->isNotEmpty();
    }

    /**
     * آیدی آیتم‌هایی که قبلاً در یک پست اضافی فعال ثبت شده‌اند.
     * پرداخت‌های معلقِ منقضی‌شده (بسته شدن تب مرورگر و…) آیتم را قفل نمی‌کنند.
     */
    public function usedOrderItemIds(Order $order): array
    {
        return PresaleExtraShipping::where('order_id', $order->id)
            ->where(function ($q) {
                $q->whereIn('status', [
                    PresaleExtraShipping::STATUS_PAID,
                    PresaleExtraShipping::STATUS_SHIPPED,
                ])->orWhere(function ($qq) {
                    $qq->where('status', PresaleExtraShipping::STATUS_PENDING)
                        ->where('created_at', '>=', now()->subMinutes(self::PENDING_TTL_MINUTES));
                });
            })
            ->get()
            ->flatMap(fn (PresaleExtraShipping $es) => collect($es->items ?? [])->pluck('order_item_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * هزینه پست اضافی بر اساس روش ارسال و تعداد اقلام.
     * subtotal=0 می‌دهیم تا آستانه «ارسال رایگان بالای X» هرگز روی پست اضافی اعمال نشود.
     */
    public function quote(ShippingMethod $method, int $itemCount): int
    {
        return $method->calculateCost(0, max(1, $itemCount));
    }

    public function activeShippingMethods(): Collection
    {
        return ShippingMethod::where('is_active', true)->latest('id')->get();
    }

    /**
     * پرداخت با کیف پول — اتمیک و idempotent (از مسیر WalletService).
     */
    public function payWithWallet(Order $order, array $orderItemIds, int $shippingMethodId): PresaleExtraShipping
    {
        return DB::transaction(function () use ($order, $orderItemIds, $shippingMethodId) {
            $selection = $this->resolveSelection($order, $orderItemIds);
            $method = $this->resolveMethod($shippingMethodId);
            $amount = $this->quote($method, $selection['items_count']);

            if ($amount < 1) {
                throw new \RuntimeException('هزینه این روش ارسال صفر است؛ برای پست اضافی روش دیگری انتخاب کنید.');
            }

            $wallet = Wallet::where('user_id', $order->user_id)->lockForUpdate()->first();

            if (! $wallet || ! $wallet->is_active || (int) $wallet->balance < $amount) {
                throw new \RuntimeException('موجودی کیف پول برای پرداخت پست اضافی کافی نیست.');
            }

            $extraShipping = PresaleExtraShipping::create([
                'order_id' => $order->id,
                'user_id' => $order->user_id,
                'shipping_method_id' => $method->id,
                'shipping_method_name' => $method->name,
                'items' => $selection['items'],
                'items_count' => $selection['items_count'],
                'amount' => $amount,
                'method' => 'wallet',
                'status' => PresaleExtraShipping::STATUS_PAID,
                'paid_at' => now(),
            ]);

            $this->wallets->debit(
                $wallet,
                $amount,
                WalletReferenceType::PresaleExtraShipping,
                $extraShipping->id,
                'پست اضافی سفارش '.$order->order_number,
            );

            return $extraShipping;
        }, 3);
    }

    /**
     * شروع پرداخت آنلاین — رکورد pending ساخته و به درگاه هدایت می‌کند.
     *
     * @return array{extra_shipping: PresaleExtraShipping, redirect_url: string}
     */
    public function requestZarinpal(Order $order, array $orderItemIds, int $shippingMethodId): array
    {
        $selection = $this->resolveSelection($order, $orderItemIds);
        $method = $this->resolveMethod($shippingMethodId);
        $amount = $this->quote($method, $selection['items_count']);

$driver = $this->gateway->driver();

// حداقل مبلغ هر درگاه طبق مستندات: زیبال ۱٬۰۰۰ ریال / زرین‌پال ۱۰٬۰۰۰ ریال
$minRials = match (true) {
    $driver instanceof ZibalService => 1000,
    $driver instanceof JibitService  => 5000,
    default                          => 10000,
};

if ($driver->amountInRials($amount) < $minRials) {
    throw new \RuntimeException('مبلغ پست اضافی برای پرداخت آنلاین کمتر از حد مجاز درگاه است؛ لطفاً با کیف پول پرداخت کنید.');
}

        $extraShipping = PresaleExtraShipping::create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'shipping_method_id' => $method->id,
            'shipping_method_name' => $method->name,
            'items' => $selection['items'],
            'items_count' => $selection['items_count'],
            'amount' => $amount,
            'method' => $this->gateway->active(),
            'status' => PresaleExtraShipping::STATUS_PENDING,
        ]);

        $payment = $driver->requestPayment($order, $amount);

        $extraShipping->update(['authority' => $payment['authority']]);

        return [
            'extra_shipping' => $extraShipping,
            'redirect_url' => $payment['redirect_url'],
        ];
    }

    /**
     * تایید پرداخت زرین‌پال در کال‌بک — idempotent.
     *
     * @return bool true اگر همین حالا تایید شد، false اگر قبلاً تایید شده بود
     */
    public function markPaidFromZarinpal(PresaleExtraShipping $extraShipping): bool
    {
        // قفل واقعی داخل تراکنش — چک وضعیت و آپدیت باید اتمیک باشند
        return \Illuminate\Support\Facades\DB::transaction(function () use ($extraShipping) {
            $locked = PresaleExtraShipping::lockForUpdate()->find($extraShipping->id);

            if (! $locked || $locked->isPaid()) {
                return false;
            }

            // ستون method رکورد، درگاه واقعی پرداخت را دارد
            $verify = $this->gateway->driverFor($locked->method)
                ->verifyPayment((string) $locked->authority, (int) $locked->amount);

            $locked->update([
                'status' => PresaleExtraShipping::STATUS_PAID,
                'ref_id' => (string) $verify['ref_id'],
                'paid_at' => now(),
            ]);

            return true;
        });
    }
    public function markFailed(PresaleExtraShipping $extraShipping, string $reason): void
    {
        if ($extraShipping->status === PresaleExtraShipping::STATUS_PENDING) {
            $extraShipping->update([
                'status' => PresaleExtraShipping::STATUS_FAILED,
                'failure_reason' => $reason,
            ]);
        }
    }

    /**
     * اعتبارسنجی انتخاب کاربر و ساخت اسنپ‌شات آیتم‌ها — همیشه سمت سرور.
     *
     * @return array{items: array<int, array<string, mixed>>, items_count: int}
     */
    private function resolveSelection(Order $order, array $orderItemIds): array
    {
        $ready = $this->readyItems($order)->keyBy(fn (OrderItem $item) => (int) $item->id);

        $selectedIds = collect($orderItemIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($selectedIds->isEmpty()) {
            throw new \RuntimeException('حداقل یک کتاب را برای ارسال انتخاب کنید.');
        }

        $items = [];
        $count = 0;

        foreach ($selectedIds as $itemId) {
            $item = $ready->get($itemId);

            if (! $item) {
                throw new \RuntimeException('یکی از کتاب‌های انتخاب‌شده آماده ارسال نیست یا قبلاً برای آن پست اضافی ثبت شده است.');
            }

            $items[] = [
                'order_item_id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
            ];
            $count += (int) $item->quantity;
        }

        return ['items' => $items, 'items_count' => max(1, $count)];
    }

    private function resolveMethod(int $shippingMethodId): ShippingMethod
    {
        $method = ShippingMethod::whereKey($shippingMethodId)->where('is_active', true)->first();

        if (! $method) {
            throw new \RuntimeException('روش ارسال انتخاب‌شده معتبر یا فعال نیست.');
        }

        return $method;
    }
}