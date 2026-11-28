<?php

namespace App\Enums;

enum ExchangeStatus: string
{
    // مراحل باز تیکت (به ترتیب فلو)
    case RulesPending = 'rules_pending';       // در انتظار تایید قوانین توسط کاربر
    case Questions = 'questions';              // در حال پاسخ به سوال‌های ربات
    case Details = 'details';                  // در انتظار توضیح مشکل + عکس
    case Review = 'review';                    // در انتظار تایید/رد اولیه ادمین
    case ApprovedSend = 'approved_send';       // تایید شده — در انتظار ارسال محصول توسط کاربر
    case ShippedBack = 'shipped_back';         // کد رهگیری ثبت شده — در انتظار تایید نهایی ادمین
    case Exchanging = 'exchanging';            // تعویض در جریان — سفارش به آماده‌سازی برگشته

    // وضعیت‌های بسته
    case Completed = 'completed';              // بسته خودکار بعد از ۷ روز
    case ClosedRejected = 'closed_rejected';   // رد قوانین یا رد توسط ادمین
    case ClosedAdmin = 'closed_admin';         // بسته دستی توسط ادمین

    public function label(): string
    {
        return match ($this) {
            self::RulesPending => 'در انتظار تایید قوانین',
            self::Questions => 'در حال پاسخ به سوالات',
            self::Details => 'در انتظار توضیحات و مدارک',
            self::Review => 'در انتظار بررسی ادمین',
            self::ApprovedSend => 'در انتظار ارسال محصول',
            self::ShippedBack => 'در انتظار تایید دریافت',
            self::Exchanging => 'در حال تعویض',
            self::Completed => 'تکمیل شده',
            self::ClosedRejected => 'رد شده',
            self::ClosedAdmin => 'بسته شده توسط ادمین',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::RulesPending, self::Questions, self::Details => 'amber',
            self::Review, self::ShippedBack => 'blue',
            self::ApprovedSend => 'indigo',
            self::Exchanging => 'purple',
            self::Completed => 'emerald',
            self::ClosedRejected => 'rose',
            self::ClosedAdmin => 'zinc',
        };
    }

    /** تیکت هنوز باز است و جریان دارد. */
    public function isOpen(): bool
    {
        return ! $this->isClosed();
    }

    /** تیکت بسته شده (به هر دلیلی). */
    public function isClosed(): bool
    {
        return in_array($this, [
            self::Completed,
            self::ClosedRejected,
            self::ClosedAdmin,
        ], true);
    }

    /** مراحلی که تیکت منتظر اقدام ادمین است (برای نشان پنل ادمین). */
    public function needsAdminAction(): bool
    {
        return in_array($this, [self::Review, self::ShippedBack], true);
    }
}