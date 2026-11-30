<?php

namespace App\Services;

use App\Enums\PresaleStatus;
use App\Models\Order;
use App\Models\PresaleCampaign;
use App\Models\PresaleProduct;
use Illuminate\Support\Facades\DB;

class PresalePricingService
{
    public function __construct(
        private OrderService $orders,
    ) {}

    /**
     * تعیین قیمت نهایی و جریمه یک محصول پیش‌فروش
     * و همگام‌سازی خودکار با همه سفارش‌های مرتبط.
     */
    /**
     * تعیین قیمت نهایی و جریمه یک محصول پیش‌فروش
     * و همگام‌سازی خودکار با سفارش‌هایی که این محصول را دارند.
     */
    public function setProductPricing(PresaleProduct $presaleProduct, int $finalPrice, int $penalty, ?int $actorId = null): void
    {
        DB::transaction(function () use ($presaleProduct, $finalPrice, $penalty, $actorId) {
            // ۱) آپدیت محصول پیش‌فروش
            $presaleProduct->update([
                'final_price'    => $finalPrice,
                'penalty_amount' => $penalty,
            ]);

            // ۲) فقط سفارش‌هایی که «این محصول» را در اقلامشان دارند
            $affectedOrders = Order::where('order_type', 'presale')
                ->where('presale_campaign_id', $presaleProduct->campaign_id)
                ->whereHas('items', function ($q) use ($presaleProduct) {
                    $q->where('presale_product_id', $presaleProduct->id);
                })
                ->whereIn('presale_status', [
                    PresaleStatus::AwaitingFinalPrice->value,
                    PresaleStatus::AwaitingPayment->value,
                    PresaleStatus::PartiallyPaid->value,
                ])
                ->lockForUpdate()
                ->get();

            foreach ($affectedOrders as $order) {
                // آپدیت قیمت نهایی فقط روی اقلام همین محصول
                foreach ($order->items as $item) {
                    if ($item->presale_product_id === $presaleProduct->id) {
                        $item->update([
                            'presale_final_price' => $finalPrice,
                            'presale_penalty'     => $penalty,
                        ]);
                    }
                }

                // رفرش اقلام و محاسبه‌ی مجدد جمع‌ها
                $order->load('items');

                $allPriced      = true;
                $finalTotal     = 0;
                $penaltiesTotal = 0;

                foreach ($order->items as $item) {
                    if ($item->presale_product_id) {
                        // ⚠️ اگر حتی یک قلم پیش‌فروش هنوز قیمت نهایی ندارد،
                        // از قیمت بیعانه جایگزین استفاده نکن — سفارش همچنان منتظر قیمت بماند
                        if ($item->presale_final_price === null) {
                            $allPriced = false;
                            continue;
                        }

                        $finalTotal     += $item->presale_final_price * $item->quantity;
                        $penaltiesTotal += ($item->presale_penalty ?? 0) * $item->quantity;
                    } else {
                        // قلم عادی (غیر پیش‌فروش): همان قیمت snapshot سبد
                        $finalTotal += $item->price * $item->quantity;
                    }
                }

                if (! $allPriced) {
                    // هنوز همه محصولات قیمت نهایی نگرفته‌اند → فقط اقلام آپدیت شدند
                    $this->orders->logActivity($order, 'presale_price_set', "قیمت نهایی برای «{$presaleProduct->product->name}» تعیین شد؛ در انتظار قیمت سایر محصولات.");
                    continue;
                }

                $order->update([
                    'presale_final_total'     => $finalTotal,
                    'presale_penalties_total' => $penaltiesTotal,
                    'presale_status'          => PresaleStatus::AwaitingPayment->value,
                ]);

                $this->orders->logActivity($order, 'presale_price_set', "قیمت نهایی و جریمه برای «{$presaleProduct->product->name}» تعیین شد.");
            }
        });
    }
    /**
     * بستن کمپین.
     */
    public function closeCampaign(PresaleCampaign $campaign, ?int $actorId = null): void
    {
        DB::transaction(function () use ($campaign, $actorId) {
            $campaign->update([
                'status'    => 'closed',
                'closed_at' => now(),
            ]);

            $orders = Order::where('order_type', 'presale')
                ->where('presale_campaign_id', $campaign->id)
                                    ->whereIn('presale_status', [
                    PresaleStatus::AwaitingFinalPrice->value,
                    PresaleStatus::AwaitingPayment->value,
                    PresaleStatus::PartiallyPaid->value,
                ])
                ->get();

            foreach ($orders as $order) {
                $this->orders->logActivity($order, 'campaign_closed', 'کمپین پیش‌فروش بسته شد.');
            }
        });
    }

    /**
     * تمدید مهلت تسویه یک سفارش.
     */
    public function extendDeadline(Order $order, int $days, ?int $actorId = null): void
    {
        if (! $order->isPresale()) {
            throw new \RuntimeException('این سفارش پیش‌فروش نیست.');
        }

        $order->update([
            'presale_deadline_at' => now()->addDays($days),
        ]);

        $this->orders->logActivity($order, 'deadline_extended', "مهلت تسویه {$days} روز تمدید شد.");
    }

    /**
     * لغو سفارش پیش‌فروش و استرداد به کیف پول.
     */
    public function cancelOrder(Order $order, string $reason, ?int $actorId = null): void
    {
        if (! $order->isPresale()) {
            throw new \RuntimeException('این سفارش پیش‌فروش نیست.');
        }

        if ($order->presale_refunded_at) {
            throw new \RuntimeException('این سفارش قبلاً لغو و استرداد شده است.');
        }

        DB::transaction(function () use ($order, $reason, $actorId) {
            // استرداد به کیف پول
            app(PresalePaymentService::class)->refundToWallet($order);

            $order->update([
                'status'              => \App\Enums\OrderStatus::Cancelled,
                'payment_status'      => \App\Enums\PaymentStatus::Refunded,
                'presale_status'      => PresaleStatus::Cancelled->value,
                'presale_refunded_at' => now(),
            ]);

            $this->orders->logActivity($order, 'cancelled', "لغو پیش‌فروش: {$reason}");
        });
    }
}