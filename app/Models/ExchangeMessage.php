<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ExchangeMessage extends Model
{
    public const SENDER_USER = 'user';
    public const SENDER_ADMIN = 'admin';
    public const SENDER_BOT = 'bot';

    protected $fillable = [
        'exchange_request_id',
        'sender_type',
        'user_id',
        'body',
        'attachments',
        'admin_read_at',
        'user_read_at',
    ];

    protected $casts = [
        'attachments' => 'array',
        'admin_read_at' => 'datetime',
        'user_read_at' => 'datetime',
    ];

    public function exchangeRequest(): BelongsTo
    {
        return $this->belongsTo(ExchangeRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isBot(): bool
    {
        return $this->sender_type === self::SENDER_BOT;
    }

    public function isFromUser(): bool
    {
        return $this->sender_type === self::SENDER_USER;
    }

    public function isFromAdmin(): bool
    {
        return $this->sender_type === self::SENDER_ADMIN;
    }

    public function hasAttachments(): bool
    {
        return !empty($this->attachments);
    }

    /**
     * آدرس‌های قابل نمایش پیوست‌ها (مسیرها به‌صورت نسبی در دیسک public ذخیره می‌شوند).
     *
     * @return array<int, string>
     */
    public function attachmentUrls(): array
    {
        return collect($this->attachments ?? [])
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->map(fn (string $path) => Storage::disk('public')->url($path))
            ->values()
            ->all();
    }

    /**
     * برچسب فرستنده برای نمایش بالای حباب چت.
     */
    public function senderLabel(): string
    {
        return match ($this->sender_type) {
            self::SENDER_BOT => 'ربات تعویض',
            self::SENDER_ADMIN => 'پشتیبانی فروشگاه',
            default => $this->user?->name ?? 'کاربر',
        };
    }
}