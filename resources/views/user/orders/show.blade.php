@extends('layouts.user')

@section('title', 'جزئیات سفارش')

@section('content')
<x-user.breadcrumb :items="[
    ['label' => 'داشبورد', 'url' => route('user.dashboard')],
    ['label' => 'سفارشات من', 'url' => route('user.orders.index')],
    ['label' => $order->order_number],
]" />

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <x-user.page-header
        class="!mb-0"
        :title="'سفارش '.$order->order_number"
        :subtitle="'ثبت‌شده در '.format_jalali($order->created_at, 'Y/m/d — H:i')"
    />
    <div class="flex flex-wrap items-center gap-2">
        @if($order->status->value === 'cancelled')
            <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-100 px-3 py-1 text-sm font-medium text-rose-700">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
                لغو شده
            </span>
        @else
            <x-user.status-badge :status="$order->status" />
            <x-user.status-badge :status="$order->payment_status" />
        @endif
    </div>

<div class="user-quick-actions">
    {{-- پیش‌فروش: پرداخت بیعانه/قسط --}}
    @if($order->isPresale())
        <!-- @if(in_array($order->presale_status, [\App\Enums\PresaleStatus::AwaitingFinalPrice->value, \App\Enums\PresaleStatus::AwaitingPayment->value, \App\Enums\PresaleStatus::PartiallyPaid->value], true))
            <a href="{{ route('checkout.payment', $order) }}" class="user-action-chip is-primary">
                @if($order->presale_status === \App\Enums\PresaleStatus::AwaitingFinalPrice->value)
                    پرداخت بیعانه
                @else
                    پرداخت قسط
                @endif
            </a>
        @endif -->
    @else
        {{-- خرید عادی (کد قبلی بدون تغییر) --}}
        @if(in_array($order->payment_status->value, ['pending', 'failed'], true) && ! in_array($order->status->value, ['cancelled', 'shipped', 'delivered'], true))
            <a href="{{ route('checkout.payment', $order) }}" class="user-action-chip is-primary">
                {{ $order->payment_status->value === 'failed' || $order->status->value === 'failed' ? 'تلاش مجدد پرداخت' : 'پرداخت سفارش' }}
            </a>
        @endif
    @endif

    @if($order->payment_status->value === 'paid' && ! $order->isPresale())
        <a href="{{ route('user.orders.invoice', $order) }}" target="_blank" rel="noopener" class="user-action-chip">مشاهده فاکتور</a>
        <a href="{{ route('user.orders.invoice', ['order' => $order, 'format' => 'pdf']) }}" class="user-action-chip">دانلود PDF</a>
    @endif

    @if($order->tracking_code && ! $order->isPresale())
        <a href="{{ route('orders.track', ['code' => $order->order_number, 'phone' => $order->shipping_address['phone'] ?? '']) }}" class="user-action-chip">پیگیری مرسوله</a>
    @endif

    @if($order->status->value !== 'cancelled' && ! $order->isPresale())
        <form method="POST" action="{{ route('user.orders.reorder', $order) }}">
            @csrf
            <button type="submit" class="user-action-chip">خرید مجدد</button>
        </form>
    @endif

    @if($order->canBeCancelledByUser() && ! $order->isPresale())
        <form method="POST" action="{{ route('user.orders.cancel', $order) }}" data-confirm-message="آیا از لغو این سفارش مطمئن هستید؟">
            @csrf
            <button type="submit" class="user-action-chip is-danger">لغو سفارش</button>
        </form>
    @endif
</div>

<div class="mb-8 grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <x-user.order-timeline :order="$order" />
    </div>
    <div class="space-y-4">
        @if($order->tracking_code)
            <div class="user-info-card">
                <h3 class="mb-2 text-sm font-black text-shop-text">کد رهگیری پست</h3>
                <p class="rounded-2xl bg-shop-primary/5 px-4 py-3 text-center font-mono text-lg font-black text-shop-primary" dir="ltr">{{ $order->tracking_code }}</p>
                <p class="mt-2 text-xs text-shop-muted">با این کد می‌توانید وضعیت مرسوله را از سایت پست پیگیری کنید.</p>
            </div>
        @endif
        @if($return = $order->latestReturn())
            <div class="user-info-card">
                <h3 class="mb-3 text-sm font-black text-shop-text">درخواست مرجوعی</h3>
                <x-user.status-badge :status="$return->status" />
                @if($return->is_partial && $return->items->isNotEmpty())
                    <ul class="mt-2 space-y-1 text-sm text-shop-muted">
                        @foreach($return->items as $returnItem)
                            <li>{{ $returnItem->orderItem?->product_name }} × {{ $returnItem->quantity }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-3 text-sm leading-relaxed text-shop-muted">{{ $return->reason }}</p>
                @if($return->admin_note)
                    <p class="mt-3 rounded-2xl bg-shop-background px-3 py-2 text-sm text-shop-text">{{ $return->admin_note }}</p>
                @endif
            </div>
        @elseif($order->canBeReturnedByUser())
            <div class="user-info-card" x-data="{ open: false }">
                <h3 class="mb-2 text-sm font-black text-shop-text">درخواست مرجوعی</h3>
                <p class="mb-4 text-sm leading-relaxed text-shop-muted">اگر پشیمان شده اید دقت داشته باشید با 30 درصد کسری به همراه دارد ، درخواست مرجوعی ثبت کنید تا پشتیبانی بررسی کند.</p>
                <button type="button" @click="open = !open" class="user-action-chip w-full justify-center">ثبت درخواست مرجوعی</button>
                <form x-show="open" x-cloak method="POST" action="{{ route('user.orders.returns.store', $order) }}" class="mt-4 space-y-3">
                    @csrf
                    @if($order->items->count() > 1)
                        <div class="rounded-2xl border border-shop-border/60 p-3 space-y-2">
                            <p class="text-xs font-bold text-shop-text">اقلام مرجوعی (اختیاری — خالی = کل سفارش)</p>
                            @foreach($order->items as $item)
                                <label class="flex items-center justify-between gap-3 text-sm">
                                    <span class="truncate">{{ $item->product_name }}</span>
                                    <input type="number" name="items[{{ $item->id }}]" value="{{ old('items.'.$item->id, 0) }}" min="0" max="{{ $item->quantity }}" class="input-shop w-20 px-2 py-1 text-center text-sm" dir="ltr">
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <textarea name="reason" rows="4" required placeholder="دلیل مرجوعی را به فارسی بنویسید..." class="input-shop w-full px-4 py-3 text-sm">{{ old('reason') }}</textarea>
                    @error('reason')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary w-full !text-sm">ارسال درخواست</button>
                </form>
            </div>
        @endif
                {{-- درخواست تعویض --}}
        @if($exchange = $order->latestExchange())
            <div class="user-info-card">
                <h3 class="mb-3 text-sm font-black text-shop-text">درخواست تعویض</h3>
                <x-user.status-badge :status="$exchange->status" />
                <ul class="mt-2 space-y-1 text-sm text-shop-muted">
                    @foreach($exchange->items ?? [] as $exItem)
                        <li>{{ $exItem['product_name'] ?? '—' }} × {{ to_persian_digits($exItem['quantity'] ?? 1) }}</li>
                    @endforeach
                </ul>
                @if($exchange->admin_note && $exchange->isClosed())
                    <p class="mt-3 rounded-2xl bg-shop-background px-3 py-2 text-sm text-shop-text">{{ $exchange->admin_note }}</p>
                @endif
                <a href="{{ route('user.exchanges.show', $exchange) }}" class="user-action-chip mt-3 w-full justify-center">مشاهده تیکت تعویض</a>
            </div>
        @elseif($order->canBeExchangedByUser())
            <div class="user-info-card" x-data="{ open: false }">
                <h3 class="mb-2 text-sm font-black text-shop-text">درخواست تعویض</h3>
                <p class="mb-2 text-sm leading-relaxed text-shop-muted">اگر کالا مشکل دارد یا مایل به تعویض آن هستید، درخواست تعویض ثبت کنید.</p>
                @if($order->exchangeDeadline())
                    <p class="mb-4 text-xs font-bold text-amber-600">مهلت ثبت درخواست: تا {{ format_jalali($order->exchangeDeadline(), 'Y/m/d') }}</p>
                @endif
                <button type="button" @click="open = !open" class="user-action-chip w-full justify-center">ثبت درخواست تعویض</button>
                <form x-show="open" x-cloak method="POST" action="{{ route('user.orders.exchanges.store', $order) }}" class="mt-4 space-y-3">
                    @csrf
                    <div class="rounded-2xl border border-shop-border/60 p-3 space-y-2">
                        <p class="text-xs font-bold text-shop-text">اقلام تعویض (تعداد صفر یعنی آن قلم انتخاب نشود)</p>
                        @foreach($order->items as $item)
                            <label class="flex items-center justify-between gap-3 text-sm">
                                <span class="truncate">{{ $item->product_name }}</span>
                                <input type="number" name="items[{{ $item->id }}]" value="{{ old('items.'.$item->id, 0) }}" min="0" max="{{ $item->quantity }}" class="input-shop w-20 px-2 py-1 text-center text-sm" dir="ltr">
                            </label>
                        @endforeach
                    </div>
                    @error('items')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary w-full !text-sm">شروع تیکت تعویض</button>
                </form>
            </div>
        @endif
    </div>
</div>

<div class="mb-8 grid gap-6 md:grid-cols-2">
    <div class="user-info-card">
        <h2 class="mb-4 text-base font-black text-shop-text">آدرس ارسال</h2>
        <div class="space-y-1.5 text-sm">
<p class="font-bold">{{ $order->shipping_address['full_name'] ?? $order->shipping_address['name'] ?? '—' }}</p>
<p class="text-shop-muted">{{ ($order->shipping_address['province'] ?? '') }}، {{ ($order->shipping_address['city'] ?? '') }}</p>
<p class="leading-relaxed text-shop-muted">{{ $order->shipping_address['address'] ?? '—' }}</p>
<p class="text-shop-muted">کد پستی: <span dir="ltr">{{ $order->shipping_address['postal_code'] ?? '—' }}</span></p>
<p class="text-shop-muted">تلفن: <span dir="ltr">{{ $order->shipping_address['phone'] ?? '—' }}</span></p>
        </div>
    </div>
    <div class="user-info-card">
        <h2 class="mb-4 text-base font-black text-shop-text">خلاصه مالی</h2>
        
        @if($order->isPresale())
            {{-- پیش‌فروش --}}
            <div class="space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-shop-muted">بیعانه</span><span class="font-bold">{{ format_price($order->subtotal) }}</span></div>
                @if($order->presale_final_total)
                    <div class="flex justify-between"><span class="text-shop-muted">قیمت نهایی</span><span class="font-bold">{{ format_price($order->presale_final_total) }}</span></div>
                @else
                    <div class="flex justify-between"><span class="text-shop-muted">قیمت نهایی</span><span class="font-bold text-amber-600">در انتظار</span></div>
                @endif
                @if($order->presale_penalties_total > 0)
                    <div class="flex justify-between text-rose-600"><span>جریمه</span><span class="font-bold">{{ format_price($order->presale_penalties_total) }}</span></div>
                @endif
                @if($order->presale_total_paid > 0)
                    <div class="flex justify-between text-emerald-600"><span>پرداخت شده</span><span class="font-bold">{{ format_price($order->presale_total_paid) }}</span></div>
                @endif
                @if($order->presale_final_total)
                    <div class="flex justify-between border-t border-shop-border/60 pt-2 text-base">
                        <span class="font-black">مانده</span>
                        <span class="font-black text-shop-primary">
                           {{ format_price(max(0, $order->presale_final_total + $order->presale_penalties_total - $order->subtotal)) }}
                        </span>
                    </div>
                @endif
                @if($order->presale_deadline_at)
                    <p class="mt-2 text-xs text-shop-muted">
                        مهلت تسویه: {{ format_jalali($order->presale_deadline_at, 'Y/m/d') }}
                        @if($order->presale_deadline_at->isPast() && $order->presale_status !== \App\Enums\PresaleStatus::Completed->value)
                            <span class="text-rose-600 font-bold">(به پایان رسیده)</span>
                        @endif
                    </p>
                @endif
            </div>
        @else
            {{-- خرید عادی (کد قبلی بدون تغییر) --}}
            <div class="space-y-3 text-sm">
                <div class="flex justify-between"><span class="text-shop-muted">جمع محصولات</span><span class="font-bold">{{ format_price($order->subtotal) }}</span></div>
                @if($order->discount_amount > 0)
                    <div class="flex justify-between text-emerald-600"><span>تخفیف ({{ $order->coupon_code }})</span><span class="font-bold">-{{ format_price($order->discount_amount) }}</span></div>
                @endif
                <div class="flex justify-between"><span class="text-shop-muted">هزینه ارسال</span><span class="font-bold">{{ format_price($order->shipping_cost) }}</span></div>
                <div class="flex justify-between border-t border-shop-border/60 pt-3 text-base"><span class="font-black">مبلغ قابل پرداخت</span><span class="font-black text-shop-primary">{{ format_price($order->total) }}</span></div>
            </div>
            @if($order->shippingMethod)
                <p class="mt-4 text-sm text-shop-muted">روش ارسال: {{ $order->shippingMethod->name }}</p>
            @endif
            @if($order->payment_ref)
                <p class="mt-1 text-sm text-shop-muted">کد پیگیری پرداخت: <span dir="ltr" class="font-mono">{{ $order->payment_ref }}</span></p>
            @endif
        @endif
    </div>

@if($order->notes)
    <div class="user-info-card mb-8">
        <h2 class="mb-2 text-base font-black text-shop-text">یادداشت شما</h2>
        <p class="text-sm leading-relaxed text-shop-muted">{{ $order->notes }}</p>
    </div>
@endif

<div class="user-section-head">
    <h2 class="user-section-title">اقلام سفارش</h2>
</div>
<div class="user-table-wrap overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>نام محصول</th>
                <th>قیمت واحد</th>
                <th>تعداد</th>
                <th>جمع</th>
                @if($order->status->value === 'delivered')
                    <th></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $item)
                <tr>
                    <td>
                        <x-order-item-name
                            :item="$item"
                            :link="$item->product ? route('products.show', $item->product->slug) : null"
                        />
@php
    $cfData = is_array($item->custom_fields) ? $item->custom_fields : [];
@endphp
@if(!empty($cfData))
<div class="mt-1.5 space-y-0.5 text-xs text-zinc-500">
    @foreach($cfData as $key => $cf)
        @if(is_array($cf))
            <div>
                <span class="font-medium text-zinc-600">{{ $cf['field_label'] ?? $cf['label'] ?? 'فیلد' }}:</span>
                <span>{{ $cf['option_value'] ?? $cf['value'] ?? '-' }}</span>
            </div>
        @else
            <div>
                <span class="font-medium text-zinc-600">{{ is_string($key) ? $key : 'فیلد' }}:</span>
                <span>{{ $cf }}</span>
            </div>
        @endif
    @endforeach
</div>
@endif
                        {{-- ═══ پایان فیلدهای سفارشی ═══ --}}
                    </td>
                                        <td>
                        @if($item->isPresale() && $item->presale_final_price)
                            <div class="text-sm font-bold text-shop-primary">{{ format_price($item->presale_final_price) }}</div>
                            <div class="text-xs text-shop-muted">بیعانه: {{ format_price($item->price) }}</div>
                            @if($item->presale_penalty > 0)
                                <div class="text-xs text-rose-500">جریمه: {{ format_price($item->presale_penalty) }}</div>
                            @endif
                        @else
                            {{ format_price($item->price) }}
                        @endif
                    </td>
                    <td>{{ $item->quantity }}</td>
                    <td class="font-bold text-shop-primary">{{ format_price($item->total) }}</td>
                    @if($order->status->value === 'delivered')
                        <td>
                            @if($item->product_id && auth()->user()->canReviewProduct($item->product_id))
                                <a href="{{ route('products.show', ['slug' => $item->product->slug, 'from' => 'panel']) }}#reviews" class="text-sm font-bold text-shop-primary hover:underline">ثبت نظر</a>
                            @elseif($item->product_id && auth()->user()->hasReviewedProduct($item->product_id))
                                <span class="text-xs text-shop-muted">نظر ثبت شد</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection