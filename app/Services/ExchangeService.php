<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\OrderStatus;
use App\Models\ExchangeMessage;
use App\Models\ExchangeRequest;
use App\Models\Order;
use App\Models\User;
use App\Support\StoreSettings;
use Illuminate\Support\Facades\DB;

class ExchangeService
{
    public function __construct(
        private OrderService $orders,
        private SmsService $sms,
    ) {}

    // ─────────────────────────────────────────────
    // سوالات ربات (خوانده‌شده از config/exchange.php)
    // ─────────────────────────────────────────────

    /**
     * @return array<int, array{key: string, text: string, options: array}>
     */
    public function questions(): array
    {
        return collect(config('exchange.questions', []))
            ->filter(fn ($q) => is_array($q)
                && ! empty($q['key'])
                && ! empty($q['text'])
                && ! empty($q['options'])
                && is_array($q['options']))
            ->values()
            ->all();
    }

    /**
     * اولین سوالی که هنوز پاسخ داده نشده.
     */
    public function currentQuestion(ExchangeRequest $exchange): ?array
    {
        $answeredKeys = array_keys($exchange->answers ?? []);

        foreach ($this->questions() as $question) {
            if (! in_array($question['key'], $answeredKeys, true)) {
                return $question;
            }
        }

        return null;
    }

    // ─────────────────────────────────────────────
    // ثبت درخواست تعویض
    // ─────────────────────────────────────────────

    /**
     * @param  array<int, array{order_item_id: int, quantity: int}>  $items
     */
    public function create(Order $order, User $user, array $items): ExchangeRequest
    {
        if ((int) $order->user_id !== (int) $user->id) {
            throw new \RuntimeException('این سفارش متعلق به شما نیست.');
        }

        if (! $order->canBeExchangedByUser()) {
            throw new \RuntimeException('امکان ثبت درخواست تعویض برای این سفارش وجود ندارد.');
        }

        $normalizedItems = $this->normalizeItems($order, $items);

        return DB::transaction(function () use ($order, $user, $normalizedItems) {
            $exchange = ExchangeRequest::create([
                'order_id' => $order->id,
                'user_id' => $user->id,
                'status' => ExchangeStatus::RulesPending,
                'items' => $normalizedItems,
            ]);

            $this->botMessage($exchange, $this->rulesMessage($order));

            $this->orders->logActivity(
                $order,
                'exchange_requested',
                'درخواست تعویض برای '.count($normalizedItems).' قلم از سفارش ثبت شد.',
                actor: $user
            );

            return $exchange;
        });
    }

    // ─────────────────────────────────────────────
    // مرحله ۱: تایید / رد قوانین توسط کاربر
    // ─────────────────────────────────────────────

    public function acceptRules(ExchangeRequest $exchange, User $user): void
    {
        $this->assertOwner($exchange, $user);

        DB::transaction(function () use ($exchange) {
            $locked = $this->locked($exchange->id);

            // idempotent — دابل‌کلیک اثر ندارد
            if ($locked->status !== ExchangeStatus::RulesPending) {
                return;
            }

            $locked->update([
                'status' => ExchangeStatus::Questions,
                'rules_accepted_at' => now(),
            ]);

            $question = $this->currentQuestion($locked->fresh());

            if ($question) {
                $this->botMessage($locked, "ممنون از همراهی شما 🌱\nلطفاً به چند سوال کوتاه پاسخ دهید.\n\nسوال: {$question['text']}");
            } else {
                // اگر سوالی در کانفیگ تعریف نشده باشد، مستقیم به مرحله توضیحات می‌رویم
                $locked->update(['status' => ExchangeStatus::Details]);
                $this->botMessage($locked, $this->detailsPrompt());
            }
        });
    }

    public function rejectRules(ExchangeRequest $exchange, User $user): void
    {
        $this->assertOwner($exchange, $user);

        DB::transaction(function () use ($exchange) {
            $locked = $this->locked($exchange->id);

            if ($locked->status !== ExchangeStatus::RulesPending) {
                return;
            }

            $locked->update([
                'status' => ExchangeStatus::ClosedRejected,
                'admin_note' => 'کاربر قوانین تعویض را نپذیرفت.',
                'closed_at' => now(),
            ]);

            $this->botMessage($locked, 'قوانین تعویض را نپذیرفتید؛ بنابراین این درخواست بسته شد. در صورت نیاز می‌توانید با پشتیبانی در تماس باشید.');
        });
    }

    // ─────────────────────────────────────────────
    // مرحله ۲: پاسخ به سوالات دکمه‌ای
    // ─────────────────────────────────────────────

    public function answerQuestion(ExchangeRequest $exchange, User $user, string $questionKey, string $value): void
    {
        $this->assertOwner($exchange, $user);

        DB::transaction(function () use ($exchange, $questionKey, $value) {
            $locked = $this->locked($exchange->id);

            if ($locked->status !== ExchangeStatus::Questions) {
                throw new \RuntimeException('در حال حاضر سوالی در انتظار پاسخ نیست.');
            }

            $question = $this->currentQuestion($locked);

            if (! $question || $question['key'] !== $questionKey) {
                throw new \RuntimeException('این سوال در انتظار پاسخ نیست.');
            }

            $option = collect($question['options'])->firstWhere('value', $value);

            if (! $option) {
                throw new \RuntimeException('گزینه انتخاب‌شده معتبر نیست.');
            }

            $answers = $locked->answers ?? [];
            $answers[$question['key']] = [
                'question' => $question['text'],
                'value' => $option['value'],
                'label' => $option['label'],
            ];
            $locked->update(['answers' => $answers]);

            $next = $this->currentQuestion($locked->fresh());

            if ($next) {
                $this->botMessage($locked, "سوال: {$next['text']}");
            } else {
                $locked->update(['status' => ExchangeStatus::Details]);
                $this->botMessage($locked, $this->detailsPrompt());
            }
        });
    }

    // ─────────────────────────────────────────────
    // مرحله ۳: چت آزاد کاربر (توضیح + عکس)
    // ─────────────────────────────────────────────

    /**
     * @param  array<int, string>  $attachmentPaths  مسیرهای ذخیره‌شده در دیسک public
     */
    public function addUserMessage(ExchangeRequest $exchange, User $user, string $body, array $attachmentPaths = []): ExchangeMessage
    {
        $this->assertOwner($exchange, $user);

        if (! $exchange->canUserChat()) {
            throw new \RuntimeException('در وضعیت فعلی امکان ارسال پیام وجود ندارد.');
        }

        $body = trim($body);

        if ($body === '' && $attachmentPaths === []) {
            throw new \RuntimeException('متن پیام یا حداقل یک عکس الزامی است.');
        }

        return DB::transaction(fn () => $this->userMessage($exchange, $user, $body, $attachmentPaths));
    }

    /**
     * ثبت نهایی و ارسال برای بررسی فروشگاه.
     */
    public function submitForReview(ExchangeRequest $exchange, User $user): void
    {
        $this->assertOwner($exchange, $user);

        DB::transaction(function () use ($exchange) {
            $locked = $this->locked($exchange->id);

            if ($locked->status !== ExchangeStatus::Details) {
                return;
            }

            $hasContent = $locked->messages()
                ->where('sender_type', ExchangeMessage::SENDER_USER)
                ->where(function ($q) {
                    $q->where(function ($qq) {
                        $qq->whereNotNull('body')->where('body', '!=', '');
                    })->orWhereNotNull('attachments');
                })
                ->exists();

            if (! $hasContent) {
                throw new \RuntimeException('قبل از ثبت نهایی، توضیح یا حداقل یک عکس ارسال کنید.');
            }

            $locked->update([
                'status' => ExchangeStatus::Review,
                'submitted_for_review_at' => now(),
            ]);

            $this->botMessage($locked, 'درخواست شما با موفقیت برای فروشگاه ارسال شد ✅ نتیجه بررسی از همین‌جا و از طریق پیامک اطلاع‌رسانی می‌شود.');
        });
    }

    // ─────────────────────────────────────────────
    // مرحله ۴: بررسی ادمین (تایید / رد با دلیل)
    // ─────────────────────────────────────────────

    public function approve(ExchangeRequest $exchange, User $admin): void
    {
        $order = null;

        DB::transaction(function () use ($exchange, &$order) {
            $locked = $this->locked($exchange->id);

            if ($locked->status !== ExchangeStatus::Review) {
                throw new \RuntimeException('این درخواست در وضعیت «در انتظار بررسی» نیست.');
            }

            $locked->update(['status' => ExchangeStatus::ApprovedSend]);

            $address = (string) config('exchange.return_address');

            $this->botMessage($locked, "درخواست تعویض شما تایید شد ✅\n\nلطفاً کالا را به آدرس زیر ارسال کنید:\n{$address}\n\nپس از ارسال، کد رهگیری پستی را در همین تیکت وارد کنید.");

            $order = $locked->order;
        });

        $this->notifyUser($order, "درخواست تعویض سفارش {$order->order_number} تایید شد. لطفاً کالا را ارسال و کد رهگیری را در تیکت ثبت کنید.");
    }

    public function reject(ExchangeRequest $exchange, User $admin, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new \RuntimeException('ذکر دلیل رد درخواست الزامی است.');
        }

        $order = null;

        DB::transaction(function () use ($exchange, $reason, &$order) {
            $locked = $this->locked($exchange->id);

            // هم در بررسی اولیه و هم پس از دریافت کالا قابل رد است
            if (! in_array($locked->status, [ExchangeStatus::Review, ExchangeStatus::ShippedBack], true)) {
                throw new \RuntimeException('این درخواست در وضعیت فعلی قابل رد کردن نیست.');
            }

            $locked->update([
                'status' => ExchangeStatus::ClosedRejected,
                'admin_note' => $reason,
                'closed_at' => now(),
            ]);

            $this->botMessage($locked, "متاسفانه درخواست تعویض شما رد شد.\nدلیل: {$reason}");

            $order = $locked->order;
        });

        $this->notifyUser($order, "درخواست تعویض سفارش {$order->order_number} رد شد. جزئیات را در تیکت خود ببینید.");
    }

    // ─────────────────────────────────────────────
    // مرحله ۵: ثبت کد رهگیری توسط کاربر
    // ─────────────────────────────────────────────

    public function submitTracking(ExchangeRequest $exchange, User $user, string $code): void
    {
        $this->assertOwner($exchange, $user);

        $code = trim($code);

        if (mb_strlen($code) < 5 || mb_strlen($code) > 50) {
            throw new \RuntimeException('کد رهگیری واردشده معتبر نیست.');
        }

        DB::transaction(function () use ($exchange, $code) {
            $locked = $this->locked($exchange->id);

            if ($locked->status !== ExchangeStatus::ApprovedSend) {
                throw new \RuntimeException('در وضعیت فعلی امکان ثبت کد رهگیری وجود ندارد.');
            }

            $locked->update([
                'return_tracking_code' => $code,
                'tracking_submitted_at' => now(),
                'status' => ExchangeStatus::ShippedBack,
            ]);

            $this->botMessage($locked, "کد رهگیری «{$code}» ثبت شد ✅ پس از دریافت و بررسی کالا توسط فروشگاه، نتیجه نهایی اعلام می‌شود.");
        });
    }

    // ─────────────────────────────────────────────
    // مرحله ۶: تایید نهایی → برگشت سفارش به آماده‌سازی
    // ─────────────────────────────────────────────

    public function finalApprove(ExchangeRequest $exchange, User $admin): void
    {
        $order = null;

        DB::transaction(function () use ($exchange, $admin, &$order) {
            $locked = $this->locked($exchange->id);

            if ($locked->status !== ExchangeStatus::ShippedBack) {
                throw new \RuntimeException('این درخواست در انتظار تایید نهایی نیست.');
            }

            $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            // برگشت به چرخه آماده‌سازی — اطلاعات ارسال قبلی ریست می‌شود تا مرحله جدید تمیز باشد
            $order->update([
                'status' => OrderStatus::Processing,
                'shipped_at' => null,
                'delivered_at' => null,
                'tracking_code' => null,
            ]);

            $autoCloseDays = (int) config('exchange.auto_close_days', 7);

            $locked->update([
                'status' => ExchangeStatus::Exchanging,
                'exchanging_at' => now(),
                'auto_close_at' => now()->addDays($autoCloseDays),
            ]);

            $this->orders->logActivity(
                $order,
                'exchange_approved',
                'تعویض کالا تایید نهایی شد؛ سفارش برای آماده‌سازی مجدد به «در حال آماده‌سازی» برگشت.',
                ['exchange_id' => $locked->id, 'items' => $locked->items],
                $admin
            );

            $this->botMessage($locked, "کالای شما دریافت و تایید شد ✅\nسفارش {$order->order_number} مجدداً در حال آماده‌سازی است و به‌زودی برایتان ارسال می‌شود.\nاین تیکت {$autoCloseDays} روز دیگر به‌صورت خودکار بسته می‌شود.");
        });

        $this->notifyUser($order, "تعویض کالای سفارش {$order->order_number} تایید نهایی شد؛ سفارش شما در حال آماده‌سازی است.");
    }

    // ─────────────────────────────────────────────
    // چت آزاد ادمین + بستن دستی تیکت
    // ─────────────────────────────────────────────

    public function addAdminMessage(ExchangeRequest $exchange, User $admin, string $body): ExchangeMessage
    {
        if ($exchange->isClosed()) {
            throw new \RuntimeException('این تیکت بسته شده و امکان ارسال پیام ندارد.');
        }

        $body = trim($body);

        if ($body === '') {
            throw new \RuntimeException('متن پیام الزامی است.');
        }

        return DB::transaction(fn () => $exchange->messages()->create([
            'sender_type' => ExchangeMessage::SENDER_ADMIN,
            'user_id' => $admin->id,
            'body' => $body,
        ]));
    }

    public function closeByAdmin(ExchangeRequest $exchange, User $admin): void
    {
        DB::transaction(function () use ($exchange) {
            $locked = $this->locked($exchange->id);

            if ($locked->isClosed()) {
                return;
            }

            $locked->update([
                'status' => ExchangeStatus::ClosedAdmin,
                'closed_at' => now(),
            ]);

            $this->botMessage($locked, 'این تیکت توسط فروشگاه بسته شد.');
        });
    }

    // ─────────────────────────────────────────────
    // بستن خودکار (دستور زمان‌بندی‌شده — فاز ۵)
    // ─────────────────────────────────────────────

    public function autoCloseCompleted(): int
    {
        $count = 0;

        ExchangeRequest::query()
            ->where('status', ExchangeStatus::Exchanging)
            ->whereNotNull('auto_close_at')
            ->where('auto_close_at', '<=', now())
            ->chunkById(50, function ($exchanges) use (&$count) {
                foreach ($exchanges as $exchange) {
                    try {
                        DB::transaction(function () use ($exchange) {
                            $locked = $this->locked($exchange->id);

                            if ($locked->status !== ExchangeStatus::Exchanging
                                || ! $locked->auto_close_at
                                || $locked->auto_close_at->isFuture()) {
                                return;
                            }

                            $locked->update([
                                'status' => ExchangeStatus::Completed,
                                'closed_at' => now(),
                            ]);

                            $this->botMessage($locked, 'فرایند تعویض با موفقیت تکمیل شد و این تیکت به‌صورت خودکار بسته شد. سپاس از همراهی شما 🌱');
                        });

                        $count++;
                    } catch (\Throwable) {
                        // تیکت مشکل‌دار نباید بقیه را متوقف کند
                    }
                }
            });

        return $count;
    }

    // ─────────────────────────────────────────────
    // متدهای کمکی داخلی
    // ─────────────────────────────────────────────

    private function normalizeItems(Order $order, array $items): array
    {
        $order->loadMissing('items');

        $orderItems = $order->items->keyBy('id');
        $normalized = [];
        $seen = [];

        foreach ($items as $row) {
            $itemId = (int) ($row['order_item_id'] ?? 0);
            $qty = (int) ($row['quantity'] ?? 0);

            if ($itemId <= 0 || isset($seen[$itemId])) {
                continue;
            }

            $orderItem = $orderItems->get($itemId);

            if (! $orderItem) {
                throw new \RuntimeException('یکی از اقلام انتخاب‌شده معتبر نیست.');
            }

            // تعداد هرگز بیشتر از تعداد خریداری‌شده نمی‌شود
            $qty = max(1, min($qty, (int) $orderItem->quantity));

            $seen[$itemId] = true;
            $normalized[] = [
                'order_item_id' => $orderItem->id,
                'product_name' => $orderItem->product_name,
                'quantity' => $qty,
            ];
        }

        if ($normalized === []) {
            throw new \RuntimeException('حداقل یک قلم از سفارش را برای تعویض انتخاب کنید.');
        }

        return $normalized;
    }

    private function rulesMessage(Order $order): string
    {
        $rules = collect(config('exchange.rules', []))->filter()->values();

        $lines = [
            "سلام! به بخش تعویض کالا خوش آمدید 🌱",
            "درخواست تعویض برای سفارش {$order->order_number} ثبت شد.",
            '',
            'قوانین تعویض کالا:',
        ];

        foreach ($rules as $i => $rule) {
            $lines[] = ($i + 1).') '.$rule;
        }

        $lines[] = '';
        $lines[] = 'در صورت موافقت با قوانین، دکمه «قبول دارم» و در غیر این صورت «قبول ندارم» را بزنید.';

        return implode("\n", $lines);
    }

    private function detailsPrompt(): string
    {
        $maxPhotos = (int) config('exchange.max_photos', 5);

        return "ممنون! حالا لطفاً دلیل یا مشکل کالا را به‌صورت کامل توضیح دهید. در صورت نیاز می‌توانید تا {$maxPhotos} عکس هم ارسال کنید. سپس دکمه «ثبت نهایی و ارسال برای بررسی» را بزنید.";
    }

    private function notifyUser(?Order $order, string $text): void
    {
        if (! $order) {
            return;
        }

        $phone = $this->orders->resolvePhone($order);

        if (! $phone) {
            return;
        }

        $storeName = StoreSettings::get('store_name', config('app.name'));

        try {
            $this->sms->send($phone, "{$storeName}: {$text}");
        } catch (\Throwable $e) {
            report($e); // خطای پیامک نباید فرایند اصلی را خراب کند
        }
    }

    private function botMessage(ExchangeRequest $exchange, string $body): ExchangeMessage
    {
        return $exchange->messages()->create([
            'sender_type' => ExchangeMessage::SENDER_BOT,
            'user_id' => null,
            'body' => $body,
        ]);
    }

    private function userMessage(ExchangeRequest $exchange, User $user, string $body, array $attachments = []): ExchangeMessage
    {
        return $exchange->messages()->create([
            'sender_type' => ExchangeMessage::SENDER_USER,
            'user_id' => $user->id,
            'body' => $body !== '' ? $body : null,
            'attachments' => $attachments !== [] ? array_values($attachments) : null,
        ]);
    }

    private function assertOwner(ExchangeRequest $exchange, User $user): void
    {
        if ((int) $exchange->user_id !== (int) $user->id) {
            throw new \RuntimeException('دسترسی به این درخواست ندارید.');
        }
    }

    private function locked(int $exchangeId): ExchangeRequest
    {
        return ExchangeRequest::query()->whereKey($exchangeId)->lockForUpdate()->firstOrFail();
    }
}