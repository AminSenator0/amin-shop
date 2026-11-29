@extends('layouts.user')

@section('title', 'پست اضافی — '.$order->order_number)

@section('content')
@php
    $currency = \App\Support\StoreSettings::get('currency', 'تومان');
    $totalReadyQty = max(1, (int) $readyItems->sum('quantity'));

    // هزینه هر روش برای هر تعداد ممکن — تا قیمت زنده بدون درخواست اضافه نمایش داده شود
    $methodCosts = $shippingMethods->mapWithKeys(function ($method) use ($totalReadyQty) {
        $costs = [];
        for ($c = 1; $c <= $totalReadyQty; $c++) {
            $costs[$c] = $method->calculateCost(0, $c);
        }
        return [$method->id => $costs];
    });

    $itemQuantities = $readyItems->mapWithKeys(fn ($item) => [$item->id => (int) $item->quantity]);
    $walletBalance = (int) ($wallet->balance ?? 0);
@endphp

<div class="mx-auto w-full max-w-5xl space-y-5 sm:space-y-7">

    {{-- Page header --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-black tracking-tight text-gray-800 sm:text-2xl">
                پست اضافی
            </h1>
            <p class="mt-1 text-sm text-shop-muted">
                کتاب‌های آماده عرضه سفارش <span class="font-bold text-gray-700">{{ $order->order_number }}</span> را انتخاب کن تا زودتر برایت ارسال شوند.
            </p>
        </div>

        <a href="{{ route('user.presale-orders.show', $order) }}"
           class="inline-flex w-fit items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-bold text-gray-600 transition hover:border-shop-primary hover:text-shop-primary">
            <span>بازگشت به سفارش</span>
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
            </svg>
        </a>
    </div>

    @if(session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form
        method="POST"
        action="{{ route('user.presale-orders.extra-shipping.store', $order) }}"
        class="space-y-5 sm:space-y-6"
        x-data="{
            selected: [],
            shippingId: null,
            paymentMethod: 'online',
            itemQuantities: {{ Js::from($itemQuantities) }},
            methodCosts: {{ Js::from($methodCosts) }},
            walletBalance: {{ $walletBalance }},
            get itemsCount() {
                return this.selected.reduce((sum, id) => sum + (Number(this.itemQuantities[id]) || 0), 0);
            },
            get shippingCost() {
                if (!this.shippingId || this.itemsCount < 1) return null;
                const costs = this.methodCosts[this.shippingId];
                return costs ? Number(costs[this.itemsCount] ?? 0) : null;
            },
            get canSubmit() {
                return this.selected.length > 0 && this.shippingId !== null && this.shippingCost !== null && this.shippingCost > 0;
            },
            get walletInsufficient() {
                return this.paymentMethod === 'wallet' && this.shippingCost !== null && this.walletBalance < this.shippingCost;
            },
            fmt(n) { return new Intl.NumberFormat('fa-IR').format(Math.round(n || 0)); },
            methodCost(methodId) {
                if (this.itemsCount < 1) return null;
                const costs = this.methodCosts[methodId];
                return costs ? Number(costs[this.itemsCount] ?? 0) : null;
            }
        }"
    >
        @csrf

        {{-- انتخاب کتاب‌ها --}}
        <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
            <div class="mb-4">
                <h2 class="font-black text-gray-800">کتاب‌های آماده ارسال</h2>
                <p class="mt-1 text-xs text-shop-muted sm:text-sm">
                    فقط کتاب‌هایی که وضعیت چاپشان «آماده عرضه» شده اینجا دیده می‌شوند؛ بقیه بعد از آماده شدن به این لیست اضافه می‌شوند.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach($readyItems as $item)
                    <label
                        class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-gray-200 p-3 transition hover:border-teal-400"
                        :class="selected.includes('{{ $item->id }}') && '!border-teal-500 !bg-teal-50/40'"
                    >
                        <input
                            type="checkbox"
                            name="order_item_ids[]"
                            value="{{ $item->id }}"
                            x-model="selected"
                            class="h-4 w-4 shrink-0 accent-teal-600"
                        >
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold text-gray-800">{{ $item->product_name }}</p>
                            <p class="mt-0.5 text-xs text-shop-muted">تعداد: {{ $item->quantity }}</p>
                        </div>
                        <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-emerald-200/60">
                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                            </svg>
                            آماده عرضه
                        </span>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- روش ارسال --}}
        <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
            <div class="mb-4">
                <h2 class="font-black text-gray-800">روش ارسال</h2>
                <p class="mt-1 text-xs text-shop-muted sm:text-sm">
                    هزینه بر اساس تعداد کتاب‌های انتخابی محاسبه می‌شود.
                </p>
            </div>

            @if($shippingMethods->isEmpty())
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                    در حال حاضر هیچ روش ارسال فعالی تعریف نشده است؛ لطفاً با پشتیبانی در تماس باشید.
                </div>
            @else
                <div class="space-y-3">
                    @foreach($shippingMethods as $method)
                        <label
                            class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl border-2 border-gray-200 p-4 transition hover:border-teal-400"
                            :class="shippingId == '{{ $method->id }}' && '!border-teal-500 !bg-teal-50/50'"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <input
                                    type="radio"
                                    name="shipping_method_id"
                                    value="{{ $method->id }}"
                                    x-model="shippingId"
                                    class="shrink-0 accent-teal-600"
                                >
                                <div class="min-w-0">
                                    <p class="font-bold text-gray-800">{{ $method->name }}</p>
                                    @if($method->description)
                                        <p class="mt-0.5 text-sm text-shop-muted">{{ $method->description }}</p>
                                    @endif
                                </div>
                            </div>
                            <span
                                class="shrink-0 text-sm font-bold text-gray-700"
                                x-show="itemsCount > 0"
                                x-text="methodCost('{{ $method->id }}') !== null ? fmt(methodCost('{{ $method->id }}')) + ' {{ $currency }}' : '—'"
                                x-cloak
                            ></span>
                            <span class="shrink-0 text-xs text-gray-400" x-show="itemsCount === 0">اول کتاب‌ها را انتخاب کنید</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- روش پرداخت + جمع‌بندی --}}
        <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
            <h2 class="mb-4 font-black text-gray-800">پرداخت هزینه پست</h2>

            <div class="grid gap-3 sm:grid-cols-2">
                <label
                    class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-gray-200 p-4 transition hover:border-teal-400"
                    :class="paymentMethod === 'online' && '!border-teal-500 !bg-teal-50/50'"
                >
                    <input type="radio" name="payment_method" value="online" x-model="paymentMethod" class="accent-teal-600">
                    <div>
                        <p class="text-sm font-bold text-gray-800">پرداخت آنلاین</p>
                        <p class="mt-0.5 text-xs text-shop-muted">درگاه امن زرین‌پال</p>
                    </div>
                </label>

                <label
                    class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-gray-200 p-4 transition hover:border-teal-400"
                    :class="paymentMethod === 'wallet' && '!border-teal-500 !bg-teal-50/50'"
                >
                    <input type="radio" name="payment_method" value="wallet" x-model="paymentMethod" class="accent-teal-600">
                    <div>
                        <p class="text-sm font-bold text-gray-800">کیف پول</p>
                        <p class="mt-0.5 text-xs text-shop-muted">موجودی: {{ format_price($walletBalance) }}</p>
                    </div>
                </label>
            </div>

            <p
                class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700"
                x-show="walletInsufficient"
                x-cloak
            >موجودی کیف پول شما برای این پرداخت کافی نیست.</p>

            <div class="mt-5 flex flex-col gap-3 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1 text-sm">
                    <p class="text-shop-muted">
                        تعداد اقلام انتخابی:
                        <span class="font-bold text-gray-800" x-text="fmt(itemsCount)">۰</span>
                    </p>
                    <p class="text-shop-muted">
                        هزینه پست اضافی:
                        <span class="text-base font-black text-shop-primary" x-text="shippingCost !== null ? fmt(shippingCost) + ' {{ $currency }}' : '—'"></span>
                    </p>
                </div>

                <button
                    type="submit"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-shop-primary px-6 py-3 text-sm font-bold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="!canSubmit || walletInsufficient"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12"/>
                    </svg>
                    <span>پرداخت و ثبت پست اضافی</span>
                </button>
            </div>
        </section>
    </form>

    {{-- پست‌های اضافی قبلی همین سفارش --}}
    @if($previousShippings->isNotEmpty())
        <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
            <h2 class="mb-4 font-black text-gray-800">پست‌های اضافی ثبت‌شده</h2>
            <div class="space-y-3">
                @foreach($previousShippings as $prev)
                    <div class="rounded-xl bg-gray-50/80 p-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-bold text-gray-800">{{ format_price($prev->amount) }}</span>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold
                                {{ $prev->isShipped() ? 'bg-blue-50 text-blue-700 ring-1 ring-blue-200/60' : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/60' }}">
                                {{ $prev->statusLabel() }}
                            </span>
                        </div>
                        <ul class="mt-2 space-y-1 text-xs text-shop-muted">
                            @foreach($prev->items ?? [] as $prevItem)
                                <li>{{ $prevItem['product_name'] ?? '—' }} (تعداد: {{ $prevItem['quantity'] ?? 1 }})</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection