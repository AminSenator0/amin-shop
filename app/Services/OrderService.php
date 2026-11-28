<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\OrderConfirmationMail;
use App\Mail\OrderStatusMail;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCustomFieldOption;
use App\Models\User;
use App\Support\StoreSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Enums\WalletReferenceType;
use App\Models\Wallet;
use App\Enums\PresaleStatus;
use App\Models\PresaleCampaign;
use App\Models\PresaleProduct;

class OrderService
{
    public function __construct(
        private SmsService $sms,
        private WalletService $wallets,
    ) {}

    public function pendingActionCount(): int
    {
        return Order::query()
            ->where('payment_status', PaymentStatus::Paid)
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Processing])
            ->count();
    }

    public function unreadCount(): int
    {
        return Order::query()->unreadByAdmin()->count();
    }

    public function recentUnread(int $limit = 3): Collection
    {
        return Order::query()
            ->unreadByAdmin()
            ->with('user')
            ->latest()
            ->limit($limit)
            ->get();
    }

    public function markAsReadByAdmin(Order $order): void
    {
        if ($order->isUnreadByAdmin()) {
            $order->update(['admin_read_at' => now()]);
        }
    }

    public function markAllReadByAdmin(): int
    {
        return Order::query()->unreadByAdmin()->update(['admin_read_at' => now()]);
    }

    public function stats(): array
    {
        return [
            'total' => Order::count(),
            'needs_action' => $this->pendingActionCount(),
            'unread' => $this->unreadCount(),
            'today' => Order::whereDate('created_at', today())->count(),
        ];
    }

    public function createPresaleOrder(int $userId, int $campaignId, array $cartItems, array $shippingAddress): Order
    {
        return DB::transaction(function () use ($userId, $campaignId, $cartItems, $shippingAddress) {
            $campaign = PresaleCampaign::findOrFail($campaignId);

            if (!$campaign->isOpenNow()) {
                throw new \RuntimeException('کمپین پیش‌فروش در حال حاضر باز نیست.');
            }

            $subtotal = 0;
            foreach ($cartItems as $item) {
                $subtotal += $item['price'] * $item['quantity'];
            }

            $order = Order::create([
                'user_id'               => $userId,
                'order_number'          => Order::generateOrderNumber(),
                'order_type'            => 'presale',
                'presale_campaign_id'   => $campaignId,
                'presale_status'        => PresaleStatus::AwaitingFinalPrice->value,
                'status'                => OrderStatus::Pending,
                'payment_status'        => PaymentStatus::Pending,
                'subtotal'              => $subtotal,
                'total'                 => $subtotal,
                'payable'               => $subtotal,
                'paid'                  => 0,
                'shipping_address'      => (function () use ($shippingAddress) {
                    $address = \App\Models\Address::find($shippingAddress['address_id'] ?? null);
                    if ($address) {
                        return [
                            'full_name'   => $address->full_name,
                            'province'    => $address->province,
                            'city'        => $address->city,
                            'address'     => $address->address,
                            'postal_code' => $address->postal_code,
                            'phone'       => $address->phone,
                        ];
                    }
                    return $shippingAddress;
                })(),
            ]);

            foreach ($cartItems as $item) {
                $presaleProduct = PresaleProduct::with('product')->findOrFail($item['presale_product_id']);
                $product = $presaleProduct->product;

                OrderItem::create([
                    'order_id'            => $order->id,
                    'product_id'          => $product->id,
                 'product_name'        => $product->name . ($presaleProduct->customFieldsLabel() ? ' (' . $presaleProduct->customFieldsLabel() . ')' : ''),
                    'product_sku'         => $product->sku,
                   'options'             => null,
                    'custom_fields'       => $presaleProduct->custom_fields,
                    'price'               => $item['price'],
                    'quantity'            => $item['quantity'],
                    'total'               => $item['price'] * $item['quantity'],
                    'presale_product_id'  => $presaleProduct->id,
                    'presale_final_price' => null,
                    'presale_penalty'     => 0,
                ]);
            }

            $this->logActivity($order, 'created', 'سفارش پیش‌فروش ثبت شد.');

            return $order;
        });
    }

    public function filteredQuery(Request $request): Builder
    {
        $query = Order::with('user');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
         if ($request->filled('campaign_id')) {
            $query->where('presale_campaign_id', $request->campaign_id);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->boolean('needs_action')) {
            $query->where('payment_status', PaymentStatus::Paid)
                ->whereIn('status', [OrderStatus::Paid, OrderStatus::Processing]);
        }

        if ($request->boolean('unread')) {
            $query->unreadByAdmin();
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('tracking_code', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        return $query->latest();
    }

    public function resolvePhone(Order $order): ?string
    {
        return $order->shipping_address['phone']
            ?? $order->user?->phone
            ?? null;
    }

    public function resolveEmail(Order $order): ?string
    {
        return $order->user?->email;
    }

    public function logActivity(Order $order, string $action, string $description, ?array $meta = null, ?User $actor = null): void
    {
        $order->activities()->create([
            'user_id' => $actor?->id ?? auth()->id(),
            'action' => $action,
            'description' => $description,
            'meta' => $meta,
        ]);
    }

    /**
     * برگشت سهم کیف پول سفارش به کیف پول کاربر.
     *
     * - فقط اگر wallet_amount > 0 باشد اجرا می‌شود
     * - credit با reference (order_refund, order_id) → idempotent (تکرار بی‌اثر)
     * - بعد از برگشت، wallet_amount صفر می‌شود تا دوبار refund رخ ندهد
     */
    public function refundWalletPart(Order $order): void
    {
        $amount = (int) $order->wallet_amount;

        if ($amount <= 0) {
            return;
        }

        $wallet = Wallet::query()->where('user_id', $order->user_id)->first();

        if (! $wallet) {
            return;
        }

        $this->wallets->credit(
            $wallet,
            $amount,
            WalletReferenceType::OrderRefund,
            $order->id,
            'برگشت سهم کیف پول سفارش '.$order->order_number
        );

        $order->update(['wallet_amount' => 0]);

        $this->logActivity($order, 'wallet_refunded', 'سهم کیف پول ('.format_price($amount).') به کیف پول کاربر برگشت.');
    }

    public function notifyStatusChange(Order $order, OrderStatus $status, bool $sendSms, bool $sendEmail = false): bool
    {
        $smsSent = false;

        if ($sendSms) {
            $phone = $this->resolvePhone($order);

            if ($phone) {
                $storeName = StoreSettings::get('store_name', config('app.name'));

                $text = match ($status) {
                    OrderStatus::Processing => "{$storeName}: سفارش {$order->order_number} در حال آماده‌سازی است.",
                    OrderStatus::Shipped => $this->shippedMessage($order, $storeName),
                    OrderStatus::Delivered => "{$storeName}: سفارش {$order->order_number} تحویل داده شد. از خرید شما سپاسگزاریم.",
                    default => null,
                };

                if ($text) {
                    $smsSent = match ($status) {
                        OrderStatus::Processing => $this->sms->notifyOrderProcessing($phone, $order, $storeName),
                        OrderStatus::Shipped => $this->sms->notifyOrderShipped($phone, $order, $storeName),
                        OrderStatus::Delivered => $this->sms->notifyOrderDelivered($phone, $order, $storeName),
                        default => false,
                    };
                }
            }
        }

        if ($sendEmail) {
            $this->sendStatusEmail($order, $status);
        }

        return $smsSent;
    }

    public function notifyTrackingUpdate(Order $order, bool $sendSms, bool $sendEmail = false): bool
    {
        $smsSent = false;

        if ($sendSms && $order->tracking_code) {
            $phone = $this->resolvePhone($order);

            if ($phone) {
                $storeName = StoreSettings::get('store_name', config('app.name'));
                $smsSent = $this->sms->notifyOrderShipped($phone, $order, $storeName);
            }
        }

        if ($sendEmail && $order->tracking_code) {
            $storeName = StoreSettings::get('store_name', config('app.name'));
            $this->sendEmail($order, $this->shippedMessage($order, $storeName));
        }

        return $smsSent;
    }

    public function sendConfirmationEmail(Order $order): void
    {
        $email = $this->resolveEmail($order);

        if (! $email) {
            return;
        }

        $order->loadMissing(['items', 'shippingMethod']);

        Mail::to($email)->queue(new OrderConfirmationMail($order));
    }

    public function sendStatusEmail(Order $order, OrderStatus $status): void
    {
        $storeName = StoreSettings::get('store_name', config('app.name'));

        $message = match ($status) {
            OrderStatus::Processing => "سفارش {$order->order_number} در حال آماده‌سازی است.",
            OrderStatus::Shipped => $this->shippedMessage($order, $storeName),
            OrderStatus::Delivered => "سفارش {$order->order_number} تحویل داده شد. از خرید شما سپاسگزاریم.",
            OrderStatus::Cancelled => "سفارش {$order->order_number} لغو شد.",
            default => null,
        };

        if ($message) {
            $this->sendEmail($order, $message);
        }
    }

    private function sendEmail(Order $order, string $message): void
    {
        $email = $this->resolveEmail($order);

        if (! $email) {
            return;
        }

        Mail::to($email)->queue(new OrderStatusMail($order, $message));
    }

    private function shippedMessage(Order $order, string $storeName): string
    {
        $message = "{$storeName}: سفارش {$order->order_number} ارسال شد.";

        if ($order->tracking_code) {
            $message .= " کد رهگیری: {$order->tracking_code}";
        }

        return $message;
    }

    public function cancelByUser(Order $order): void
    {
        if (! $order->canBeCancelledByUser()) {
            throw new \RuntimeException('امکان لغو این سفارش وجود ندارد.');
        }

        DB::transaction(function () use ($order) {
            $this->cancelOrder($order, restoreStock: true);
            $this->logActivity($order, 'cancelled', 'سفارش توسط مشتری لغو شد.');
        });

        $this->sendStatusEmail($order->fresh(), OrderStatus::Cancelled);
    }

    public function cancelByAdmin(Order $order, ?User $admin = null): void
    {
        if (! $order->canBeCancelledByAdmin()) {
            throw new \RuntimeException('امکان لغو این سفارش وجود ندارد.');
        }

        $restoreStock = in_array($order->status, [OrderStatus::Pending, OrderStatus::Failed, OrderStatus::Paid, OrderStatus::Processing], true);

        DB::transaction(function () use ($order, $restoreStock, $admin) {
            $this->cancelOrder($order, restoreStock: $restoreStock);
            $this->logActivity($order, 'cancelled', 'سفارش توسط مدیر لغو شد.', actor: $admin);
        });

        $this->sendStatusEmail($order->fresh(), OrderStatus::Cancelled);
    }

    private function cancelOrder(Order $order, bool $restoreStock): void
    {
        $callback = function () use ($order, $restoreStock) {
            if ($restoreStock) {
                $order->load('items');

                $products = Product::query()
                    ->whereIn('id', $order->items->pluck('product_id')->filter()->unique()->values())
                    ->get()
                    ->keyBy('id');

                foreach ($order->items as $item) {
                    if (! $item->product_id) {
                        continue;
                    }

                    // اول موجودی گزینه‌های سفارشی (اگر سفارش از موجودی گزینه کم کرده بود)
                    if ($this->restoreItemOptionStock($item)) {
                        continue;
                    }

                    $product = $products->get($item->product_id);
                    if ($product) {
                        $product->incrementVariantStock(
                            $item->options['size'] ?? null,
                            $item->options['color'] ?? null,
                            $item->quantity
                        );
                    }
                }
            }

            $order->update(['status' => OrderStatus::Cancelled]);

            // برگشت سهم کیف پول (idempotent — اگر صفر باشد کاری نمی‌کند)
            $this->refundWalletPart($order);
        };

        if (DB::transactionLevel() > 0) {
            $callback();

            return;
        }

        DB::transaction($callback);
    }

    public function updatePaymentStatus(Order $order, PaymentStatus $paymentStatus, ?string $note = null, bool $sendEmail = false, ?User $admin = null): void
    {
        $previous = $order->payment_status;

        DB::transaction(function () use ($order, $paymentStatus, $note, $admin, $previous) {
            $order->update(['payment_status' => $paymentStatus]);

            $this->logActivity($order, 'payment_updated', "وضعیت پرداخت از {$previous->label()} به {$paymentStatus->label()} تغییر کرد.", [
                'from' => $previous->value,
                'to' => $paymentStatus->value,
                'note' => $note,
            ], $admin);
        });

        if ($sendEmail) {
            $this->sendEmail($order, "وضعیت پرداخت سفارش {$order->order_number} به «{$paymentStatus->label()}» تغییر کرد.");
        }
    }

    public function markPaymentFailed(Order $order, string $reason = 'پرداخت ناموفق یا لغو شد.'): bool
    {
        $changed = false;

        DB::transaction(function () use ($order, $reason, &$changed) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked) {
                return;
            }

            if ($locked->payment_status === PaymentStatus::Paid || $locked->payment_status === PaymentStatus::Refunded) {
                return;
            }

            if ($locked->status === OrderStatus::Cancelled) {
                if ($locked->payment_status !== PaymentStatus::Failed) {
                    $locked->update(['payment_status' => PaymentStatus::Failed]);
                    $changed = true;
                }

                return;
            }

            $shouldRestoreStock = $locked->payment_status === PaymentStatus::Pending
                && in_array($locked->status, [OrderStatus::Pending, OrderStatus::Failed], true);

            if ($shouldRestoreStock) {
                $locked->load('items');

                $products = Product::query()
                    ->whereIn('id', $locked->items->pluck('product_id')->filter()->unique()->values())
                    ->get()
                    ->keyBy('id');

                foreach ($locked->items as $item) {
                    if (! $item->product_id) {
                        continue;
                    }

                    if ($this->restoreItemOptionStock($item)) {
                        continue;
                    }

                    $product = $products->get($item->product_id);
                    if ($product) {
                        $product->incrementVariantStock(
                            $item->options['size'] ?? null,
                            $item->options['color'] ?? null,
                            $item->quantity
                        );
                    }
                }

                if ($locked->coupon_id) {
                    Coupon::query()->whereKey($locked->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                }
            }

            $updates = [];

            if ($locked->payment_status !== PaymentStatus::Failed) {
                $updates['payment_status'] = PaymentStatus::Failed;
            }

            if ($locked->status !== OrderStatus::Failed) {
                $updates['status'] = OrderStatus::Failed;
            }

            if ($updates !== []) {
                $locked->update($updates);
                $changed = true;
                $this->logActivity($locked, 'payment_failed', $reason);

                // برگشت سهم کیف پول در صورت شکست پرداخت درگاه
                $this->refundWalletPart($locked);
            }
        });

        $order->refresh();

        return $changed;
    }

    public function reserveStockForPaymentRetry(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status !== PaymentStatus::Failed || $locked->status === OrderStatus::Cancelled) {
                return;
            }

            $locked->load('items');

            $products = Product::query()
                ->whereIn('id', $locked->items->pluck('product_id')->filter()->unique()->values())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($locked->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $product = $products->get($item->product_id);

                if (! $product || ! $product->is_active) {
                    throw new \RuntimeException("محصول {$item->product_name} غیرفعال است.");
                }

                $size = $item->options['size'] ?? null;
                $color = $item->options['color'] ?? null;

                // رزرو موجودی گزینه‌های سفارشی (اگر سفارش از موجودی گزینه کم کرده بود)
                if (! $this->reserveItemOptionStock($item)) {
                    if (! $product->hasEnoughStock($item->quantity, $size, $color)) {
                        throw new \RuntimeException("موجودی {$item->product_name} برای پرداخت مجدد کافی نیست.");
                    }

                    $product->decrementVariantStock($size, $color, $item->quantity);
                }
            }

            if ($locked->coupon_id) {
                Coupon::query()->whereKey($locked->coupon_id)->increment('used_count');
            }

            $locked->update([
                'payment_status' => PaymentStatus::Pending,
                'status' => OrderStatus::Pending,
            ]);
            $this->logActivity($locked, 'payment_retry', 'تلاش مجدد برای پرداخت — موجودی دوباره رزرو شد.');
        });

        $order->refresh();
    }

    // ─── کمک‌کننده‌های موجودی گزینه‌های سفارشی ──────────────────

    /**
     * برگردوندن موجودی گزینه‌های سفارشی یک آیتم سفارش.
     * true = موجودی از گزینه‌ها برگشت (مسیر محصول نباید اجرا شود) —
     * دقیقاً هم‌منطق چک‌اوت: هر گزینه‌ای که موجودی اختصاصی دارد، موجودی از همان کم/زیاد می‌شود.
     */
    private function restoreItemOptionStock(OrderItem $item): bool
    {
        $options = $this->optionDetailsForItem($item);

        if ($options->isEmpty()) {
            return false;
        }

        $handled = false;

        foreach ($options as $option) {
            if ($option->hasCustomStock()) {
                $option->increment('stock', $item->quantity);
                $handled = true;
            }
        }

        return $handled;
    }

    /**
     * رزرو موجودی گزینه‌های سفارشی (با لاک) برای پرداخت مجدد.
     * true = رزرو از گزینه‌ها انجام شد؛ false = مسیر قدیمی (محصول/واریانت)
     * @throws \RuntimeException اگر موجودی گزینه کافی نباشد
     */
    private function reserveItemOptionStock(OrderItem $item): bool
    {
        $pairs = $this->itemOptionValuePairs($item);

        if ($pairs === []) {
            return false;
        }

        $options = ProductCustomFieldOption::query()
            ->where(function ($q) use ($pairs) {
                foreach ($pairs as $fieldId => $value) {
                    $q->orWhere(function ($qq) use ($fieldId, $value) {
                        $qq->where('product_custom_field_id', $fieldId)
                           ->where('value', $value);
                    });
                }
            })
            ->lockForUpdate()
            ->get();

        if ($options->isEmpty()) {
            return false;
        }

        $handled = false;

        foreach ($options as $option) {
            if ($option->hasCustomStock()) {
                if ($option->stock < $item->quantity) {
                    throw new \RuntimeException("موجودی گزینه «{$option->value}» برای {$item->product_name} کافی نیست.");
                }

                $option->decrement('stock', $item->quantity);
                $handled = true;
            }
        }

        return $handled;
    }
    /**
     * ردیف‌های جزئیات گزینه‌های یک آیتم سفارش (بدون لاک — فقط برای restore)
     */
    private function optionDetailsForItem(OrderItem $item): Collection
    {
        $pairs = $this->itemOptionValuePairs($item);

        if ($pairs === []) {
            return collect();
        }

        return ProductCustomFieldOption::query()
            ->where(function ($q) use ($pairs) {
                foreach ($pairs as $fieldId => $value) {
                    $q->orWhere(function ($qq) use ($fieldId, $value) {
                        $qq->where('product_custom_field_id', $fieldId)
                           ->where('value', $value);
                    });
                }
            })
            ->get();
    }

        /**
     * جفت‌های [fieldId => value] فیلدهای سفارشی یک آیتم سفارش —
     * سازگار با هر دو فرمت ذخیره‌شده (قدیمی: مقدار ساده / جدید: آرایه با کلید value)
     */
    private function itemOptionValuePairs(OrderItem $item): array
    {
        $customFields = $item->custom_fields ?? [];

        if (! is_array($customFields) || $customFields === []) {
            return [];
        }

        $pairs = [];

        foreach ($customFields as $fieldId => $data) {
            $value = is_array($data) ? ($data['value'] ?? null) : $data;
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '') {
                continue;
            }

            $pairs[(int) $fieldId] = $value;
        }

        return $pairs;
    }
    // ─── پایان کمک‌کننده‌ها ─────────────────────────────────────

    public function reorder(Order $order, CartService $cart): array
    {
        $order->load('items.product');
        $added = 0;
        $skipped = [];

        foreach ($order->items as $item) {
            $product = $item->product;

            if (! $product || ! $product->is_active || ! $product->isInStock()) {
                $skipped[] = $item->product_name;

                continue;
            }

            try {
                $size = $item->options['size'] ?? null;
                $color = $item->options['color'] ?? null;
                $availableStock = $product->variantStock($size, $color);
                $qty = min($item->quantity, max(1, $availableStock));
                $cart->add($product->id, $qty, $size, $color, $item->custom_fields ?? []);
                $added += $qty;
            } catch (\RuntimeException) {
                $skipped[] = $item->product_name;
            }
        }

        return ['added' => $added, 'skipped' => $skipped];
    }

    public function createManualOrder(array $data, ?User $admin = null): Order
    {
        $order = DB::transaction(function () use ($data, $admin) {
            $shippingMethod = \App\Models\ShippingMethod::findOrFail($data['shipping_method_id']);
            $subtotal = 0;
            $lineItems = [];

            foreach ($data['items'] as $row) {
                $product = Product::lockForUpdate()->findOrFail($row['product_id']);

                if (! $product->is_active) {
                    throw new \RuntimeException("محصول {$product->name} غیرفعال است.");
                }

                $size = $row['size'] ?? null;
                $color = $row['color'] ?? null;
                $qty = (int) $row['quantity'];

                if (! $product->hasEnoughStock($qty, $size, $color)) {
                    throw new \RuntimeException("موجودی {$product->name} کافی نیست.");
                }

                if ($product->hasSizes() && blank($size)) {
                    throw new \RuntimeException("سایز محصول {$product->name} الزامی است.");
                }

                if ($product->hasColors() && blank($color)) {
                    throw new \RuntimeException("رنگ محصول {$product->name} الزامی است.");
                }

                $lineTotal = $product->price * $qty;
                $subtotal += $lineTotal;

                $lineItems[] = compact('product', 'qty', 'size', 'color', 'lineTotal');
            }

            $shippingCost = $shippingMethod->calculateCost($subtotal);
            $total = $subtotal + $shippingCost;
            $markAsPaid = ! empty($data['mark_as_paid']);

            $order = Order::create([
                'user_id' => $data['user_id'],
                'order_number' => Order::generateOrderNumber(),
                'status' => $markAsPaid ? OrderStatus::Paid : OrderStatus::Pending,
                'payment_status' => $markAsPaid ? PaymentStatus::Paid : PaymentStatus::Pending,
                'payment_ref' => $markAsPaid ? 'MANUAL-'.strtoupper(uniqid()) : null,
                'paid_at' => $markAsPaid ? now() : null,
                'shipping_method_id' => $shippingMethod->id,
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'discount_amount' => 0,
                'total' => $total,
                'shipping_address' => [
                    'full_name' => $data['full_name'],
                    'phone' => $data['phone'],
                    'province' => $data['province'],
                    'city' => $data['city'],
                    'address' => $data['address'],
                    'postal_code' => $data['postal_code'],
                ],
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($lineItems as $line) {
                $line['product']->decrementVariantStock($line['size'] ?? null, $line['color'] ?? null, $line['qty']);

                $options = array_filter([
                    'size' => $line['size'] ?? null,
                    'color' => $line['color'] ?? null,
                ]);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'product_sku' => $line['product']->sku,
                    'options' => $options !== [] ? $options : null,
                    'price' => $line['product']->price,
                    'quantity' => $line['qty'],
                    'total' => $line['lineTotal'],
                ]);
            }

            $this->logActivity($order, 'created', 'سفارش دستی توسط مدیر ثبت شد.', actor: $admin);

            return $order;
        });

        $this->sendConfirmationEmail($order);

        return $order;
    }

    public function cancelExpiredPendingOrders(): int
    {
        $hours = config('orders.pending_expiry_hours', 24);
        $count = 0;

        Order::query()
            ->where('payment_status', PaymentStatus::Pending)
            ->where('status', OrderStatus::Pending)
             ->where('order_type', '!=', 'presale')   // ← این خط اضافه شه
            ->where('created_at', '<', now()->subMinutes(20))
            ->with('items')
            ->chunkById(50, function ($orders) use (&$count) {
                foreach ($orders as $order) {
                    try {
                        DB::transaction(function () use ($order) {
                            $this->cancelOrder($order, restoreStock: true);
                            $this->logActivity($order, 'auto_cancelled', 'سفارش به‌دلیل عدم پرداخت در مهلت مقرر لغو شد.');
                        });
                        $count++;
                    } catch (\Throwable) {
                        // skip problematic orders
                    }
                }
            });

        return $count;
    }

    public function calculatePartialRefundAmount(Order $order, array $itemQuantities): int
    {
        $returnablePaid = $order->returnablePaidAmount();
        $amount = 0;

        // پیش‌فروش: بر اساس قیمت نهایی اقلام و نسبت مبلغ واقعاً پرداخت‌شده
        if ($order->isPresale()) {
            $selectedValue = 0;
            $totalValue = 0;

            foreach ($order->items as $item) {
                $unitPrice = (int) ($item->presale_final_price ?: $item->price);
                $totalValue += $unitPrice * (int) $item->quantity;

                $qty = min(
                    max(0, (int) ($itemQuantities[$item->id] ?? 0)),
                    (int) $item->quantity
                );

                $selectedValue += $unitPrice * $qty;
            }

            if ($selectedValue <= 0 || $totalValue <= 0) {
                return $returnablePaid;
            }

            return min(
                $returnablePaid,
                (int) round($returnablePaid * ($selectedValue / $totalValue))
            );
        }

        // سفارش عادی: فقط مبلغ اقلام انتخاب‌شده، بدون هزینه ارسال
        foreach ($order->items as $item) {
            $qty = min(
                max(0, (int) ($itemQuantities[$item->id] ?? 0)),
                (int) $item->quantity
            );

            if ($qty > 0) {
                $amount += (int) $item->price * $qty;
            }
        }

        return $amount > 0
            ? min($amount, $returnablePaid)
            : $returnablePaid;
    }
}