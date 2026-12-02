
@extends('layouts.shop')

@section('title', 'قوانین و مقررات — '.$store['name'])

@section('content')
@php
   $ruleSections = preg_split('/\n\s*\n/u', trim($store['rulesContent'] ?? '')) ?: [];
    $ruleSections = array_values(array_filter($ruleSections, fn ($section) => trim($section) !== ''));
@endphp

<div class="rules-page mx-auto w-full max-w-4xl px-4 py-7 sm:px-6 sm:py-10 lg:px-8 lg:py-14">

    {{-- Page Header --}}
    <header class="rules-hero relative mb-7 overflow-hidden rounded-3xl p-6 sm:mb-9 sm:p-9 lg:p-11">
        <div class="rules-hero-glow rules-hero-glow-one"></div>
        <div class="rules-hero-glow rules-hero-glow-two"></div>

        <div class="relative z-10">
            <div class="mb-5 inline-flex items-center gap-2 rounded-full border border-shop-primary/15 bg-shop-primary/5 px-3.5 py-2 text-xs font-bold text-shop-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M12 3 19 6v5c0 5-3 8-7 10-4-2-7-5-7-10V6l7-3Z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>
                راهنمای استفاده از فروشگاه
            </div>

            <h1 class="text-2xl font-black leading-tight text-shop-text sm:text-3xl lg:text-4xl">
                قوانین و مقررات فروشگاه
            </h1>

            <p class="mt-4 max-w-2xl text-sm leading-8 text-shop-muted sm:text-base">
                برای تجربه خریدی مطمئن و شفاف، لطفاً پیش از ثبت سفارش، شرایط و مقررات فروشگاه را مطالعه کنید.
            </p>

            <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3 text-xs font-medium text-shop-muted sm:text-sm">
                <span class="inline-flex items-center gap-2">
                    <svg class="h-4 w-4 text-shop-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M8 3v3m8-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z"/>
                    </svg>
                    شرایط خرید و ثبت سفارش
                </span>
                <span class="inline-flex items-center gap-2">
                    <svg class="h-4 w-4 text-shop-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M12 3 19 6v5c0 5-3 8-7 10-4-2-7-5-7-10V6l7-3Z"/>
                    </svg>
                    حقوق و تعهدات مشتری
                </span>
            </div>
        </div>
    </header>

    {{-- Rules Content --}}
    <section class="card overflow-hidden rounded-3xl">

        <div class="flex flex-col gap-3 border-b border-shop-border/70 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-8">
            <div>
                <h2 class="text-base font-black text-shop-text sm:text-lg">
                    متن قوانین و مقررات
                </h2>
                <p class="mt-1 text-xs leading-6 text-shop-muted">
                    لطفاً تمام بخش‌ها را با دقت مطالعه کنید.
                </p>
            </div>

            <span class="inline-flex w-fit items-center gap-2 rounded-xl bg-shop-primary/5 px-3 py-2 text-xs font-bold text-shop-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>
                </svg>
                {{ count($ruleSections) }} بخش
            </span>
        </div>

        @if(count($ruleSections))
            <div class="divide-y divide-shop-border/60 px-5 sm:px-8">
                @foreach($ruleSections as $index => $section)
                    @php
                        $lines = preg_split('/\R/u', trim($section), 2);
                        $heading = trim($lines[0] ?? '');
                        $body = trim($lines[1] ?? '');
                    @endphp

                    <article class="rules-item group py-6 sm:py-7">
                        <div class="flex items-start gap-3.5 sm:gap-5">
                            <div class="rules-number flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-shop-primary/5 text-sm font-black text-shop-primary transition-colors duration-200 group-hover:bg-shop-primary group-hover:text-white sm:h-10 sm:w-10">
                                {{ sprintf('%02d', $index + 1) }}
                            </div>

                            <div class="min-w-0 flex-1 pt-1">
                                @if($heading !== '')
                                    <h3 class="text-[14px] font-black leading-7 text-shop-text sm:text-base">
                                        {{ $heading }}
                                    </h3>
                                @endif

                                @if($body !== '')
                                    <p class="mt-2.5 whitespace-pre-line text-[13px] leading-8 text-shop-muted sm:text-sm sm:leading-9">
                                        {{ $body }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="px-5 py-16 text-center sm:px-8">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-shop-primary/5 text-shop-primary">
                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                        <path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>
                    </svg>
                </div>
                <h3 class="mt-4 text-sm font-black text-shop-text">قوانین هنوز ثبت نشده‌اند</h3>
                <p class="mt-2 text-xs leading-7 text-shop-muted">
                    در حال حاضر محتوایی برای نمایش وجود ندارد.
                </p>
            </div>
        @endif

        <footer class="border-t border-shop-border/70 bg-shop-primary/[0.025] px-5 py-5 sm:px-8">
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-shop-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 11v5m0-8h.01"/>
                </svg>
                <p class="text-xs leading-7 text-shop-muted sm:text-sm">
                    ثبت سفارش در فروشگاه به منزله مطالعه و پذیرش قوانین و مقررات فوق است.
                    در صورت وجود هرگونه ابهام، پیش از ثبت سفارش با پشتیبانی فروشگاه تماس بگیرید.
                </p>
            </div>
        </footer>
    </section>
</div>

<style>
    .rules-hero {
        background:
            radial-gradient(ellipse at 90% 10%, rgba(99, 102, 241, .10), transparent 42%),
            radial-gradient(ellipse at 5% 100%, rgba(99, 102, 241, .07), transparent 38%),
            var(--shop-card, var(--shop-surface, transparent));
        border: 1px solid var(--shop-border, rgba(128, 128, 128, .15));
    }

    .rules-hero-glow {
        position: absolute;
        width: 190px;
        height: 190px;
        border-radius: 9999px;
        pointer-events: none;
        filter: blur(55px);
        opacity: .13;
        background: var(--shop-primary, #6366f1);
    }

    .rules-hero-glow-one {
        top: -110px;
        left: 12%;
    }

    .rules-hero-glow-two {
        right: -120px;
        bottom: -130px;
    }

    .rules-item {
        transition: background-color .2s ease;
    }

    .rules-item:hover {
        background-color: rgba(99, 102, 241, .018);
    }

    @media (prefers-reduced-motion: reduce) {
        .rules-number,
        .rules-item {
            transition: none !important;
        }
    }
</style>
@endsection
