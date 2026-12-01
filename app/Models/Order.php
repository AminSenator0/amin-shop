<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'order_number',
        'status',
        'payment_status',
        'payment_ref',
        'tracking_code',
        'payment_authority',
        'shipping_method_id',
        'payment_method',
        'coupon_id',
        'coupon_code',
        'subtotal',
        'shipping_cost',
        'discount_amount',
        'total',
        'shipping_address',
        'notes',
        'internal_notes',
        'paid_at',
        'c2c_discount',
        'payable',
        'wallet_amount',
        'shipped_at',
        'delivered_at',
        'admin_read_at',
         'order_type',
        'presale_campaign_id',
        'presale_status',
        'presale_final_total',
        'presale_penalties_total',
        'presale_total_paid',
        'presale_deadline_at',
        'presale_completed_at',
        'presale_refunded_at',
        'presale_payment_deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'shipping_address' => 'array',
            'payment_method' => 'string',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'wallet_amount' => 'integer',
            'delivered_at' => 'datetime',
            'admin_read_at' => 'datetime',
            'order_type'              => 'string',
            'presale_status'          => 'string',
            'presale_final_total'     => 'integer',
            'presale_penalties_total' => 'integer',
            'presale_total_paid'      => 'integer',
            'presale_deadline_at'     => 'datetime',
            'presale_completed_at'    => 'datetime',
            'presale_refunded_at'     => 'datetime',
            'presale_payment_deadline_at' => 'datetime',
        ];
    }

    public function scopeUnreadByAdmin(Builder $query): Builder
    {
        return $query->whereNull('admin_read_at');
    }

    public function isUnreadByAdmin(): bool
    {
        return $this->admin_read_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

   public function c2cPayment(): \Illuminate\Database\Eloquent\Relations\HasOne
{
    return $this->hasOne(C2CPayment::class)->latestOfMany();
}
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(OrderActivity::class)->latest();
    }

    public static function generateOrderNumber(): string
    {
        return 'ORD-'.now()->format('Ymd').'-'.strtoupper(substr(uniqid(), -6));
    }

        /**
     * مبلغی که باید از درگاه پرداخت شود (پس از کسر سهم کیف پول).
     *
     * ⚠️ همیشه سمت سرور محاسبه می‌شود — هرگز به ورودی کاربر اعتماد نمی‌کند.
     * برای سفارش‌های قدیمی payable=0 → fallback به total
     */
    public function gatewayPayable(): int
    {
        $base = (int) ($this->payable > 0 ? $this->payable : $this->total);

        return max(0, $base - (int) $this->wallet_amount);
    }

    /**
     * آیا سفارش کاملاً با کیف پول پرداخت شده؟
     */
    public function isFullyPaidByWallet(): bool
    {
        return (int) $this->wallet_amount > 0 && $this->gatewayPayable() === 0;
    }
    public function canBePaidOnline(): bool
    {
        if (in_array($this->status, [OrderStatus::Cancelled, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            return false;
        }

        if (! in_array($this->status, [OrderStatus::Pending, OrderStatus::Failed], true)) {
            return false;
        }

        return in_array($this->payment_status, [PaymentStatus::Pending, PaymentStatus::Failed], true);
    }

    public function canBeCancelledByUser(): bool
    {
        if ($this->status === OrderStatus::Cancelled) {
            return false;
        }

        return in_array($this->status, [OrderStatus::Pending, OrderStatus::Failed, OrderStatus::Paid], true);
    }

    public function canBeCancelledByAdmin(): bool
    {
        if ($this->status === OrderStatus::Cancelled) {
            return false;
        }

        return ! in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true);
    }

    /**
     * آیا کاربر می‌تواند برای این سفارش درخواست مرجوعی ثبت کند؟
     *
     * مرجوعی فقط برای سفارش‌های پرداخت‌شده‌ای معتبر است که هنوز ارسال نشده‌اند
     * («پرداخت‌شده» یا «در حال آماده‌سازی»). پس از ارسال، مسیر پشتیبانی
     * از طریق «درخواست تعویض» انجام می‌شود.
     */
    public function canBeReturnedByUser(): bool
    {
        if (! in_array($this->status, [OrderStatus::Paid, OrderStatus::Processing], true)) {
            return false;
        }

        return ! $this->returns()
            ->whereIn('status', [ReturnStatus::Pending, ReturnStatus::Approved])
            ->exists();
    }
    
    public function hasOpenReturn(): bool
    {
        return $this->returns()
            ->whereIn('status', [ReturnStatus::Pending, ReturnStatus::Approved])
            ->exists();
    }

    public function latestReturn(): ?OrderReturn
    {
        return $this->returns()->latest()->first();
    }
        public function isPresale(): bool
    {
        return $this->order_type === 'presale';
    }

        public function returnablePaidAmount(): int
    {
        $paid = $this->isPresale()
            ? (int) ($this->presale_total_paid ?? 0)
            : (int) $this->total;

        return max(0, $paid - (int) $this->shipping_cost);
    }

    // public function presalePayments(): \Illuminate\Database\Eloquent\Relations\HasMany
    // {
    //     return $this->hasMany(\App\Models\PresalePayment::class);
    // }
        public function presaleCampaign()
    {
        return $this->belongsTo(\App\Models\PresaleCampaign::class);
    }

    public function presalePayments()
    {
        return $this->hasMany(\App\Models\PresalePayment::class, 'order_id');
    }
        /*
    |--------------------------------------------------------------------------
    | Exchange Requests (درخواست‌های تعویض)
    |--------------------------------------------------------------------------
    */

    public function exchanges(): HasMany
    {
        return $this->hasMany(ExchangeRequest::class);
    }

    public function latestExchange(): ?ExchangeRequest
    {
        return $this->exchanges()->latest()->first();
    }

    public function hasOpenExchange(): bool
    {
        return $this->exchanges()->open()->exists();
    }

    /**
     * آخرین مهلت مجاز ثبت درخواست تعویض (برای نمایش شمارش معکوس در UI).
     * اگر سفارش اصلاً واجد شرایط زمانی نباشد null برمی‌گرداند.
     */
    public function exchangeDeadline(): ?\Carbon\Carbon
    {
        $baseDate = match ($this->status) {
            OrderStatus::Shipped => $this->shipped_at,
            OrderStatus::Delivered => $this->delivered_at,
            default => null,
        };

        if (! $baseDate) {
            return null;
        }

        return $baseDate->copy()->addDays((int) config('exchange.window_days', 10));
    }

    /**
     * آیا کاربر می‌تواند برای این سفارش درخواست تعویض ثبت کند؟
     *
     * شرایط (همه باید برقرار باشند):
     *  - وضعیت سفارش «ارسال شده» یا «تحویل شده» باشد
     *  - از تاریخ ارسال/تحویل بیش از window_days روز نگذشته باشد
     *  - تیکت تعویض باز برای این سفارش وجود نداشته باشد
     *  - درخواست مرجوعی باز (در انتظار/تایید شده) وجود نداشته باشد
     */
    public function canBeExchangedByUser(): bool
    {
        if (! in_array($this->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            return false;
        }

        $deadline = $this->exchangeDeadline();

        if (! $deadline || $deadline->isPast()) {
            return false;
        }

        if ($this->hasOpenExchange()) {
            return false;
        }

        return ! $this->hasOpenReturn();
    }
        /**
     * جمع موعود پیش‌فروش: فقط قیمت نهایی کالا + جریمه‌ها.
     * هزینه ارسال جداگانه و فقط یک‌بار موقع ثبت سفارش پرداخت می‌شود
     * و هیچ‌وقت وارد محاسبات اقساط/مانده نمی‌شود.
     */
    public function presaleTotalDue(): int
    {
        return (int) ($this->presale_final_total ?? 0)
            + (int) ($this->presale_penalties_total ?? 0);
    }

    /**
     * مبلغی که واقعاً بابت کالا پرداخت شده (پول پست از آن جدا شده).
     */
    public function presaleGoodsPaid(): int
    {
        $paid = (int) ($this->presale_total_paid ?? 0);
        $shipping = (int) ($this->shipping_cost ?? 0);

        return max(0, $paid - min($shipping, $paid));
    }

    /**
     * مانده قابل پرداخت برای تسویه (فقط مبلغ کالا).
     */
    public function presaleRemaining(): int
    {
        return max(0, $this->presaleTotalDue() - $this->presaleGoodsPaid());
    }
}
