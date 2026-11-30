@extends('layouts.admin')

@section('title', 'نمودار بازدیدها')
@section('header', 'آمار بازدیدها')

@push('scripts')
    @vite('resources/js/admin-analytics-visits.js')
@endpush

@section('content')
    @php
        $presets = [
            'today' => 'روزانه',
            'week'  => 'هفته‌ای',
            '15'    => '۱۵ روزه',
            '30'    => '۳۰ روزه',
            'all'   => 'از ابتدا',
        ];
    @endphp

    <div dir="rtl" class="space-y-6">

        {{-- ─── سربرگ صفحه ─────────────────────────────────── --}}
        <div class="relative overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-sm sm:p-6">
            <div class="pointer-events-none absolute -left-12 -top-16 h-48 w-48 rounded-full bg-indigo-100/50 blur-3xl"></div>

            <div class="relative flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div>
                    <div class="mb-3 inline-flex items-center gap-2 rounded-full border border-indigo-100 bg-indigo-50 px-3 py-1.5">
                        <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
                        <span class="text-xs font-bold text-indigo-700">
                            مرکز تحلیل و آمار
                        </span>
                    </div>

                    <h1 class="text-xl font-black tracking-tight text-zinc-900 sm:text-2xl">
                        آمار بازدیدها
                    </h1>

                    <p class="mt-2 max-w-2xl text-sm leading-6 text-zinc-500">
                        نمایی از بازدید صفحات، کاربران یکتا و رفتار مرور کاربران در فروشگاه شما.
                    </p>
                </div>

                <div class="flex w-fit items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3">
                    <svg class="h-5 w-5 text-indigo-500"
                         fill="none"
                         viewBox="0 0 24 24"
                         stroke="currentColor"
                         stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M3 3v18h18M7 14l4-4 4 4 6-7"/>
                    </svg>

                    <div>
                        <p class="text-xs font-bold text-zinc-700">
                            گزارش بازدیدها
                        </p>
                        <p class="mt-0.5 text-[11px] text-zinc-400">
                            اطلاعات {{ $rangeTitle }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        {{-- ─── تب‌های آمار ─────────────────────────────────── --}}
        @include('admin.analytics._tabs')

        {{-- ─── فیلتر بازه زمانی ─────────────────────────────── --}}
        <div class="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="ml-1 text-xs font-bold text-zinc-500">بازه گزارش:</span>

                @foreach($presets as $key => $label)
                    <a href="{{ route('admin.analytics.visits', ['range' => $key]) }}"
                       class="rounded-xl border px-4 py-2 text-xs font-bold transition
                       {{ $rangeKey === $key
                            ? 'border-indigo-500 bg-indigo-50 text-indigo-700 ring-2 ring-indigo-500/10'
                            : 'border-zinc-200 bg-white text-zinc-600 hover:border-indigo-300 hover:bg-indigo-50/50' }}">
                        {{ $label }}
                    </a>
                @endforeach

                <span class="rounded-xl border px-4 py-2 text-xs font-bold transition
                       {{ $rangeKey === 'custom'
                            ? 'border-indigo-500 bg-indigo-50 text-indigo-700 ring-2 ring-indigo-500/10'
                            : 'border-dashed border-zinc-300 bg-white text-zinc-500' }}">
                    تاریخ شمسی
                </span>
            </div>

            {{-- فرم تاریخ شمسی سفارشی — همیشه نمایش داده می‌شود (شفافیت کامل) --}}
            <form method="GET" action="{{ route('admin.analytics.visits') }}"
                  class="mt-3 flex flex-wrap items-end gap-3 border-t border-dashed border-zinc-200 pt-4">
                <input type="hidden" name="range" value="custom">

                <div>
                    <label class="mb-1 block text-[11px] font-bold text-zinc-500">از تاریخ (شمسی)</label>
                    <input type="text" name="from" value="{{ request('from') }}"
                           placeholder="1403/07/01"
                           dir="ltr"
                           class="admin-input w-36 text-center text-sm">
                </div>

                <div>
                    <label class="mb-1 block text-[11px] font-bold text-zinc-500">تا تاریخ (شمسی)</label>
                    <input type="text" name="to" value="{{ request('to') }}"
                           placeholder="1403/07/30"
                           dir="ltr"
                           class="admin-input w-36 text-center text-sm">
                </div>

                <button type="submit" class="admin-btn-primary text-xs">اعمال بازه</button>

                @if($rangeKey === 'custom')
                    <span class="text-xs font-bold text-indigo-600">✓ بازه فعال: {{ $rangeTitle }}</span>
                @else
                    <span class="text-xs text-zinc-400">فرمت: 1403/07/01 — خالی بماند: تا امروز</span>
                @endif
            </form>
        </div>

        {{-- ─── کارت‌های خلاصه ─────────────────────────────── --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
                                <x-admin.stat-card
                label="کاربران آنلاین"
                :value="$onlineCount"
                color="rose"
                subtext="افرادی که همین حالا در سایت هستند"
                icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.288 15.038a5.25 5.25 0 017.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 011.06 0z" /></svg>'
            />
            <x-admin.stat-card
                label="مجموع بازدید صفحه"
                :value="$summary['page_views_total']"
                color="emerald"
                :subtext="'مجموع بازدید همه صفحات در '.$rangeTitle"
                icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>'
            />

            <x-admin.stat-card
                label="مجموع بازدید یکتا"
                :value="$summary['uniques_total']"
                color="blue"
                subtext="کاربران یکتا بر اساس IP و مرورگر"
                icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" /></svg>'
            />

            <x-admin.stat-card
                label="میانگین بازدید صفحه روزانه"
                :value="$summary['avg_page_views']"
                color="violet"
                :subtext="'میانگین روزانه در '.$rangeTitle"
                icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25c-.621 0-1.125-.504-1.125-1.125V4.125z" /></svg>'
            />

            <x-admin.stat-card
                label="میانگین بازدید یکتا روزانه"
                :value="$summary['avg_uniques']"
                color="amber"
                :subtext="'میانگین روزانه در '.$rangeTitle"
                icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75" /></svg>'
            />

        </div>


        {{-- ─── نمودارهای خطی ──────────────────────────────── --}}
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">

            {{-- Page views --}}
            <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 14l4-4 4 4 6-7"/>
                            </svg>
                        </div>

                        <div>
                            <h2 class="text-sm font-extrabold text-zinc-800">
                                بازدید صفحه
                            </h2>
                            <p class="mt-1 text-xs text-zinc-500">
                                روند بازدید همه صفحات
                            </p>
                        </div>
                    </div>

                    <span class="rounded-full border border-emerald-100 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700">
                        {{ $rangeTitle }}
                    </span>
                </div>

                <div class="p-4 sm:p-6">
                    <div class="h-64 sm:h-72">
                        <canvas
                            id="pageViewsChart"
                            role="img"
                            aria-label="نمودار بازدید صفحه"
                            data-chart="{{ json_encode([
                                'labels' => $pageViews->pluck('label'),
                                'values' => $pageViews->pluck('value'),
                            ]) }}">
                        </canvas>
                    </div>
                </div>

                <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3">
                    <p class="flex items-center gap-2 text-xs text-zinc-500">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        مجموع بازدیدهای ثبت‌شده در هر روز
                    </p>
                </div>
            </div>


            {{-- Unique visitors --}}
            <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2m16 0v-2a4 4 0 00-3-3.87M14 3.13a4 4 0 010 7.75M14 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                            </svg>
                        </div>

                        <div>
                            <h2 class="text-sm font-extrabold text-zinc-800">
                                بازدیدکنندگان یکتا
                            </h2>
                            <p class="mt-1 text-xs text-zinc-500">
                                روند کاربران غیرتکراری
                            </p>
                        </div>
                    </div>

                    <span class="rounded-full border border-blue-100 bg-blue-50 px-3 py-1.5 text-xs font-bold text-blue-700">
                        {{ $rangeTitle }}
                    </span>
                </div>

                <div class="p-4 sm:p-6">
                    <div class="h-64 sm:h-72">
                        <canvas
                            id="uniqueVisitorsChart"
                            role="img"
                            aria-label="نمودار بازدیدکنندگان یکتا"
                            data-chart="{{ json_encode([
                                'labels' => $uniqueVisitors->pluck('label'),
                                'values' => $uniqueVisitors->pluck('value'),
                            ]) }}">
                        </canvas>
                    </div>
                </div>

                <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3">
                    <p class="flex items-center gap-2 text-xs text-zinc-500">
                        <span class="h-2 w-2 rounded-full bg-blue-500"></span>
                        کاربران یکتا بر اساس معیار ثبت‌شده در سیستم
                    </p>
                </div>
            </div>

        </div>


        {{-- ─── نمودارهای توزیعی ───────────────────────────── --}}
                <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">

            {{-- Operating systems --}}
            <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <rect x="3" y="4" width="18" height="13" rx="2"/>
                                <path stroke-linecap="round" d="M8 21h8m-4-4v4"/>
                            </svg>
                        </div>

                        <div>
                            <h2 class="text-sm font-extrabold text-zinc-800">
                                سیستم‌عامل کاربران
                            </h2>
                            <p class="mt-1 text-xs text-zinc-500">
                                تفکیک کاربران بر اساس سیستم‌عامل
                            </p>
                        </div>
                    </div>

                    <span class="rounded-full border border-violet-100 bg-violet-50 px-3 py-1.5 text-xs font-bold text-violet-700">
                        {{ $rangeTitle }}
                    </span>
                </div>

                <div class="p-4 sm:p-6">
                    <div class="h-72 sm:h-80">
                        <canvas
                            id="osChart"
                            role="img"
                            aria-label="نمودار سیستم‌عامل کاربران"
                            data-chart="{{ json_encode(
                                $osStats->map(fn ($row) => [
                                    'label' => $row['label'],
                                    'count' => $row['value'],
                                ])->values()
                            ) }}">
                        </canvas>
                    </div>
                </div>

                <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3">
                    <p class="flex items-center gap-2 text-xs text-zinc-500">
                        <span class="h-2 w-2 rounded-full bg-violet-500"></span>
                        سهم سیستم‌عامل‌ها از آمار ثبت‌شده
                    </p>
                </div>
            </div>


            {{-- Browsers --}}
            <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <circle cx="12" cy="12" r="9"/>
                                <circle cx="12" cy="12" r="3"/>
                                <path stroke-linecap="round" d="M12 3v6m9 3h-6M12 21v-6M3 12h6"/>
                            </svg>
                        </div>

                        <div>
                            <h2 class="text-sm font-extrabold text-zinc-800">
                                مرورگر کاربران
                            </h2>
                            <p class="mt-1 text-xs text-zinc-500">
                                سهم مرورگرهای مورد استفاده کاربران
                            </p>
                        </div>
                    </div>

                    <span class="rounded-full border border-sky-100 bg-sky-50 px-3 py-1.5 text-xs font-bold text-sky-700">
                        {{ $rangeTitle }}
                    </span>
                </div>

                <div class="p-4 sm:p-6">
                    <div class="relative mx-auto h-72 w-full max-w-md sm:h-80">
                        <canvas
                            id="browserChart"
                            role="img"
                            aria-label="نمودار مرورگر کاربران"
                            data-chart="{{ json_encode(
                                $browserStats->map(fn ($row) => [
                                    'label' => $row['label'],
                                    'count' => $row['value'],
                                ])->values()
                            ) }}">
                        </canvas>
                    </div>
                </div>

                <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3">
                    <p class="flex items-center gap-2 text-xs text-zinc-500">
                        <span class="h-2 w-2 rounded-full bg-sky-500"></span>
                        توزیع مرورگرهای شناسایی‌شده در بازه گزارش
                    </p>
                </div>
            </div>

        </div>
            {{-- Traffic sources --}}
            <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418" />
                            </svg>
                        </div>

                        <div>
                            <h2 class="text-sm font-extrabold text-zinc-800">منابع ورود کاربران</h2>
                            <p class="mt-1 text-xs text-zinc-500">کاربران از کجا سایت شما را پیدا کرده‌اند</p>
                        </div>
                    </div>

                    <span class="rounded-full border border-rose-100 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700">
                        {{ $rangeTitle }}
                    </span>
                </div>

                <div class="p-4 sm:p-6">
                    <div class="relative mx-auto h-72 w-full max-w-md sm:h-80">
                        <canvas
                            id="sourceChart"
                            role="img"
                            aria-label="نمودار منابع ورود کاربران"
                            data-chart="{{ json_encode(
                                $sourceStats->map(fn ($row) => [
                                    'label' => $row['label'],
                                    'count' => $row['value'],
                                ])->values()
                            ) }}">
                        </canvas>
                    </div>
                </div>

                <div class="border-t border-zinc-100 bg-zinc-50/70 px-5 py-3">
                    <p class="flex items-center gap-2 text-xs text-zinc-500">
                        <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                        سهم هر منبع از بازدیدکنندگان یکتا
                    </p>
                </div>
            </div>
    </div>
@endsection