
@extends('layouts.admin')

@section('header', 'سفارشات')

@section('content')
@php
    $filterParams = array_filter([
        'search' => request('search'),
        'status' => request('status'),
        'payment_status' => request('payment_status'),
        'order_type' => request('order_type'),
        'needs_action' => request('needs_action'),
        'unread' => request('unread'),
        'date_from' => request('date_from'),
        'date_to' => request('date_to'),
    ], fn ($value) => $value !== null && $value !== '');

    $exportBaseParams = array_diff_key(
        $filterParams,
        array_flip(['date_from', 'date_to'])
    );

    $jalaliMonthStart = \Carbon\Carbon::instance(
        \Hekmatinasser\Verta\Verta::now()->copy()->startMonth()->datetime()
    )->format('Y-m-d');

    $exportPresets = [
        [
            'label' => 'امروز',
            'from' => today()->toDateString(),
            'to' => today()->toDateString(),
        ],
        [
            'label' => '۷ روز اخیر',
            'from' => today()->subDays(6)->toDateString(),
            'to' => today()->toDateString(),
        ],
        [
            'label' => '۳۰ روز اخیر',
            'from' => today()->subDays(29)->toDateString(),
            'to' => today()->toDateString(),
        ],
        [
            'label' => 'ماه جاری',
            'from' => $jalaliMonthStart,
            'to' => today()->toDateString(),
        ],
    ];
@endphp

{{-- آمار سفارشات --}}
<section class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4 sm:gap-4">
    <x-admin.stat-card
        label="کل سفارشات"
        :value="$stats['total']"
        color="violet"
        :href="route('admin.orders.index', $filterParams)"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>'
    />

    <x-admin.stat-card
        label="سفارشات جدید"
        :value="$stats['unread']"
        color="amber"
        :href="route('admin.orders.index', array_merge($filterParams, ['unread' => 1]))"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" /></svg>'
    />

    <x-admin.stat-card
        label="نیاز به اقدام"
        :value="$stats['needs_action']"
        color="rose"
        :href="route('admin.orders.index', array_merge($filterParams, ['needs_action' => 1]))"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>'
    />

    <x-admin.stat-card
        label="سفارش امروز"
        :value="$stats['today']"
        color="blue"
        :href="route('admin.orders.index', array_merge($filterParams, [
            'date_from' => today()->toDateString(),
            'date_to' => today()->toDateString(),
        ])"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>'
    />
</section>

{{-- سربرگ و ابزارهای صفحه --}}
<section class="admin-page-header mb-5">
    <div class="mb-5 flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.orders.create') }}"
               class="admin-btn-primary inline-flex items-center justify-center gap-2 text-sm">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                ثبت سفارش دستی
            </a>

            <button type="button"
                    id="export-excel-button"
                    class="admin-btn-secondary inline-flex items-center justify-center gap-2 text-sm">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4M4 20h16"/>
                </svg>
                خروجی اکسل
            </button>
        </div>

        @if($stats['unread'] > 0)
            <form method="POST"
                  action="{{ route('admin.orders.mark-all-read') }}"
                  class="w-full xl:w-auto">
                @csrf
                @method('PATCH')

                <button type="submit"
                        class="admin-btn-secondary inline-flex w-full items-center justify-center gap-2 text-sm xl:w-auto">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    علامت‌گذاری همه به‌عنوان خوانده‌شده
                </button>
            </form>
        @endif
    </div>

    {{-- جستجو --}}
    <div class="mb-4">
        <x-admin.search-form placeholder="جستجو در شماره سفارش، رهگیری، نام، ایمیل یا موبایل...">
            @foreach(['status', 'payment_status', 'order_type'] as $field)
                @if(request($field))
                    <input type="hidden" name="{{ $field }}" value="{{ request($field) }}">
                @endif
            @endforeach

            @foreach(['needs_action', 'unread'] as $field)
                @if(request($field))
                    <input type="hidden" name="{{ $field }}" value="1">
                @endif
            @endforeach

            @foreach(['date_from', 'date_to'] as $field)
                @if(request($field))
                    <input type="hidden" name="{{ $field }}" value="{{ request($field) }}">
                @endif
            @endforeach
        </x-admin.search-form>
    </div>

    {{-- فیلترهای اصلی --}}
    <form method="GET" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[repeat(3,minmax(0,1fr))_auto] xl:items-end">
        @foreach(['search', 'date_from', 'date_to'] as $field)
            @if(request($field))
                <input type="hidden" name="{{ $field }}" value="{{ request($field) }}">
            @endif
        @endforeach

        @foreach(['needs_action', 'unread'] as $field)
            @if(request($field))
                <input type="hidden" name="{{ $field }}" value="1">
            @endif
        @endforeach

        <div class="min-w-0">
            <label class="admin-field-label mb-1.5 block text-xs" for="order-status-filter">
                وضعیت سفارش
            </label>
            <select id="order-status-filter"
                    name="status"
                    class="admin-select w-full"
                    data-auto-submit>
                <option value="">همه وضعیت‌ها</option>
                @foreach(\App\Enums\OrderStatus::cases() as $status)
                    <option value="{{ $status->value }}"
                        @selected(request('status') === $status->value)>
                        {{ $status->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="min-w-0">
            <label class="admin-field-label mb-1.5 block text-xs" for="payment-status-filter">
                وضعیت پرداخت
            </label>
            <select id="payment-status-filter"
                    name="payment_status"
                    class="admin-select w-full"
                    data-auto-submit>
                <option value="">همه پرداخت‌ها</option>
                @foreach(\App\Enums\PaymentStatus::cases() as $paymentStatus)
                    <option value="{{ $paymentStatus->value }}"
                        @selected(request('payment_status') === $paymentStatus->value)>
                        {{ $paymentStatus->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="min-w-0">
            <label class="admin-field-label mb-1.5 block text-xs" for="order-type-filter">
                نوع سفارش
            </label>
            <select id="order-type-filter"
                    name="order_type"
                    class="admin-select w-full"
                    data-auto-submit>
                <option value="">همه نوع سفارش</option>
                <option value="normal" @selected(request('order_type') === 'normal')>
                    عادی
                </option>
                <option value="presale" @selected(request('order_type') === 'presale')>
                    پیش‌فروش
                </option>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(request('unread'))
                <a href="{{ route('admin.orders.index', $filterParams) }}"
                   class="admin-btn-secondary flex-1 whitespace-nowrap text-center text-sm">
                    همه سفارشات
                </a>
            @else
                <a href="{{ route('admin.orders.index', array_merge($filterParams, ['unread' => 1])) }}"
                   class="admin-btn-primary relative flex-1 whitespace-nowrap text-center text-sm">
                    سفارشات جدید

                    @if($stats['unread'] > 0)
                        <span class="absolute -start-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white">
                            {{ $stats['unread'] > 99 ? '99+' : $stats['unread'] }}
                        </span>
                    @endif
                </a>
            @endif
        </div>
    </form>
</section>

{{-- فیلتر بازه تاریخ --}}
<section class="mb-5 rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm sm:p-5">
    <div class="mb-4 flex items-center gap-2">
        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
        </span>
        <div>
            <h3 class="text-sm font-bold text-zinc-800">فیلتر بر اساس تاریخ</h3>
            <p class="mt-0.5 text-xs text-zinc-400">محدوده زمانی سفارش‌های موردنظر را انتخاب کنید.</p>
        </div>
    </div>

    <form method="GET" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto_auto] xl:items-end">
        @foreach(['search', 'status', 'payment_status', 'order_type'] as $field)
            @if(request($field))
                <input type="hidden" name="{{ $field }}" value="{{ request($field) }}">
            @endif
        @endforeach

        @foreach(['needs_action', 'unread'] as $field)
            @if(request($field))
                <input type="hidden" name="{{ $field }}" value="1">
            @endif
        @endforeach

        <div class="min-w-0">
            <label for="orders-date-from" class="admin-field-label mb-1.5 block text-xs">
                از تاریخ
            </label>
            <input id="orders-date-from"
                   type="text"
                   name="date_from"
                   value="{{ request('date_from') ? format_jalali(request('date_from'), 'Y/m/d', false) : '' }}"
                   data-jalali-date
                   class="admin-input w-full text-sm"
                   dir="ltr"
                   placeholder="۱۴۰۴/۰۱/۰۱"
                   autocomplete="off">
        </div>

        <div class="min-w-0">
            <label for="orders-date-to" class="admin-field-label mb-1.5 block text-xs">
                تا تاریخ
            </label>
            <input id="orders-date-to"
                   type="text"
                   name="date_to"
                   value="{{ request('date_to') ? format_jalali(request('date_to'), 'Y/m/d', false) : '' }}"
                   data-jalali-date
                   class="admin-input w-full text-sm"
                   dir="ltr"
                   placeholder="۱۴۰۴/۱۲/۲۹"
                   autocomplete="off">
        </div>

        <button type="submit"
                class="admin-btn-primary inline-flex items-center justify-center gap-2 text-sm">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M7 12h10m-7 6h4"/>
            </svg>
            اعمال بازه
        </button>

        @if(request('date_from') || request('date_to'))
            <a href="{{ route('admin.orders.index', array_diff_key($filterParams, array_flip(['date_from', 'date_to']))) }}"
               class="admin-btn-secondary inline-flex items-center justify-center gap-2 text-sm">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
                حذف بازه
            </a>
        @endif
    </form>
</section>

{{-- اعلان فیلترهای فعال --}}
@if(request('needs_action'))
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <div class="flex items-center gap-2">
            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span>نمایش سفارش‌های پرداخت‌شده که هنوز ارسال نشده‌اند.</span>
        </div>
        <a href="{{ route('admin.orders.index', array_diff_key($filterParams, ['needs_action' => true])) }}"
           class="font-bold underline underline-offset-4">
            نمایش همه
        </a>
    </div>
@endif

@if(request('unread'))
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <div class="flex items-center gap-2">
            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5"/>
            </svg>
            <span class="font-semibold">فقط سفارشات جدید نمایش داده می‌شود.</span>
        </div>
        <a href="{{ route('admin.orders.index', array_diff_key($filterParams, ['unread' => true])) }}"
           class="font-bold underline underline-offset-4">
            نمایش همه سفارشات
        </a>
    </div>
@endif

{{-- جدول سفارشات --}}
<section class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-4 py-4 sm:px-5">
        <div>
            <h2 class="text-sm font-extrabold text-zinc-800">فهرست سفارشات</h2>
            <p class="mt-1 text-xs text-zinc-400">
                مدیریت و پیگیری سفارش‌های ثبت‌شده در فروشگاه
            </p>
        </div>

        <span class="rounded-lg bg-zinc-100 px-3 py-1.5 text-xs font-bold text-zinc-600">
            {{ number_format($orders->total()) }} سفارش
        </span>
    </div>

    <div class="admin-table-wrap orders-table-scroll">
        <table class="admin-table orders-table min-w-[850px] w-full">
            <thead>
                <tr>
                    <th>شماره سفارش</th>
                    <th>مشتری</th>
                    <th>مبلغ</th>
                    <th>وضعیت سفارش</th>
                    <th>وضعیت پرداخت</th>
                    <th>تاریخ ثبت</th>
                    <th class="text-center">عملیات</th>
                </tr>
            </thead>

            <tbody>
                @forelse($orders as $order)
                    <tr @class([
                        'bg-amber-50/40' => $order->isUnreadByAdmin(),
                    ])>
                        {{-- شماره سفارش --}}
                        <td>
                            <div class="flex flex-col items-start gap-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('admin.orders.show', $order) }}"
                                       class="font-extrabold text-indigo-600 transition hover:text-indigo-800"
                                       dir="ltr">
                                        {{ $order->order_number }}
                                    </a>

                                    @if($order->isUnreadByAdmin())
                                        <span class="admin-badge-warning whitespace-nowrap text-[10px]">
                                            جدید
                                        </span>
                                    @endif
                                </div>

                                @if($order->tracking_code)
                                    <span class="text-[11px] text-zinc-400" dir="ltr">
                                        کد رهگیری: {{ $order->tracking_code }}
                                    </span>
                                @endif
                            </div>
                        </td>

                        {{-- اطلاعات مشتری --}}
                        <td>
                            <a href="{{ route('admin.users.show', $order->user) }}"
                               class="group flex min-w-0 items-center gap-2.5"
                               title="مشاهده اطلاعات مشتری">

                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-indigo-100 bg-indigo-50 text-sm font-extrabold text-indigo-600 transition group-hover:border-indigo-200 group-hover:bg-indigo-100">
                                    {{ mb_substr($order->user->name ?? '؟', 0, 1) }}
                                </span>

                                <div class="min-w-0">
                                    <p class="max-w-[180px] truncate text-sm font-bold text-zinc-800 transition group-hover:text-indigo-600">
                                        {{ $order->user->name ?? 'کاربر حذف‌شده' }}
                                    </p>

                                    @if($order->user?->email)
                                        <p class="mt-1 max-w-[180px] truncate text-[11px] text-zinc-400" dir="ltr">
                                            {{ $order->user->email }}
                                        </p>
                                    @endif

                                    @if($order->user?->phone)
                                        <p class="mt-1 text-[11px] text-zinc-400" dir="ltr">
                                            {{ $order->user->phone }}
                                        </p>
                                    @endif
                                </div>
                            </a>
                        </td>

                        {{-- مبلغ --}}
                        <td>
                            <span class="whitespace-nowrap text-sm font-extrabold text-zinc-800">
                                {{ format_price($order->total) }}
                            </span>
                        </td>

                        {{-- وضعیت سفارش --}}
                        <td class="whitespace-nowrap">
                            <x-admin.status-badge :status="$order->status"/>
                        </td>

                        {{-- وضعیت پرداخت --}}
                        <td class="whitespace-nowrap">
                            <x-admin.status-badge :status="$order->payment_status"/>
                        </td>

                        {{-- تاریخ --}}
                        <td>
                            <span class="whitespace-nowrap text-xs font-medium text-zinc-500">
                                {{ format_jalali($order->created_at) }}
                            </span>
                        </td>

                        {{-- عملیات --}}
                        <td>
                            <div class="flex justify-center">
                                <x-admin.table-actions>
                                    <x-admin.table-action
                                        type="view"
                                        :href="route('admin.orders.show', $order)"
                                        title="جزئیات سفارش"
                                    />

                                    @if($order->user)
                                        <x-admin.table-action
                                            type="user"
                                            :href="route('admin.users.show', $order->user)"
                                            title="پروفایل مشتری"
                                        />
                                    @endif
                                </x-admin.table-actions>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="!py-16 text-center">
                            <div class="mx-auto flex max-w-xs flex-col items-center">
                                <span class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                                    </svg>
                                </span>

                                <p class="text-sm font-bold text-zinc-700">
                                    سفارشی یافت نشد
                                </p>
                                <p class="mt-1 text-xs leading-6 text-zinc-400">
                                    با تغییر فیلترها یا عبارت جستجو دوباره تلاش کنید.
                                </p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($orders->hasPages())
        <div class="border-t border-zinc-100 p-3 sm:p-5">
            <x-admin.pagination
                :paginator="$orders"
                class="rounded-xl border border-zinc-200/80 bg-white px-3 py-3 sm:px-5"
            />
        </div>
    @endif
</section>

{{-- مودال خروجی اکسل --}}
<div id="export-modal"
     class="export-modal-overlay hidden"
     role="dialog"
     aria-modal="true"
     aria-labelledby="export-modal-title">

    <div class="export-modal-box">
        <div class="export-modal-head">
            <div>
                <span class="mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4M4 20h16"/>
                    </svg>
                </span>
                <h3 id="export-modal-title">خروجی اکسل سفارشات</h3>
                <p class="mt-1 text-xs text-zinc-400">دریافت گزارش سفارش‌ها در قالب فایل اکسل</p>
            </div>

            <button type="button"
                    data-close-export-modal
                    class="export-modal-close"
                    aria-label="بستن">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <p class="export-modal-desc">
            فیلترهای فعلی صفحه مانند وضعیت سفارش، نوع سفارش و جستجو روی خروجی اعمال می‌شوند.
            در صورت انتخاب نکردن بازه، همه سفارشات مطابق فیلترهای فعلی دریافت می‌شوند.
        </p>

        <div class="mb-5">
            <p class="mb-2 text-xs font-bold text-zinc-600">انتخاب سریع بازه زمانی</p>

            <div class="export-modal-presets">
                @foreach($exportPresets as $preset)
                    <a href="{{ route('admin.orders.export', array_merge($exportBaseParams, [
                        'date_from' => $preset['from'],
                        'date_to' => $preset['to'],
                    ])) }}"
                       class="export-preset-link">
                        {{ $preset['label'] }}
                    </a>
                @endforeach

                <a href="{{ route('admin.orders.export', $exportBaseParams) }}"
                   class="export-preset-link export-preset-all">
                    همه سفارشات
                </a>
            </div>
        </div>

        <div class="export-modal-divider">
            <span>یا انتخاب بازه دلخواه</span>
        </div>

        <form method="GET" action="{{ route('admin.orders.export') }}">
            @foreach($exportBaseParams as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach

            <div class="export-modal-dates">
                <div>
                    <label for="export-date-from" class="admin-field-label mb-1.5 block text-xs">
                        از تاریخ
                    </label>
                    <input id="export-date-from"
                           type="text"
                           name="date_from"
                           value="{{ request('date_from') ? format_jalali(request('date_from'), 'Y/m/d', false) : '' }}"
                           data-jalali-date
                           class="admin-input w-full text-sm"
                           dir="ltr"
                           placeholder="۱۴۰۴/۰۹/۰۱"
                           autocomplete="off">
                </div>

                <div>
                    <label for="export-date-to" class="admin-field-label mb-1.5 block text-xs">
                        تا تاریخ
                    </label>
                    <input id="export-date-to"
                           type="text"
                           name="date_to"
                           value="{{ request('date_to') ? format_jalali(request('date_to'), 'Y/m/d', false) : '' }}"
                           data-jalali-date
                           class="admin-input w-full text-sm"
                           dir="ltr"
                           placeholder="۱۴۰۴/۰۹/۳۰"
                           autocomplete="off">
                </div>
            </div>

            <div class="export-modal-actions">
                <button type="submit"
                        class="admin-btn-primary export-modal-submit text-sm">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4M4 20h16"/>
                    </svg>
                    دانلود فایل اکسل
                </button>

                <button type="button"
                        data-close-export-modal
                        class="admin-btn-secondary text-sm">
                    انصراف
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
    /* Orders table */
    .orders-table-scroll {
        width: 100%;
        overflow-x: auto;
        overscroll-behavior-x: contain;
        -webkit-overflow-scrolling: touch;
    }

    .orders-table {
        border-collapse: separate;
        border-spacing: 0;
    }

    .orders-table thead th {
        white-space: nowrap;
    }

    .orders-table tbody tr {
        transition: background-color .18s ease;
    }

    .orders-table tbody tr:hover {
        background-color: rgba(99, 102, 241, .035);
    }

    .orders-table tbody td {
        vertical-align: middle;
    }

    /* Export modal */
    .export-modal-overlay {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow-y: auto;
        padding: 1rem;
        background: rgba(15, 23, 42, .58);
        backdrop-filter: blur(5px);
        -webkit-backdrop-filter: blur(5px);
    }

    .export-modal-overlay.hidden {
        display: none;
    }

    .export-modal-box {
        width: 100%;
        max-width: 460px;
        max-height: calc(100dvh - 2rem);
        overflow-y: auto;
        padding: 1.35rem;
        border: 1px solid #e4e4e7;
        border-radius: 22px;
        background: #fff;
        box-shadow: 0 25px 80px rgba(15, 23, 42, .24);
        animation: export-modal-in .22s ease-out;
    }

    @keyframes export-modal-in {
        from {
            opacity: 0;
            transform: translateY(12px) scale(.985);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    .export-modal-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .export-modal-head h3 {
        font-size: .95rem;
        font-weight: 900;
        color: #18181b;
    }

    .export-modal-close {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        padding: .45rem;
        border-radius: 10px;
        color: #a1a1aa;
        background: #f4f4f5;
        transition: all .15s ease;
    }

    .export-modal-close:hover {
        color: #dc2626;
        background: #fef2f2;
    }

    .export-modal-desc {
        margin-bottom: 1.1rem;
        color: #71717a;
        font-size: .75rem;
        line-height: 1.9;
    }

    .export-modal-presets {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
    }

    .export-preset-link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 34px;
        padding: .4rem .85rem;
        border: 1px solid #d1fae5;
        border-radius: 999px;
        color: #047857;
        background: #ecfdf5;
        font-size: .73rem;
        font-weight: 700;
        white-space: nowrap;
        transition: all .18s ease;
    }

    .export-preset-link:hover {
        border-color: #059669;
        color: #fff;
        background: #059669;
        transform: translateY(-1px);
    }

    .export-preset-all {
        border-color: #e4e4e7;
        color: #52525b;
        background: #fafafa;
    }

    .export-preset-all:hover {
        border-color: #52525b;
        color: #fff;
        background: #52525b;
    }

    .export-modal-divider {
        display: flex;
        align-items: center;
        gap: .75rem;
        margin: 1.25rem 0;
        color: #a1a1aa;
        font-size: .7rem;
        font-weight: 600;
        white-space: nowrap;
    }

    .export-modal-divider::before,
    .export-modal-divider::after {
        content: '';
        flex: 1;
        height: 1px;
        background: #e4e4e7;
    }

    .export-modal-dates {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .75rem;
        margin-bottom: 1.25rem;
    }

    .export-modal-actions {
        display: flex;
        gap: .6rem;
    }

    .export-modal-submit {
        display: inline-flex;
        flex: 1;
        align-items: center;
        justify-content: center;
        gap: .5rem;
    }

    @media (max-width: 480px) {
        .export-modal-box {
            padding: 1.1rem;
            border-radius: 18px;
        }

        .export-modal-dates {
            grid-template-columns: minmax(0, 1fr);
        }

        .export-modal-actions {
            flex-direction: column;
        }

        .export-modal-actions > * {
            width: 100%;
            justify-content: center;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .export-modal-box {
            animation: none;
        }

        .orders-table tbody tr,
        .export-preset-link {
            transition: none;
        }
    }
</style>
@endpush

@push('scripts')
<script>
(function () {
    'use strict';

    const modal = document.getElementById('export-modal');
    const openButton = document.getElementById('export-excel-button');

    if (!modal || !openButton) return;

    let previousFocus = null;

    const openModal = () => {
        previousFocus = document.activeElement;
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        const closeButton = modal.querySelector('[data-close-export-modal]');

        if (closeButton) {
            closeButton.focus();
        }
    };

    const closeModal = () => {
        modal.classList.add('hidden');
        document.body.style.overflow = '';

        if (previousFocus && typeof previousFocus.focus === 'function') {
            previousFocus.focus();
        }
    };

    openButton.addEventListener('click', openModal);

    modal.querySelectorAll('[data-close-export-modal]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
})();
</script>
@endpush
