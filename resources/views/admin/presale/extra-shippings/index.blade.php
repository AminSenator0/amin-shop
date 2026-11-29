@extends('layouts.admin')

@section('header', 'پست‌های اضافی پیش‌فروش')

@section('content')
<div class="admin-page-header">
    <x-admin.search-form placeholder="جستجوی شماره سفارش یا نام کاربر..." />
</div>

{{-- فیلتر وضعیت --}}
<div class="mb-4 flex flex-wrap items-center gap-2">
    @php
        $filters = ['' => 'همه'] + \App\Models\PresaleExtraShipping::STATUSES;
    @endphp
    @foreach($filters as $key => $label)
        <a
            href="{{ route('admin.presale.extra-shippings.index', array_filter(['status' => $key, 'search' => request('search')])) }}"
            class="rounded-full px-3.5 py-1.5 text-xs font-bold transition {{ (string) $status === (string) $key ? 'bg-indigo-600 text-white' : 'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-50' }}"
        >{{ $label }}</a>
    @endforeach
</div>

<div class="overflow-x-auto rounded-lg bg-white shadow">
    <table class="w-full min-w-[900px] text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-3 text-right">شماره سفارش</th>
                <th class="px-4 py-3 text-right">کاربر</th>
                <th class="px-4 py-3 text-right">کتاب‌های انتخابی</th>
                <th class="px-4 py-3 text-right">روش ارسال</th>
                <th class="px-4 py-3 text-right">مبلغ</th>
                <th class="px-4 py-3 text-right">پرداخت</th>
                <th class="px-4 py-3 text-right">وضعیت</th>
                <th class="px-4 py-3 text-right">تاریخ</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody>
            @forelse($shippings as $shipping)
                <tr class="border-t align-top">
                    <td class="px-4 py-3 font-bold text-zinc-800">
                        {{ $shipping->order?->order_number ?? '—' }}
                    </td>
                    <td class="px-4 py-3">
                        <p class="font-medium">{{ $shipping->user?->name ?? '—' }}</p>
                        @if($shipping->user?->phone)
                            <p class="mt-0.5 text-xs text-zinc-500" dir="ltr">{{ $shipping->user->phone }}</p>
                        @endif
                        @php $addr = $shipping->order?->shipping_address; @endphp
                        @if(is_array($addr) && filled(data_get($addr, 'address')))
                            <p class="mt-1 max-w-56 text-[11px] leading-5 text-zinc-400">
                                {{ data_get($addr, 'province') }} {{ data_get($addr, 'city') }} — {{ data_get($addr, 'address') }}
                                @if(filled(data_get($addr, 'postal_code')))
                                    <span class="block" dir="ltr">{{ data_get($addr, 'postal_code') }}</span>
                                @endif
                            </p>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <ul class="space-y-1">
                            @foreach($shipping->items ?? [] as $item)
                                <li class="text-xs leading-5">
                                    <span class="font-bold text-zinc-700">{{ $item['product_name'] ?? '—' }}</span>
                                    <span class="text-zinc-400">× {{ $item['quantity'] ?? 1 }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-1 text-[11px] text-zinc-400">مجموع {{ $shipping->items_count }} قلم</p>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">{{ $shipping->shipping_method_name ?? '—' }}</td>
                    <td class="whitespace-nowrap px-4 py-3 font-bold">{{ format_price($shipping->amount) }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs">
                        {{ $shipping->method === 'wallet' ? 'کیف پول' : 'آنلاین (زرین‌پال)' }}
                        @if($shipping->ref_id)
                            <span class="block text-zinc-400" dir="ltr">{{ $shipping->ref_id }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">
                        @php
                            $badge = match($shipping->status) {
                                'paid' => 'bg-emerald-50 text-emerald-700 ring-emerald-200/60',
                                'shipped' => 'bg-blue-50 text-blue-700 ring-blue-200/60',
                                'failed' => 'bg-rose-50 text-rose-700 ring-rose-200/60',
                                default => 'bg-amber-50 text-amber-700 ring-amber-200/60',
                            };
                        @endphp
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold ring-1 {{ $badge }}">
                            {{ $shipping->statusLabel() }}
                        </span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs text-zinc-500">
                        {{ $shipping->created_at->toJalali()->format('Y/m/d H:i') }}
                    </td>
                    <td class="px-4 py-3">
                        @if($shipping->status === 'paid')
                            <form
                                method="POST"
                                action="{{ route('admin.presale.extra-shippings.shipped', $shipping) }}"
                                onsubmit="return confirm('ارسال این مرسوله ثبت شود؟')"
                            >
                                @csrf
                                <button type="submit" class="admin-btn-primary whitespace-nowrap !px-3 !py-1.5 text-xs">
                                    ثبت ارسال
                                </button>
                            </form>
                        @elseif($shipping->isShipped() && $shipping->shipped_at)
                            <span class="text-[11px] text-zinc-400">{{ $shipping->shipped_at->toJalali()->format('Y/m/d') }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr class="border-t">
                    <td colspan="9" class="px-4 py-10 text-center text-sm text-zinc-400">
                        هنوز پست اضافی‌ای ثبت نشده است.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
<x-admin.pagination :paginator="$shippings" />
@endsection