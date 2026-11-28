<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExchangeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectExchangeRequest;
use App\Models\ExchangeRequest;
use App\Services\ExchangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExchangeController extends Controller
{
    public function __construct(private ExchangeService $exchanges) {}

    /**
     * لیست درخواست‌های تعویض + فیلتر وضعیت و جستجو.
     */
    public function index(Request $request): View
    {
        $query = ExchangeRequest::with(['order', 'user']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->boolean('needs_action')) {
            $query->needsAdminAction();
        }

        if ($request->boolean('unread')) {
            $query->unreadForAdmin();
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('id', $search)
                    ->orWhere('return_tracking_code', 'like', '%'.$search.'%')
                    ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', '%'.$search.'%'))
                    ->orWhereHas('user', fn ($uq) => $uq
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%'));
            });
        }

        $exchanges = $query->latest()->paginate(15)->withQueryString();

        $stats = [
            'total' => ExchangeRequest::count(),
            'review' => ExchangeRequest::where('status', ExchangeStatus::Review)->count(),
            'shipped_back' => ExchangeRequest::where('status', ExchangeStatus::ShippedBack)->count(),
            'exchanging' => ExchangeRequest::where('status', ExchangeStatus::Exchanging)->count(),
        ];

        $statuses = ExchangeStatus::cases();

        return view('admin.exchanges.index', compact('exchanges', 'stats', 'statuses'));
    }

    /**
     * صفحه تیکت تعویض (چت + خلاصه سوالات + اکشن‌های ادمین).
     */
    public function show(ExchangeRequest $exchange): View
    {
        $exchange->load(['order.items', 'user', 'messages.user']);

        // پیام‌های کاربر برای ادمین «خوانده‌شده» می‌شود
        $exchange->markReadByAdmin();

        return view('admin.exchanges.show', compact('exchange'));
    }

    /**
     * ارسال پیام آزاد توسط ادمین.
     */
    public function storeMessage(Request $request, ExchangeRequest $exchange): RedirectResponse
    {
        $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ], [
            'body.required' => 'متن پیام را وارد کنید.',
            'body.max' => 'متن پیام نباید بیش از ۲۰۰۰ کاراکتر باشد.',
        ]);

        try {
            $this->exchanges->addAdminMessage($exchange, $request->user(), $request->input('body'));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /**
     * تایید درخواست (مرحله بررسی اولیه) → ارسال آدرس فروشگاه برای کاربر.
     */
    public function approve(ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange,
            fn () => $this->exchanges->approve($exchange, auth()->user()),
            'درخواست تایید شد و آدرس فروشگاه برای کاربر ارسال گردید.');
    }

    /**
     * رد درخواست با دلیل (در هر دو مرحله بررسی اولیه و پس از دریافت کالا).
     */
    public function reject(RejectExchangeRequest $request, ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange, fn () => $this->exchanges->reject(
            $exchange,
            $request->user(),
            $request->validated('reason')
        ), 'درخواست رد شد.');
    }

    /**
     * تایید نهایی پس از دریافت کالا → سفارش به «در حال آماده‌سازی» برمی‌گردد.
     */
    public function finalApprove(ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange,
            fn () => $this->exchanges->finalApprove($exchange, auth()->user()),
            'تعویض تایید نهایی شد؛ سفارش به «در حال آماده‌سازی» برگشت.');
    }

    /**
     * بستن دستی تیکت توسط ادمین (در هر وضعیتی).
     */
    public function close(ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange,
            fn () => $this->exchanges->closeByAdmin($exchange, auth()->user()),
            'تیکت بسته شد.');
    }

    // ─── متد کمکی ───────────────────────────────

    private function run(ExchangeRequest $exchange, callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }
}