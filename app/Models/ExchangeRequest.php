<?php

namespace App\Models;

use App\Enums\ExchangeStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExchangeRequest extends Model
{
    protected $fillable = [
        'order_id',
        'user_id',
        'status',
        'items',
        'answers',
        'admin_note',
        'return_tracking_code',
        'rules_accepted_at',
        'submitted_for_review_at',
        'tracking_submitted_at',
        'exchanging_at',
        'auto_close_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExchangeStatus::class,
            'items' => 'array',
            'answers' => 'array',
            'rules_accepted_at' => 'datetime',
            'submitted_for_review_at' => 'datetime',
            'tracking_submitted_at' => 'datetime',
            'exchanging_at' => 'datetime',
            'auto_close_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ExchangeMessage::class);
    }

    // ------------------------------
    // وضعیت تیکت
    // ------------------------------

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function isClosed(): bool
    {
        return $this->status->isClosed();
    }

    public function needsAdminAction(): bool
    {
        return $this->status->needsAdminAction();
    }

    // ------------------------------
    // اسکوپ‌ها
    // ------------------------------

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [
            ExchangeStatus::Completed->value,
            ExchangeStatus::ClosedRejected->value,
            ExchangeStatus::ClosedAdmin->value,
        ]);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ExchangeStatus::Completed->value,
            ExchangeStatus::ClosedRejected->value,
            ExchangeStatus::ClosedAdmin->value,
        ]);
    }

    public function scopeUnreadForAdmin(Builder $query): Builder
    {
        return $query->whereHas('messages', function (Builder $q) {
            $q->where('sender_type', 'user')->whereNull('admin_read_at');
        });
    }

    public function scopeNeedsAdminAction(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ExchangeStatus::Review->value,
            ExchangeStatus::ShippedBack->value,
        ]);
    }

    // ------------------------------
    // خوانده‌شدن پیام‌ها
    // ------------------------------

    public function markReadByAdmin(): void
    {
        $this->messages()
            ->where('sender_type', 'user')
            ->whereNull('admin_read_at')
            ->update(['admin_read_at' => now()]);
    }

    public function markReadByUser(): void
    {
        $this->messages()
            ->whereIn('sender_type', ['admin', 'bot'])
            ->whereNull('user_read_at')
            ->update(['user_read_at' => now()]);
    }

    public function unreadCountForAdmin(): int
    {
        return $this->messages()
            ->where('sender_type', 'user')
            ->whereNull('admin_read_at')
            ->count();
    }

    public function unreadCountForUser(): int
    {
        return $this->messages()
            ->whereIn('sender_type', ['admin', 'bot'])
            ->whereNull('user_read_at')
            ->count();
    }

    // ------------------------------
    // کمکی
    // ------------------------------

    /** آیا کاربر می‌تواند در این مرحله پیام آزاد بفرستد؟ */
    public function canUserChat(): bool
    {
        return $this->status === ExchangeStatus::Details;
    }

    /** آیا فیلد کد رهگیری باید به کاربر نمایش داده شود؟ */
    public function awaitsTrackingCode(): bool
    {
        return $this->status === ExchangeStatus::ApprovedSend;
    }

    /** خلاصه اقلام انتخاب‌شده برای نمایش (مثلاً «کتاب الف × ۲»). */
    public function itemsSummary(): string
    {
        return collect($this->items ?? [])
            ->map(fn (array $item) => ($item['product_name'] ?? '—').' × '.to_persian_digits((string) ($item['quantity'] ?? 1)))
            ->implode('، ');
    }
}