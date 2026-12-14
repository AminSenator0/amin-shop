<?php

namespace App\Http\Controllers\Shop;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PresaleStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PresalePayment;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\PresalePaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\GatewayManager;
use App\Services\ZibalService;
use App\Services\JibitService;
class PaymentController extends Controller
{
public function __construct(
   
    private GatewayManager $gateway,
    private OrderService $orders,
    private CartService $cart,
) {}

    /**
     * مدیریت Callback زرین‌پال (هم عادی و هم پیش‌فروش).
     */
    public function callback(Request $request)
    {
// تشخیص درگاه از روی پارامترهای برگشتی (نه تنظیمات) — اگر کاربر با زرین‌پال
// رفته باشه و ادمین وسط کار درگاه را عوض کرده باشه، برگشت باید با همان درگاه وریفای شود.
$driver = $this->gateway->detectFromCallback($request);

if ($driver instanceof JibitService) {
    // مارکر gateway=jibit در آدرس کال‌بک، تشخیص درگاه را قطعی می‌کند.
    // جیبیت شناسه خرید را به کال‌بک برمی‌گرداند (purchaseId/orderId)؛
    // نام پارامتر در مستندات صریح نیست، پس هر دو حالت رایج پوشش داده شده.
    // فقط وضعیت‌های قطعی شکست (FAILED/EXPIRED) ناموفق ثبت می‌شوند؛
    // تشخیص نهایی موفقیت به verify خود درگاه سپرده می‌شود.
$authority = trim((string) $request->input('purchaseId', $request->input('orderId', $request->input('authority', ''))));
$jibitStatus = strtoupper(trim((string) $request->input('status', '')));
    $success = $authority !== '' && ! in_array($jibitStatus, ['FAILED', 'EXPIRED'], true);
} elseif ($driver instanceof \App\Services\ZibalService) {
    // مستندات زیبال: success=1 موفق، trackId شناسه پیگیری
    $authority = trim((string) $request->query('trackId', ''));
    $success = (string) $request->query('success', '') === '1';
} else {
    $authority = trim((string) $request->query('Authority', ''));
    $success = (string) $request->query('Status', '') === 'OK';
}

if ($authority === '' || ! $success) {
            if ($authority !== '') {
                $this->handleUnsuccessfulPayment($authority, 'پرداخت لغو شد یا ناموفق بود.');
            }

            return $this->paymentErrorRedirect('پرداخت لغو شد یا ناموفق بود.');
        }

 if (! $driver->isConfigured()) {
    return redirect()->route('home')->with('error', 'درگاه پرداخت پیکربندی نشده است.');
}

        // تشخیص مسیر پیش‌فروش (بدون قفل — قفل واقعی داخل handlePresaleCallback انجام می‌شود)
        $presalePayment = PresalePayment::where('authority', $authority)->first();
        if ($presalePayment) {
            return $this->handlePresaleCallback($presalePayment);
        }
        // ─── پایان بررسی پیش‌فروش ─────────────────────────────
                // ─── بررسی پست اضافی پیش‌فروش ─────────────────────────
        $extraShipping = \App\Models\PresaleExtraShipping::where('authority', $authority)->first();

        if ($extraShipping) {
            return $this->handleExtraShippingCallback($extraShipping);
        }
        // ─── پایان بررسی پست اضافی ────────────────────────────

        // ─── خرید عادی (کد فعلی بدون تغییر) ───────────────────
        $alreadyPaid = false;

        try {
            $order = DB::transaction(function () use ($authority, $driver, &$alreadyPaid) {

                $order = Order::query()
                    ->where('payment_authority', $authority)
                    ->lockForUpdate()
                    ->first();

                if (! $order) {
                    return null;
                }

                if ($order->payment_status === PaymentStatus::Paid) {
                    $alreadyPaid = true;

                    return $order;
                }

                if ($order->status === OrderStatus::Cancelled) {
                    throw new \RuntimeException('این سفارش لغو شده و قابل تایید پرداخت نیست.');
                }

                if (! $order->canBePaidOnline()) {
                    throw new \RuntimeException('وضعیت این سفارش برای تایید پرداخت معتبر نیست.');
                }

              $verifyResult = $driver->verifyPayment($order->payment_authority, (int) $order->gatewayPayable());

                $order->update([
                    'payment_status' => PaymentStatus::Paid,
                    'payment_ref' => $verifyResult['ref_id'],
                    'paid_at' => now(),
                    'status' => OrderStatus::Paid,
                ]);

                //$this->orders->completeOrderAfterPayment($order);

                return $order;
            });
        } catch (\RuntimeException $e) {
            return $this->paymentErrorRedirect($e->getMessage());
        }

        if ($order === null) {
            return $this->paymentErrorRedirect('سفارش مربوط به این پرداخت یافت نشد.');
        }

        if ($alreadyPaid) {
            return redirect()
                ->route('user.orders.show', $order)
                ->with('info', 'این پرداخت قبلاً تایید شده است.');
        }

        return redirect()
            ->route('user.orders.show', $order)
            ->with('success', 'پرداخت با موفقیت انجام شد. از خرید شما سپاسگزاریم.');
    }

    /**
     * مدیریت Callback پیش‌فروش (پرداخت بیعانه/قسط).
     */
    /**
     * مدیریت Callback پیش‌فروش (پرداخت بیعانه/قسط).
     */
    private function handlePresaleCallback(PresalePayment $presalePayment)
    {
        $order = \App\Models\Order::find($presalePayment->order_id);

        if (! $order) {
            return redirect()->route('home')->with('error', 'سفارش یافت نشد.');
        }

        $alreadyVerified = false;

        try {
            DB::transaction(function () use ($presalePayment, &$alreadyVerified) {
                // ۱) قفل رکورد پرداخت — فقط یک callback هم‌زمان می‌تواند رد شود
                $locked = PresalePayment::lockForUpdate()->find($presalePayment->id);

                if (! $locked) {
                    throw new \RuntimeException('رکورد پرداخت پیش‌فروش یافت نشد.');
                }

                if ($locked->status === 'verified') {
                    $alreadyVerified = true;

                    return;
                }

                // ۲) قفل سفارش هم در همین تراکنش — برای اقساط هم‌زمان یک سفارش:
                //    محاسبه تکمیل/اقساط روی مدل قفل‌شده و مقدار تازه انجام می‌شود
                $lockedOrder = \App\Models\Order::lockForUpdate()->find($locked->order_id);

                if (! $lockedOrder) {
                    throw new \RuntimeException('سفارش یافت نشد.');
                }

                // وریفای با authority خودِ PresalePayment، نه payment_authority سفارش
                $verifyResult = $this->gateway->driverFor($locked->method)
                    ->verifyPayment($locked->authority, $locked->amount);

                $locked->update([
                    'status' => 'verified',
                    'ref_id' => $verifyResult['ref_id'],
                    'paid_at' => now(),
                    'verified_at' => now(),
                ]);

                $lockedOrder->increment('presale_total_paid', $locked->amount);
                $lockedOrder->refresh();

                $totalDue = $lockedOrder->presaleTotalDue();
                $paid = $lockedOrder->presaleGoodsPaid();
                if ($totalDue > 0 && $paid >= $totalDue) {
                    $lockedOrder->update([
                        'presale_status' => PresaleStatus::Completed->value,
                        'presale_completed_at' => now(),
                        'status' => OrderStatus::Paid,
                        'payment_status' => PaymentStatus::Paid,
                        'paid_at' => now(),
                    ]);
                } elseif ($paid > 0) {
                    $lockedOrder->update([
                        'presale_status' => PresaleStatus::PartiallyPaid->value,
                        'payment_status' => PaymentStatus::PartiallyPaid,
                    ]);
                }
            });
        } catch (\RuntimeException $e) {
            return $this->paymentErrorRedirect($e->getMessage());
        }

        // از catch به بعد (if ($alreadyVerified) ...) بدون هیچ تغییری بماند


        if ($alreadyVerified) {
            return redirect()
                ->route('user.orders.show', $order)
                ->with('info', 'این پرداخت قبلاً تایید شده است.');
        }

        $message = $presalePayment->type === 'presale'
            ? 'پرداخت بیعانه با موفقیت انجام شد.'
            : 'پرداخت قسط با موفقیت انجام شد.';

        return redirect()
            ->route('user.orders.show', $order)
            ->with('success', $message);
    }
        /**
     * مدیریت Callback پست اضافی پیش‌فروش (idempotent).
     */
    private function handleExtraShippingCallback(\App\Models\PresaleExtraShipping $extraShipping)
    {
        $service = app(\App\Services\PresaleExtraShippingService::class);

        try {
            $justPaid = $service->markPaidFromZarinpal($extraShipping);
        } catch (\RuntimeException $e) {
            return $this->paymentErrorRedirect($e->getMessage());
        }

        if (! $justPaid) {
            return redirect()
                ->route('user.presale-orders.show', $extraShipping->order_id)
                ->with('info', 'این پرداخت قبلاً تایید شده است.');
        }

        return redirect()
            ->route('user.presale-orders.show', $extraShipping->order_id)
            ->with('success', 'پست اضافی با موفقیت پرداخت شد و در صف ارسال قرار گرفت.');
    }

    /**
     * پرداخت ناموفق یا لغو شده را ثبت می‌کند.
     */
    private function handleUnsuccessfulPayment(string $authority, string $reason): void
    {
        $order = Order::where('payment_authority', $authority)->first();

        if ($order && $order->payment_status !== PaymentStatus::Paid) {
            $this->orders->markPaymentFailed($order, $reason);
        }

        // پست اضافی پیش‌فروش
        $extraShipping = \App\Models\PresaleExtraShipping::where('authority', $authority)->first();

        if ($extraShipping) {
            app(\App\Services\PresaleExtraShippingService::class)->markFailed($extraShipping, $reason);
        }
    }

    /**
     * ریدایرکت به صفحه خطا با پیام.
     */
    private function paymentErrorRedirect(string $message)
    {
        return redirect()->route('home')->with('error', $message);
    }
}