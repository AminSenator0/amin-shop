<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\PresaleStatus;
use App\Enums\WalletReferenceType;
use App\Models\Order;
use App\Models\PresalePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PresalePaymentService
{
public function __construct(
    private GatewayManager $gateway,
    private WalletService $wallet,
) {}

    /**
     * درخواست پرداخت بیعانه از طریق زرین‌پال.
     */
    public function requestZarinpalDeposit(Order $order, ?int $amount = null): array
    {
        $amount = $amount ?? $this->getDepositAmount($order);

        return DB::transaction(function () use ($order, $amount) {
            $payment = $this->createPaymentRecord($order, $amount, $this->gateway->active(), 'presale');



          $result = $this->gateway->driver()->requestPayment($order, $amount);


                      $payment->update(['authority' => $result['authority']]);
            return $result;
        });
    }

    /**
     * درخواست پرداخت قسط از طریق زرین‌پال.
     */
    public function requestInstallmentZarinpal(Order $order, int $amount): array
    {
        $this->validateInstallment($order, $amount);

        return DB::transaction(function () use ($order, $amount) {
            $payment = $this->createPaymentRecord($order, $amount, $this->gateway->active(), 'installment');

            $result = $this->gateway->driver()->requestPayment($order, $amount);


            $payment->update(['authority' => $result['authority']]);

            return $result;
        });
    }


    public function payInstallmentWithWallet(Order $order, int $amount): void
    {
        $this->validateInstallment($order, $amount);

        DB::transaction(function () use ($order, $amount) {
            $order->refresh();

            if ($order->presale_status === PresaleStatus::Cancelled->value) {
                throw new \RuntimeException('این سفارش لغو شده است.');
            }

            // اول PresalePayment بسازیم تا ID منحصربفرد داشته باشیم (مرجع idempotency کیف پول)
            $payment = PresalePayment::create([
                'order_id'    => $order->id,
                'user_id'     => $order->user_id,
                'amount'      => $amount,
                'method'      => 'wallet',
                'type'        => 'installment',
                'status'      => 'verified',
                'paid_at'     => now(),
                'verified_at' => now(),
            ]);

            // برداشت امن از کیف پول: قفل ردیف + کنترل موجودی + دفتر کل + AuditLog
            // اگر خطا پرتاب شود، کل تراکنش رول‌بک می‌شود و رکورد پرداخت هم ساخته نمی‌شود
            $wallet = $this->wallet->getOrCreateForUser($order->user);
            $this->wallet->debit(
                $wallet,
                $amount,
                WalletReferenceType::PresalePayment,
                $payment->id,
                "پرداخت قسط پیش‌فروش سفارش {$order->order_number}"
            );

            $order->increment('presale_total_paid', $amount);
            $this->syncOrderPresaleStatus($order);
        });
    }
    /**
     * پرداخت با کیف پول (بیعانه یا قسط).
     */
    /**
     * پرداخت از کیف پول (بیعانه یا قسط)
     */
    /**
     * پرداخت از کیف پول (بیعانه یا قسط)
     */
public function payWithWallet(Order $order, int $amount, string $type = 'installment', bool $enforceMinAmount = true): PresalePayment
{
    // حداقل مبلغ فقط برای پرداخت‌های مستقل معنا دارد؛ سهم ترکیبی از هر مبلغی قابل استفاده است
    if ($enforceMinAmount && $amount < 100000) {
        throw new \RuntimeException('حداقل مبلغ پرداخت ۱۰۰,۰۰۰ تومان است.');
    }

    if ($amount < 1) {
        throw new \RuntimeException('مبلغ پرداخت نامعتبر است.');
    }
   

        return DB::transaction(function () use ($order, $amount, $type) {
            $order->refresh();

            if ($order->presale_status === PresaleStatus::Completed->value) {
                throw new \RuntimeException('این سفارش قبلاً تسویه شده است.');
            }
            if ($order->presale_status === PresaleStatus::Cancelled->value) {
                throw new \RuntimeException('این سفارش لغو شده است.');
            }

            $typeLabel = $type === 'presale' ? 'بیعانه' : 'قسط';

            $payment = PresalePayment::create([
                'order_id'    => $order->id,
                'user_id'     => $order->user_id,
                'amount'      => $amount,
                'method'      => 'wallet',
                'type'        => $type,
                'status'      => 'verified',
                'paid_at'     => now(),
                'verified_at' => now(),
            ]);

            // برداشت امن از کیف پول: قفل ردیف + کنترل موجودی + دفتر کل + AuditLog
            $wallet = $this->wallet->getOrCreateForUser($order->user);
            $this->wallet->debit(
                $wallet,
                $amount,
                WalletReferenceType::PresalePayment,
                $payment->id,
                "پرداخت {$typeLabel} پیش‌فروش سفارش {$order->order_number}"
            );

            $order->increment('presale_total_paid', $amount);
            $this->syncOrderPresaleStatus($order);

            return $payment;
        });
    }
    /**
     * ایجاد پرداخت کارت‌به‌کارت (بیعانه یا قسط).
     */
    public function createC2c(Order $order, string $type = 'presale'): PresalePayment
    {
        $amount = $type === 'presale'
            ? $this->getDepositAmount($order)
            : throw new \RuntimeException('برای پرداخت قسط کارت‌به‌کارت، مبلغ را مشخص کنید.');

        return $this->createPaymentRecord($order, $amount, 'c2c', $type);
    }

    public function createInstallmentC2c(Order $order, int $amount): PresalePayment
    {
        $this->validateInstallment($order, $amount);

        return $this->createPaymentRecord($order, $amount, 'c2c', 'installment');
    }

    /**
     * تایید پرداخت زرین‌پال.
     */
    public function verifyZarinpal(string $authority, int $amountToman): ?PresalePayment
    {
        $payment = PresalePayment::where('authority', $authority)->lockForUpdate()->first();

        if (! $payment) {
            return null;
        }

        if ($payment->isVerified()) {
            return $payment;
        }

        $result = $this->gateway->driverFor($payment->method)
    ->verifyPayment($authority, $amountToman);

        $this->verifyPayment($payment, $amountToman, $result['ref_id'] ?? null);

        return $payment;
    }

    /**
     * تایید پرداخت کارت‌به‌کارت توسط ادمین.
     */
    public function verifyC2c(PresalePayment $payment): void
    {
        if ($payment->isVerified()) {
            return;
        }

        $this->verifyPayment($payment, $payment->amount);
    }

    /**
     * آپلود رسید کارت‌به‌کارت.
     */
    public function uploadReceipt(PresalePayment $payment, $file): void
    {
        $path = $file->store('presale-receipts', 'public');

        $payment->update([
            'screenshot_path' => $path,
            'status'          => 'pending_review',
        ]);
    }

    /**
     * بازگردانی تمام پرداخت‌های تاییدشده به کیف پول (هنگام لغو سفارش).
     */
    public function refundToWallet(Order $order): void
    {
        if ($order->presale_refunded_at) {
            return; // idempotent
        }

        $totalPaid = (int) $order->presale_total_paid;

        if ($totalPaid <= 0) {
            $order->update(['presale_refunded_at' => now()]);
            return;
        }

        $wallet = $this->wallet->getOrCreateForUser($order->user);

        DB::transaction(function () use ($order, $totalPaid, $wallet) {
            $this->wallet->credit(
                $wallet,
                $totalPaid,
                WalletReferenceType::PresaleRefund,
                $order->id,
                "استرداد سفارش لغوشده {$order->order_number}"
            );

            $order->update([
                'presale_refunded_at' => now(),
                'presale_total_paid'  => 0,
            ]);
        });
    }

    // ─────────────────────────────────────────────
    //  خصوصی
    // ─────────────────────────────────────────────

    private function createPaymentRecord(Order $order, int $amount, string $method, string $type): PresalePayment
    {
        return PresalePayment::create([
            'order_id'    => $order->id,
            'user_id'     => $order->user_id,
            'amount'      => $amount,
            'method'      => $method,
            'type'        => $type,
            'status'      => 'pending',
            'authority'   => null,
            'exact_rial'  => $method === 'c2c' ? $this->exactRialAmount($amount) : null,
        ]);
    }

    private function verifyPayment(PresalePayment $payment, int $amountToman, ?string $refId = null): void
    {
        DB::transaction(function () use ($payment, $amountToman, $refId) {
            $payment->update([
                'status'    => 'verified',
                'paid_at'   => now(),
                'ref_id'    => $refId,
                'verified_at' => now(),
            ]);

            $order = Order::lockForUpdate()->findOrFail($payment->order_id);

            // idempotent: فقط یک بار جمع بزن
            if (! $order->presalePayments()->where('id', $payment->id)->where('status', 'verified')->exists()) {
                return;
            }

            $newTotal = (int) $order->presale_total_paid + $amountToman;
            $order->update([
                'presale_total_paid' => $newTotal,
                'paid'               => $newTotal,
            ]);

            // sync status
            $this->syncOrderPresaleStatus($order);

            // اگر بیعانه اولیه بود و هنوز قیمت نهایی نداریم
            if ($payment->type === 'presale' && ! $order->presale_final_total) {
                $order->update([
                    'presale_status' => PresaleStatus::AwaitingFinalPrice->value,
                    'payment_status' => PaymentStatus::PartiallyPaid,
                ]);
            }
        });
    }

    /**
     * همگام‌سازی وضعیت سفارش بر اساس پرداخت‌ها
     */
    public function syncOrderPresaleStatus(Order $order): void
    {
        $order->refresh();

        if ($order->presale_status === PresaleStatus::Cancelled->value) {
            return;
        }

               $totalDue = $order->presaleTotalDue();
        $paid = $order->presaleGoodsPaid();
        if ($totalDue > 0 && $paid >= $totalDue) {
            $order->update([
                'presale_status'    => PresaleStatus::Completed->value,
                'presale_completed_at'=> now(),
                'status'            => \App\Enums\OrderStatus::Paid,
                'payment_status'    => \App\Enums\PaymentStatus::Paid,
                'paid_at'           => now(),
            ]);
        } elseif ($paid > 0) {
            $order->update([
                'presale_status' => PresaleStatus::PartiallyPaid->value,
                'payment_status' => \App\Enums\PaymentStatus::PartiallyPaid,
            ]);
        }
    }

    private function getDepositAmount(Order $order): int
    {
        return (int) $order->payable;
    }

    private function amountDue(Order $order): int
    {
        $final = (int) ($order->presale_final_total ?? 0);

        if ($final === 0) {
            return (int) $order->payable;
        }

        // مانده = قیمت نهایی کالا + جریمه − مبلغ پرداخت‌شده‌ی بابت کالا (پول پست کنار گذاشته می‌شود)
        return $order->presaleRemaining();
    }

    private function validateInstallment(Order $order, int $amount): void
    {
        if ($order->presale_status === PresaleStatus::Cancelled->value || $order->status === \App\Enums\OrderStatus::Cancelled) {
            throw new \RuntimeException('این سفارش لغو شده است.');
        }
        if (! $order->presale_final_total) {
            throw new \RuntimeException('قیمت نهایی هنوز تعیین نشده است.');
        }

        $remaining = $this->amountDue($order);

        if ($amount < 100000 && $remaining > 100000) {
            throw new \RuntimeException('حداقل مبلغ قسط ۱۰۰٬۰۰۰ تومان است.');
        }

        if ($amount > $remaining) {
            throw new \RuntimeException('مبلغ قسط از مانده بیشتر است.');
        }
    }

    private function exactRialAmount(int $amountToman): int
    {
        return ($amountToman * 10) + random_int(100, 999);
    }
}