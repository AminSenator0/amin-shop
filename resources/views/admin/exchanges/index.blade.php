@extends('layouts.admin')

@section('header', 'درخواست‌های تعویض')

@section('content')
@php
    $filterParams = array_filter([
        'search' => request('search'),
        'status' => request('status'),
    ]);
@endphp

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-admin.stat-card
        label="کل درخواست‌ها"
        :value="$stats['total']"
        color="violet"
        :href="route('admin.exchanges.index', array_filter(['search' => request('search')]))"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>'
    />
    <x-admin.stat-card
        label="در انتظار بررسی"
        :value="$stats['review']"
        color="amber"
        :href="route('admin.exchanges.index', array_merge($filterParams, ['status' => 'review']))"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>'
    />
    <x-admin.stat-card
        label="در انتظار تایید نهایی"
        :value="$stats['shipped_back']"
        color="blue"
        :href="route('admin.exchanges.index', array_merge($filterParams, ['status' => 'shipped_back']))"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" /></svg>'
    />
    <x-admin.stat-card
        label="در حال تعویض"
        :value="$stats['exchanging']"
        color="emerald"
        :href="route('admin.exchanges.index', array_merge($filterParams, ['status' => 'exchanging']))"
        icon='<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>'
    />
</div>

<div class="admin-page-header">
    <x-admin.search-form placeholder="جستجوی شماره سفارش، مشتری یا کد رهگیری...">
        @if(request('status'))
            <input type="hidden" name="status" value="{{ request('status') }}">
        @endif
    </x-admin.search-form>
    <form method="GET" class="admin-status-filter">
        @if(request('search'))
            <input type="hidden" name="search" value="{{ request('search') }}">
        @endif
        <select name="status" class="admin-select" data-auto-submit>
            <option value="">همه وضعیت‌ها</option>
            @foreach($statuses as $status)
                <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        @if(request('status') || request('search'))
            <a href="{{ route('admin.exchanges.index') }}" class="admin-btn-secondary text-sm whitespace-nowrap">حذف فیلتر</a>
        @endif
    </form>
</div>

<div class="space-y-3">
    @forelse($exchanges as $exchange)
        @php $unread = $exchange->unreadCountForAdmin(); @endphp
        <article class="admin-card !overflow-visible transition-shadow hover:shadow-md {{ $exchange->needsAdminAction() ? 'ring-1 ring-amber-200' : '' }}">
            <div class="flex flex-col gap-4 p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                        @if($unread > 0)
                            <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[11px] font-bold text-white" title="پیام خوانده‌نشده">{{ to_persian_digits($unread) }}</span>
                        @endif
                        <a href="{{ route('admin.exchanges.show', $exchange) }}" class="font-bold text-zinc-900 transition hover:text-indigo-600">
                            تیکت تعویض #{{ to_persian_digits($exchange->id) }}
                        </a>
                        <a href="{{ route('admin.orders.show', $exchange->order) }}" class="text-sm font-semibold text-indigo-600 hover:underline">
                            سفارش {{ $exchange->order->order_number }}
                        </a>
                        <x-admin.status-badge :status="$exchange->status" />
                        <span class="text-xs text-zinc-500">{{ format_jalali($exchange->created_at) }}</span>
                    </div>
                    <p class="text-sm text-zinc-600">
                        <span class="font-semibold text-zinc-800">{{ $exchange->user->name ?? 'کاربر حذف‌شده' }}</span>
                        @if($exchange->user?->phone)
                            <span class="text-xs text-zinc-500" dir="ltr">— {{ $exchange->user->phone }}</span>
                        @endif
                    </p>
                    <p class="text-sm text-zinc-700">
                        <span class="text-zinc-500">اقلام:</span> {{ $exchange->itemsSummary() }}
                    </p>
                    @if($exchange->return_tracking_code)
                        <p class="text-xs text-zinc-500">
                            کد رهگیری مرسوله کاربر: <bdi dir="ltr" class="font-bold text-zinc-800">{{ $exchange->return_tracking_code }}</bdi>
                        </p>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <a href="{{ route('admin.exchanges.show', $exchange) }}" class="admin-btn-primary py-2 text-xs">
                        {{ $exchange->needsAdminAction() ? 'بررسی و اقدام' : 'مشاهده تیکت' }}
                    </a>
                </div>
            </div>
        </article>
    @empty
        <div class="admin-card flex flex-col items-center justify-center py-14 text-center">
            <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>
            </div>
            <p class="font-bold text-zinc-700">درخواست تعویضی یافت نشد</p>
            <p class="mt-1 text-sm text-zinc-500">فیلترها را تغییر دهید یا منتظر ثبت درخواست توسط مشتریان باشید.</p>
        </div>
    @endforelse
</div>

<x-admin.pagination :paginator="$exchanges" class="mt-6" />
@endsection