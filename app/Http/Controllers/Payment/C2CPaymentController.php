<?php
// app/Http/Controllers/Payment/C2CPaymentController.php
namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\C2CPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class C2CPaymentController extends Controller
{
    public function __construct(
        private C2CPaymentService $service
    ) {}

    /**
     * نمایش صفحهٔ پرداخت کارت به کارت
     */
    public function show(Order $order)
    {
        // اطمینان از اینکه سفارش متعلق به کاربر جاری است
         if ((int) $order->user_id !== (int) auth()->id()) { abort(403); }

        $installmentAmount = session('presale_installment_amount');
        session()->forget('presale_installment_amount');
        if ($installmentAmount && $order->order_type === 'presale' && $order->presale_status !== 'awaiting_final_price') {
            $c2c = $this->service->createForInstallment($order, (int) $installmentAmount);
        } else {
            $c2c = $this->service->create($order);
        }

        // اگر منقضی شده باشد
        if ($c2c->isExpired() && $c2c->status === 'pending') {
            $c2c->update(['status' => 'expired']);
        }

        $latestCheck = $c2c->checks()->latest()->first();
        $hasActiveCheck = $latestCheck && in_array($latestCheck->status, ['pending', 'checking']);

        return view('payments.c2c', compact('order', 'c2c', 'latestCheck', 'hasActiveCheck'));    }

    /**
     * بررسی وضعیت پرداخت (برای AJAX هر ۵ ثانیه)
     */
    public function checkStatus(Order $order): JsonResponse
    {
                if ((int) $order->user_id !== (int) auth()->id()) {
            abort(403);
        }

        $c2c = $order->c2cPayment;

        if (!$c2c) {
            return response()->json(['verified' => false]);
        }

        if ($c2c->status === 'verified') {
            return response()->json([
                'verified'     => true,
                'redirect_url' => route('user.orders.show', $order)
            ]);
        }

        if ($c2c->isExpired() && $c2c->status === 'pending') {
            $c2c->update(['status' => 'expired']);
            return response()->json(['verified' => false, 'expired' => true]);
        }

        return response()->json([
            'verified' => false,
            'expired'  => false,
            'remaining_seconds' => now()->diffInSeconds($c2c->expires_at, false)
        ]);
    }

    /**
     * آپلود رسید دستی توسط کاربر
     */
/**
 * آپلود رسید دستی توسط کاربر
 */
public function uploadReceipt(Request $request, Order $order): JsonResponse
{
    // ۱. بررسی مالکیت سفارش
    if ($order->user_id !== $request->user()->id) {
        abort(403, 'شما دسترسی به این سفارش ندارید.');
    }

    // ۲. اعتبارسنجی فایل
    $request->validate([
        'receipt' => 'required|image|mimes:jpeg,png,jpg|max:5120' // حداکثر ۵ مگابایت
    ]);

    // ۳. پیدا کردن پرداخت کارت به کارت
    $c2c = $order->c2cPayment;
    if (! $c2c) {
        return response()->json([
            'success' => false,
            'message' => 'پرداخت کارت به کارت برای این سفارش یافت نشد.'
        ], 404);
    }

    // ۴. بررسی وضعیت مجاز برای آپلود رسید
    if (! in_array($c2c->status, ['pending', 'expired'])) {
        return response()->json([
            'success' => false,
            'message' => 'وضعیت پرداخت اجازه آپلود رسید را نمی‌دهد.'
        ], 400);
    }

    // ۵. ذخیره فایل
    $path = $request->file('receipt')->store('c2c-receipts', 'public');

            // حذف فایل رسید قبلی تا استوریège پر نشود
        if (! empty($c2c->receipt_image) && \Storage::disk('public')->exists($c2c->receipt_image)) {
            \Storage::disk('public')->delete($c2c->receipt_image);
        }
    // ۶. به‌روزرسانی رکورد پرداخت
    $c2c->update([
        'receipt_path' => $path,
        'status'       => 'receipt_uploaded'
    ]);

    return response()->json([
        'success' => true,
        'message' => 'رسید با موفقیت آپلود شد.'
    ]);
}
}