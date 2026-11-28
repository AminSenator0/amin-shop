@extends('layouts.user')

@section('title', 'درخواست‌های تعویض')

@section('content')
<x-user.breadcrumb :items="[
    ['label' => 'داشبورد', 'url' => route('user.dashboard')],
    ['label' => 'درخواست‌های تعویض'],
]" />

<div class="user-section-head">
    <x-user.page-header
        class="!mb-0"
        title="درخواست‌های تعویض"
        subtitle="وضعیت درخواست‌های تعویض کالای خود را پیگیری و با فروشگاه در ارتباط باشید."
    />
</div>

@if($exchanges->isEmpty())
    <x-user.empty-state
        icon="orders"
        title="درخواست تعویضی ندارید"
        description="برای سفارش‌های ارسال‌شده یا تحویل‌شده می‌توانید از صفحه جزئیات سفارش درخواست تعویض ثبت کنید."
        :action-url="route('user.orders.index')"
        action-label="مشاهده سفارشات"
    />
@else
    <div class="space-y-4">
        @foreach($exchanges as $exchange)
            @php $unread = $exchange->unreadCountForUser(); @endphp
            <a href="{{ route('user.exchanges.show', $exchange) }}"
               class="user-review-card block transition hover:shadow-md hover:border-shop-primary/30">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-2">
                        @if($unread > 0)
                            <span class="mt-2 h-2.5 w-2.5 shrink-0 rounded-full bg-rose-500 animate-pulse" title="{{ to_persian_digits($unread) }} پیام خوانده‌نشده"></span>
                        @endif
                        <div>
                            <span class="font-black text-shop-primary">
                                تیکت تعویض سفارش {{ $exchange->order->order_number }}
                            </span>
                            <p class="mt-1 text-xs text-shop-muted">
                                ثبت‌شده در {{ format_jalali($exchange->created_at, 'Y/m/d — H:i') }}
                            </p>
                        </div>
                    </div>
                    <x-user.status-badge :status="$exchange->status" />
                </div>

                <div class="mt-3 rounded-2xl bg-shop-background px-4 py-3 text-sm text-shop-muted">
                    <span class="font-bold text-shop-text">اقلام تعویض:</span>
                    {{ $exchange->itemsSummary() }}
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs text-shop-muted">
                    @if($exchange->return_tracking_code)
                        <span>
                            کد رهگیری مرسوله شما:
                            <bdi dir="ltr" class="font-bold text-shop-text">{{ $exchange->return_tracking_code }}</bdi>
                        </span>
                    @else
                        <span>آخرین به‌روزرسانی: {{ format_jalali($exchange->updated_at, 'Y/m/d — H:i') }}</span>
                    @endif
                    <span class="font-bold text-shop-primary">مشاهده تیکت ←</span>
                </div>
            </a>
        @endforeach
    </div>

    @if($exchanges->hasPages())
        <div class="mt-6">{{ $exchanges->links() }}</div>
    @endif
@endif
@endsection