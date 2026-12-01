<?php
// app/Services/C2CPaymentService.php
namespace App\Services;

use App\Models\C2CPayment;
use App\Models\Order;

class C2CPaymentService
{
    /**
     * تولید مبلغ دقیق ریالی و ثبت در دیتابیس
     */
    public function create(Order $order): C2CPayment
    {
        // اگر قبلاً ساخته شده، همان را برگردان
        if ($order->c2cPayment) {
            return $order->c2cPayment;
        }

        $toman = (int) $order->gatewayPayable();
        $rialBase = $toman * 10;             // تبدیل به ریال
        $randomSuffix = random_int(100, 9990); // یک عدد ۳ تا ۴ رقمی برای شناسایی
        
        // اطمینان از یکتا بودن (در صورت تصادم بسیار نادر)
        do {
            $exactRial = $rialBase + $randomSuffix;
            $exists = C2CPayment::where('exact_rial', $exactRial)
                ->where('status', 'pending')
                ->exists();
        } while ($exists);

        return C2CPayment::create([
            'order_id'     => $order->id,
            'exact_rial'   => $exactRial,
            'expires_at'   => now()->addMinutes(15),
            'status'       => 'pending',
        ]);
    }


        public function createForInstallment(Order $order, int $amountToman): \App\Models\C2CPayment
    {
        // پاک کردن C2C قبلی (برای deposit)
         if ($order->c2cPayment) {
            // فقط رکوردهای قابل‌بازگشت پاک می‌شوند؛ رسید آپلودشده یا تاییدشده حفظ می‌ماند
            if (in_array($order->c2cPayment->status, ['pending', 'expired'])) {
                $order->c2cPayment->delete();
            }
        }

        $rialBase = $amountToman * 10;
        $randomSuffix = random_int(100, 9990);

        do {
            $exactRial = $rialBase + $randomSuffix;
            $exists = \App\Models\C2CPayment::where('exact_rial', $exactRial)
                ->where('status', 'pending')
                ->exists();
        } while ($exists);

        return \App\Models\C2CPayment::create([
            'order_id'     => $order->id,
            'exact_rial'   => $exactRial,
            'expires_at'   => now()->addHours(24),
            'status'       => 'pending',
        ]);
    }

    /**
     * تأیید از طریق اپ موبایل (بر اساس مبلغ واریزی)
     */
    public function verifyByAmount(int $amount): ?C2CPayment
    {
        $payment = C2CPayment::where('exact_rial', $amount)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->with('order')
            ->first();

        if ($payment) {
            $payment->update([
                'status'      => 'verified',
                'verified_at' => now(),
            ]);
            
            // آپدیت وضعیت سفارش اصلی
            $payment->order->update([
                'payment_status' => 'paid',
                'status'         => 'processing' // یا هر وضعیت دلخواه
            ]);
        }

        return $payment;
    }

        /**
     * تأیید خودکار پرداخت از مسیر بررسی گوشی فروشنده.
     * دقیقاً همان منطق Admin\C2CPaymentController@verify — با قفل و محافظت در برابر تداخل با ادمین.
     */
    public function verifyByCheck(\App\Models\C2CPayment $payment): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($payment) {
            $locked = C2CPayment::lockForUpdate()->findOrFail($payment->id);

            // اگر ادمین قبلاً تایید یا رد کرده، گوشی حق دخالت ندارد
            if (! in_array($locked->status, ['pending', 'receipt_uploaded'])) {
                return;
            }

            $locked->update([
                'status'      => 'verified',
                'verified_at' => now(),
            ]);

            $order = $locked->order;

            // ─── پیش‌فروش: همان مسیر ادمین ───
            if ($order->order_type === 'presale') {
                $pp = \App\Models\PresalePayment::where('order_id', $order->id)
                    ->where('method', 'c2c')
                    ->where('status', 'pending')
                    ->latest()
                    ->first();

                if ($pp) {
                    $paymentAmount = $pp->amount;
                    $pp->update([
                        'status'      => 'verified',
                        'verified_at' => now(),
                    ]);
                } else {
                    $paymentAmount = (int) floor($locked->exact_rial / 10);
                    \App\Models\PresalePayment::create([
                        'order_id'    => $order->id,
                        'user_id'     => $order->user_id,
                        'amount'      => $paymentAmount,
                        'method'      => 'c2c',
                        'type'        => 'installment',
                        'status'      => 'verified',
                        'verified_at' => now(),
                    ]);
                }

                $order->increment('presale_total_paid', $paymentAmount);

                $totalDue = ($order->presale_final_total ?? 0) + ($order->presale_penalties_total ?? 0);
                if ($totalDue > 0 && $order->presale_total_paid >= $totalDue) {
                    $order->update([
                        'presale_status' => \App\Enums\PresaleStatus::Completed->value,
                        'payment_status' => \App\Enums\PaymentStatus::Paid,
                        'paid_at'        => now(),
                    ]);
                } else {
                    $order->update([
                        'presale_status' => \App\Enums\PresaleStatus::PartiallyPaid->value,
                        'payment_status' => \App\Enums\PaymentStatus::PartiallyPaid,
                    ]);
                }

                return;
            }
            // ─── پایان پیش‌فروش ───

            // سفارش عادی — رفتار قبلی، بدون تغییر
            $order->update([
                'payment_status' => \App\Enums\PaymentStatus::Paid,
                'status'         => \App\Enums\OrderStatus::Paid,
                'paid_at'        => now(),
            ]);
        });
    }
}