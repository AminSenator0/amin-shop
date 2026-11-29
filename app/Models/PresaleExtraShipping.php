<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresaleExtraShipping extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SHIPPED = 'shipped';

    public const STATUSES = [
        self::STATUS_PENDING => 'در انتظار پرداخت',
        self::STATUS_PAID => 'پرداخت‌شده — در صف ارسال',
        self::STATUS_FAILED => 'پرداخت ناموفق',
        self::STATUS_SHIPPED => 'ارسال‌شده',
    ];

    public const STATUS_COLORS = [
        self::STATUS_PENDING => 'amber',
        self::STATUS_PAID => 'emerald',
        self::STATUS_FAILED => 'rose',
        self::STATUS_SHIPPED => 'blue',
    ];

    protected $fillable = [
        'order_id',
        'user_id',
        'shipping_method_id',
        'shipping_method_name',
        'items',
        'items_count',
        'amount',
        'method',
        'status',
        'authority',
        'ref_id',
        'failure_reason',
        'paid_at',
        'shipped_at',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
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

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'gray';
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_SHIPPED], true);
    }

    public function isShipped(): bool
    {
        return $this->status === self::STATUS_SHIPPED;
    }
}