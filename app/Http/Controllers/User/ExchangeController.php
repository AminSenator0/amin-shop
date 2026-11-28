<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\AnswerExchangeQuestionRequest;
use App\Http\Requests\User\StoreExchangeMessageRequest;
use App\Http\Requests\User\StoreExchangeRequest;
use App\Http\Requests\User\SubmitExchangeTrackingRequest;
use App\Models\ExchangeRequest;
use App\Models\Order;
use App\Services\ExchangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExchangeController extends Controller
{
    public function __construct(private ExchangeService $exchanges) {}

    /**
     * لیست درخواست‌های تعویض کاربر.
     */
    public function index(): View
    {
        $exchanges = auth()->user()
            ->exchangeRequests()
            ->with('order')
            ->latest()
            ->paginate(10);

        return view('user.exchanges.index', compact('exchanges'));
    }

    /**
     * ثبت درخواست تعویض جدید برای یک سفارش (با اقلام انتخاب‌شده).
     */
    public function store(StoreExchangeRequest $request, Order $order): RedirectResponse
    {
        try {
            $exchange = $this->exchanges->create(
                $order,
                $request->user(),
                $request->selectedItems()
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('user.exchanges.show', $exchange)
            ->with('success', 'درخواست تعویض ثبت شد. لطفاً قوانین را مطالعه کنید.');
    }

    /**
     * صفحه تیکت تعویض (چت + وضعیت).
     */
    public function show(ExchangeRequest $exchange): View
    {
        $this->authorizeExchange($exchange);

        $exchange->load(['order.items', 'messages', 'user']);

        // پیام‌های بات/ادمین برای کاربر «خوانده‌شده» می‌شود
        $exchange->markReadByUser();

        $currentQuestion = $this->exchanges->currentQuestion($exchange);

        return view('user.exchanges.show', compact('exchange', 'currentQuestion'));
    }

    public function acceptRules(ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange,
            fn () => $this->exchanges->acceptRules($exchange, auth()->user()));
    }

    public function rejectRules(ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange,
            fn () => $this->exchanges->rejectRules($exchange, auth()->user()));
    }

    public function answer(AnswerExchangeQuestionRequest $request, ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange, fn () => $this->exchanges->answerQuestion(
            $exchange,
            $request->user(),
            $request->validated('question_key'),
            $request->validated('value')
        ));
    }

    /**
     * ارسال پیام (توضیح + عکس) در مرحله ثبت جزئیات.
     */
    public function storeMessage(StoreExchangeMessageRequest $request, ExchangeRequest $exchange): RedirectResponse
    {
        $this->authorizeExchange($exchange);

        // قبل از آپلود فایل، وضعیت چت چک می‌شود تا فایل بی‌صاحب روی دیسک نماند
        if (! $exchange->canUserChat()) {
            return back()->with('error', 'در وضعیت فعلی امکان ارسال پیام وجود ندارد.');
        }

        $paths = [];
        foreach ($request->file('photos', []) ?? [] as $photo) {
            $paths[] = $this->storePhoto($photo);
        }

        try {
            $this->exchanges->addUserMessage(
                $exchange,
                $request->user(),
                (string) $request->input('body', ''),
                $paths
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /**
     * ثبت نهایی و ارسال برای بررسی فروشگاه.
     */
    public function submit(ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange,
            fn () => $this->exchanges->submitForReview($exchange, auth()->user()),
            'درخواست شما برای بررسی فروشگاه ارسال شد.');
    }

    /**
     * ثبت کد رهگیری مرسوله برگشتی.
     */
    public function submitTracking(SubmitExchangeTrackingRequest $request, ExchangeRequest $exchange): RedirectResponse
    {
        return $this->run($exchange, fn () => $this->exchanges->submitTracking(
            $exchange,
            $request->user(),
            $request->validated('tracking_code')
        ), 'کد رهگیری ثبت شد.');
    }

    // ─── متدهای کمکی ────────────────────────────

    private function authorizeExchange(ExchangeRequest $exchange): void
    {
        if ((int) $exchange->user_id !== (int) auth()->id()) {
            abort(403);
        }
    }

    /**
     * اجرای یک اکشن روی تیکت با مدیریت یکپارچه خطاها.
     */
    private function run(ExchangeRequest $exchange, callable $action, string $success = 'انجام شد.'): RedirectResponse
    {
        $this->authorizeExchange($exchange);

        try {
            $action();
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }

    private function storePhoto(\Illuminate\Http\UploadedFile $file): string
    {
        $filename = uniqid('exc_').'_'.time().'.'.$file->getClientOriginalExtension();
        $file->storeAs('exchange-attachments', $filename, 'public');

        return 'exchange-attachments/'.$filename;
    }
}