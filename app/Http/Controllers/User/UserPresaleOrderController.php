<?php

namespace App\Http\Controllers\User;

use App\Enums\PresaleStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PresalePaymentService;
use Illuminate\Http\Request;
use App\Models\PresaleExtraShipping;
use App\Services\PresaleExtraShippingService;

class UserPresaleOrderController extends Controller
{
     public function index()
    {
        $orders = Order::where('user_id', auth()->id())
            ->where('order_type', 'presale')
            ->with(['items.product', 'items.presaleProduct', 'presaleCampaign'])
            ->latest()
            ->paginate(10);

        // برای نمایش دکمه «پست اضافی» فقط روی سفارش‌هایی که کتاب آماده دارند
        $extraShippings = app(PresaleExtraShippingService::class);
        $readyMap = $orders->getCollection()
            ->mapWithKeys(fn (Order $o) => [$o->id => $extraShippings->hasReadyItems($o)]);

        return view('user.presale-orders.index', compact('orders', 'readyMap'));
    }

    public function show(Order $order)
    {
        if ($order->user_id !== auth()->id() || $order->order_type !== 'presale') {
            abort(403);
        }

                $order->load(['items.product', 'items.presaleProduct', 'presaleCampaign', 'presalePayments']);

        $totalDue = ($order->presale_final_total ?? 0) + ($order->presale_penalties_total ?? 0);
        $remaining = max(0, $totalDue - (int) ($order->presale_total_paid ?? 0));
        $minInstallment = min(100000, $remaining);
        $deadlinePassed = $order->presale_deadline_at && now()->gt($order->presale_deadline_at);

        return view('user.presale-orders.show', compact('order', 'totalDue', 'remaining', 'minInstallment', 'deadlinePassed'));
    }

    public function pay(Request $request, Order $order)
    {
        if ($order->user_id !== auth()->id() || $order->order_type !== 'presale') {
            abort(403);

        }
        if ($order->presale_status === PresaleStatus::Cancelled->value || $order->status === \App\Enums\OrderStatus::Cancelled) {
            return back()->with('error', 'این سفارش لغو شده است.');
        }

        $totalDue = ($order->presale_final_total ?? 0) + ($order->presale_penalties_total ?? 0);
        $remaining = max(0, $totalDue - (int) ($order->presale_total_paid ?? 0));
        $minInstallment = min(100000, $remaining);
        $deadlinePassed = $order->presale_deadline_at && now()->gt($order->presale_deadline_at);

        if ($remaining <= 0) {
            return back()->with('error', 'هیچ مبلغ باقی‌مانده‌ای برای پرداخت وجود ندارد.');
        }

        $minAmount = min(100000, $remaining);

        $validated = $request->validate([
            'amount'          => ['required', 'integer', 'min:' . $minAmount, 'max:' . $remaining],
            'payment_method'  => ['required', 'in:online,c2c,wallet'],
        ]);

        $service = app(PresalePaymentService::class);

        // کیف پول
        // کیف پول
        if ($validated['payment_method'] === 'wallet') {
            try {
                $service->payInstallmentWithWallet($order, $validated['amount']);
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
            return redirect()->route('user.presale-orders.show', $order)
                ->with('success', 'پرداخت قسط با موفقیت انجام شد.');
        }

        // زرین‌پال
        if ($validated['payment_method'] === 'online') {
            try {
                $result = $service->requestInstallmentZarinpal($order, $validated['amount']);
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
            return redirect()->away($result['redirect_url']);
        }

        // کارت به کارت
        if ($validated['payment_method'] === 'c2c') {
            \App\Models\PresalePayment::create([
                'order_id' => $order->id,
                'user_id'  => $order->user_id,
                'amount'   => $validated['amount'],
                'method'   => 'c2c',
                'type'     => 'installment',
                'status'   => 'pending',
            ]);
                      session()->put('presale_installment_amount', $validated['amount']);
return redirect()->route('c2c.show', $order);
        }

        return back()->with('error', 'روش پرداخت نامعتبر است.');
    }

        public function payDeposit(Order $order)
    {
        if ($order->user_id !== auth()->id() || $order->order_type !== 'presale') {
            abort(403);
        }
        if ($order->presale_status === PresaleStatus::Cancelled->value || $order->status === \App\Enums\OrderStatus::Cancelled) {
            return back()->with('error', 'این سفارش لغو شده است.');
        }
        if ($order->payment_status !== \App\Enums\PaymentStatus::Pending) {
            return back()->with('error', 'این سفارش قبلاً پرداخت شده است.');
        }

        if ($order->presale_payment_deadline_at && now()->gt($order->presale_payment_deadline_at)) {
            return back()->with('error', 'مهلت پرداخت بیعانه به پایان رسیده است.');
        }

        $service = app(PresalePaymentService::class);
        $method = $order->payment_method ?? 'online';

        // کیف پول
        // کیف پول
        if ($method === 'wallet') {
            try {
                $service->payWithWallet($order, $order->payable, 'presale');
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
            return redirect()->route('user.orders.show', $order)
                ->with('success', 'پرداخت بیعانه با موفقیت انجام شد.');
        }

        // زرین‌پال
        if ($method === 'online') {
            try {
                $result = $service->requestZarinpalDeposit($order, $order->payable);
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
            return redirect()->away($result['redirect_url']);
        }
        // کارت به کارت
        if ($method === 'c2c') {
            session()->put('presale_installment_amount', $order->payable);
            return redirect()->route('c2c.show', $order);
        }

        return back()->with('error', 'روش پرداخت نامعتبر است.');
    }
        /**
     * صفحه پست اضافی — انتخاب کتاب‌های آماده عرضه + روش ارسال.
     */
    public function extraShipping(Order $order, PresaleExtraShippingService $extraShippings)
    {
        if ($order->user_id !== auth()->id() || $order->order_type !== 'presale') {
            abort(403);
        }

        $readyItems = $extraShippings->readyItems($order);

        if ($readyItems->isEmpty()) {
            return redirect()->route('user.presale-orders.show', $order)
                ->with('error', 'در حال حاضر کتاب آماده‌ای برای پست اضافی ندارید.');
        }

        $shippingMethods = $extraShippings->activeShippingMethods();
        $wallet = \App\Models\Wallet::where('user_id', auth()->id())->first();

        $previousShippings = PresaleExtraShipping::where('order_id', $order->id)
            ->whereIn('status', [PresaleExtraShipping::STATUS_PAID, PresaleExtraShipping::STATUS_SHIPPED])
            ->latest()
            ->get();

        return view('user.presale-orders.extra-shipping', compact(
            'order',
            'readyItems',
            'shippingMethods',
            'wallet',
            'previousShippings',
        ));
    }

    /**
     * ثبت پست اضافی — هزینه سمت سرور و از روی انتخاب واقعی محاسبه می‌شود.
     */
    public function storeExtraShipping(Request $request, Order $order, PresaleExtraShippingService $extraShippings)
    {
        if ($order->user_id !== auth()->id() || $order->order_type !== 'presale') {
            abort(403);
        }

        $validated = $request->validate([
            'order_item_ids' => ['required', 'array', 'min:1'],
            'order_item_ids.*' => ['integer', 'distinct'],
            'shipping_method_id' => ['required', 'integer', 'exists:shipping_methods,id'],
            'payment_method' => ['required', 'in:online,wallet'],
        ], [], [
            'order_item_ids' => 'کتاب‌های انتخابی',
            'shipping_method_id' => 'روش ارسال',
            'payment_method' => 'روش پرداخت',
        ]);

        try {
            if ($validated['payment_method'] === 'wallet') {
                $extraShippings->payWithWallet(
                    $order,
                    $validated['order_item_ids'],
                    (int) $validated['shipping_method_id'],
                );

                return redirect()->route('user.presale-orders.show', $order)
                    ->with('success', 'پست اضافی با موفقیت از کیف پول پرداخت شد و در صف ارسال قرار گرفت.');
            }

            $result = $extraShippings->requestZarinpal(
                $order,
                $validated['order_item_ids'],
                (int) $validated['shipping_method_id'],
            );

            return redirect()->away($result['redirect_url']);
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}