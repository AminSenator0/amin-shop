@extends('layouts.admin')

@section('header', 'تیکت تعویض #' . to_persian_digits($exchange->id))

@section('content')
@php
    $status = $exchange->status;
    $answers = collect($exchange->answers ?? []);
    $isClosed = $exchange->isClosed();
@endphp

<div class="exa-wrap" x-data="{ confirmFormId: null, confirmTitle: '', confirmMessage: '', rejectModal: false }">

    {{-- ─── کارت اطلاعات تیکت ─── --}}
    <div class="admin-card p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-black text-zinc-900">تیکت تعویض #{{ to_persian_digits($exchange->id) }}</h2>
                    <x-admin.status-badge :status="$status" />
                </div>
                <p class="text-sm text-zinc-600">
                    سفارش:
                    <a href="{{ route('admin.orders.show', $exchange->order) }}" class="font-bold text-indigo-600 hover:underline">{{ $exchange->order->order_number }}</a>
                    <span class="mx-1 text-zinc-300">|</span>
                    مشتری: <span class="font-bold text-zinc-800">{{ $exchange->user->name ?? 'کاربر حذف‌شده' }}</span>
                    @if($exchange->user?->phone)
                        <span class="text-xs text-zinc-500" dir="ltr">({{ $exchange->user->phone }})</span>
                    @endif
                </p>
                <p class="text-xs text-zinc-500">
                    ثبت: {{ format_jalali($exchange->created_at, 'Y/m/d — H:i') }}
                    @if($exchange->submitted_for_review_at)
                        <span class="mx-1">|</span> ارسال برای بررسی: {{ format_jalali($exchange->submitted_for_review_at, 'Y/m/d — H:i') }}
                    @endif
                    @if($exchange->tracking_submitted_at)
                        <span class="mx-1">|</span> کد رهگیری ثبت‌شده: {{ format_jalali($exchange->tracking_submitted_at, 'Y/m/d — H:i') }}
                    @endif
                </p>
            </div>

            @if(! $isClosed)
                <form id="exa-close" method="POST" action="{{ route('admin.exchanges.close', $exchange) }}">
                    @csrf
                    <button type="button"
                            @click="confirmFormId = 'exa-close'; confirmTitle = 'بستن تیکت'; confirmMessage = 'تیکت در وضعیت فعلی بسته می‌شود و دیگر قابل ادامه نیست. مطمئن هستید؟'"
                            class="admin-btn-secondary text-xs">بستن دستی تیکت</button>
                </form>
            @endif
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl bg-zinc-50 px-4 py-3">
                <p class="text-xs font-bold text-zinc-500">اقلام درخواستی برای تعویض</p>
                <ul class="mt-1.5 space-y-1 text-sm text-zinc-800">
                    @foreach($exchange->items ?? [] as $item)
                        <li class="flex justify-between gap-2">
                            <span>{{ $item['product_name'] ?? '—' }}</span>
                            <span class="font-bold text-indigo-600">{{ to_persian_digits($item['quantity'] ?? 1) }} عدد</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-xl bg-zinc-50 px-4 py-3">
                <p class="text-xs font-bold text-zinc-500">اطلاعات تکمیلی</p>
                <div class="mt-1.5 space-y-1 text-sm text-zinc-800">
                    @if($exchange->return_tracking_code)
                        <p>کد رهگیری مرسوله کاربر: <bdi dir="ltr" class="font-bold">{{ $exchange->return_tracking_code }}</bdi></p>
                    @else
                        <p class="text-zinc-500">کد رهگیری هنوز ثبت نشده است.</p>
                    @endif
                    @if($exchange->auto_close_at && $status === \App\Enums\ExchangeStatus::Exchanging)
                        <p class="text-xs text-zinc-500">بستن خودکار: {{ format_jalali($exchange->auto_close_at, 'Y/m/d') }}</p>
                    @endif
                    @if($exchange->admin_note && $isClosed)
                        <p class="text-xs text-rose-600">دلیل بستن: {{ $exchange->admin_note }}</p>
                    @endif
                </div>
            </div>
        </div>

        @if($answers->isNotEmpty())
            <div class="mt-3 rounded-xl border border-indigo-100 bg-indigo-50/50 px-4 py-3">
                <p class="text-xs font-bold text-indigo-700">پاسخ کاربر به سوالات ربات</p>
                <ul class="mt-1.5 space-y-1 text-sm">
                    @foreach($answers as $answer)
                        <li class="flex flex-wrap gap-x-2">
                            <span class="text-zinc-500">{{ $answer['question'] ?? '' }}</span>
                            <span class="font-bold text-zinc-900">{{ $answer['label'] ?? '' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    {{-- ─── چت ─── --}}
    <div class="admin-card p-5">
        <h3 class="mb-4 text-sm font-black text-zinc-900">گفتگو</h3>
        <div class="exa-chat" id="exa-chat">
            @forelse($exchange->messages->sortBy('id') as $message)
                @if($message->isFromAdmin())
                    <div class="exa-msg exa-msg--self">
                        <div class="exa-bubble exa-bubble--self">
                            <span class="exa-sender">شما (پشتیبانی)</span>
                            <p>{!! nl2br(e($message->body)) !!}</p>
                            <span class="exa-time">{{ format_jalali($message->created_at, 'H:i — Y/m/d') }}</span>
                        </div>
                    </div>
                @else
                    <div class="exa-msg exa-msg--other">
                        <div class="exa-avatar {{ $message->isBot() ? 'exa-avatar--bot' : 'exa-avatar--user' }}">
                            @if($message->isBot())
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5m-15 3.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h10.5a2.25 2.25 0 002.25-2.25V6.75a2.25 2.25 0 00-2.25-2.25H6.75A2.25 2.25 0 004.5 6.75v10.5a2.25 2.25 0 002.25 2.25z"/></svg>
                            @else
                                {{ mb_substr($exchange->user->name ?? 'ک', 0, 1) }}
                            @endif
                        </div>
                        <div class="exa-bubble {{ $message->isBot() ? 'exa-bubble--bot' : 'exa-bubble--user' }}">
                            <span class="exa-sender">{{ $message->senderLabel() }}</span>
                            @if($message->body)
                                <p>{!! nl2br(e($message->body)) !!}</p>
                            @endif
                            @if($message->hasAttachments())
                                <div class="exa-attachments">
                                    @foreach($message->attachmentUrls() as $url)
                                        <a href="{{ $url }}" target="_blank" rel="noopener">
                                            <img src="{{ $url }}" alt="تصویر پیوست" loading="lazy">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            <span class="exa-time">{{ format_jalali($message->created_at, 'H:i — Y/m/d') }}</span>
                        </div>
                    </div>
                @endif
            @empty
                <p class="py-8 text-center text-sm text-zinc-400">هنوز پیامی ثبت نشده است.</p>
            @endforelse
        </div>

        @error('body')
            <p class="mt-2 text-sm text-rose-600">{{ $message }}</p>
        @enderror

        @if(! $isClosed)
            <form method="POST" action="{{ route('admin.exchanges.messages.store', $exchange) }}" class="mt-4 flex gap-2">
                @csrf
                <input type="text" name="body" maxlength="2000" required
                       placeholder="پیام آزاد به کاربر…" class="admin-input flex-1 text-sm">
                <button type="submit" class="admin-btn-primary px-5 py-2 text-sm">ارسال</button>
            </form>
        @endif
    </div>

    {{-- ─── پنل اقدام ─── --}}
    @if($status === \App\Enums\ExchangeStatus::Review)
        <div class="admin-card border border-amber-200 bg-amber-50/40 p-5">
            <h3 class="text-sm font-black text-amber-800">بررسی درخواست تعویض</h3>
            <p class="mt-1 text-xs leading-6 text-amber-700">
                با تایید، آدرس فروشگاه برای کاربر ارسال می‌شود تا کالا را پست کند. با رد، دلیل شما برای کاربر ارسال و تیکت بسته می‌شود.
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <form id="exa-approve" method="POST" action="{{ route('admin.exchanges.approve', $exchange) }}">
                    @csrf
                    <button type="button"
                            @click="confirmFormId = 'exa-approve'; confirmTitle = 'تایید درخواست تعویض'; confirmMessage = 'آدرس فروشگاه برای کاربر ارسال و پیامک اطلاع‌رسانی می‌شود. ادامه می‌دهید؟'"
                            class="admin-btn-primary text-sm">تایید درخواست</button>
                </form>
                <button type="button" @click="rejectModal = true" class="admin-btn-secondary text-sm !text-rose-600 !border-rose-200 hover:!bg-rose-50">رد درخواست</button>
            </div>
        </div>
    @elseif($status === \App\Enums\ExchangeStatus::ShippedBack)
        <div class="admin-card border border-blue-200 bg-blue-50/40 p-5">
            <h3 class="text-sm font-black text-blue-800">تایید نهایی تعویض</h3>
            <p class="mt-1 text-xs leading-6 text-blue-700">
                پس از دریافت و بررسی کالا، با تایید نهایی سفارش به «در حال آماده‌سازی» برمی‌گردد تا کالای جایگزین آماده و ارسال شود.
            </p>
            <div class="mt-4 flex flex-wrap gap-2">
                <form id="exa-final-approve" method="POST" action="{{ route('admin.exchanges.final-approve', $exchange) }}">
                    @csrf
                    <button type="button"
                            @click="confirmFormId = 'exa-final-approve'; confirmTitle = 'تایید نهایی تعویض'; confirmMessage = 'سفارش به وضعیت «در حال آماده‌سازی» برمی‌گردد و اطلاعات ارسال قبلی ریست می‌شود. ادامه می‌دهید؟'"
                            class="admin-btn-primary text-sm">تایید نهایی و برگشت به آماده‌سازی</button>
                </form>
                <button type="button" @click="rejectModal = true" class="admin-btn-secondary text-sm !text-rose-600 !border-rose-200 hover:!bg-rose-50">رد پس از بررسی کالا</button>
            </div>
        </div>
    @endif

    {{-- ─── مودال تایید ─── --}}
    <div x-show="confirmFormId" x-cloak class="exa-modal-backdrop" @click.self="confirmFormId = null"
         @keydown.escape.window="confirmFormId = null">
        <div class="exa-modal-card" role="alertdialog" aria-modal="true">
            <h3 x-text="confirmTitle"></h3>
            <p x-text="confirmMessage"></p>
            <div class="exa-modal-actions">
                <button type="button" class="admin-btn-secondary text-sm" @click="confirmFormId = null">انصراف</button>
                <button type="button" class="admin-btn-primary text-sm"
                        @click="document.getElementById(confirmFormId).submit()">تایید و ادامه</button>
            </div>
        </div>
    </div>

    {{-- ─── مودال رد با دلیل ─── --}}
    <div x-show="rejectModal" x-cloak class="exa-modal-backdrop" @click.self="rejectModal = false"
         @keydown.escape.window="rejectModal = false">
        <form method="POST" action="{{ route('admin.exchanges.reject', $exchange) }}" class="exa-modal-card" role="dialog" aria-modal="true">
            @csrf
            <h3>رد درخواست تعویض</h3>
            <p>دلیل رد برای کاربر ارسال و تیکت بسته می‌شود.</p>
            <textarea name="reason" rows="3" required minlength="3" maxlength="500"
                      placeholder="مثلاً: کالا استفاده شده و قابل تعویض نیست…"
                      class="admin-input mt-3 w-full text-sm">{{ old('reason') }}</textarea>
            @error('reason')
                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
            @enderror
            <div class="exa-modal-actions">
                <button type="button" class="admin-btn-secondary text-sm" @click="rejectModal = false">انصراف</button>
                <button type="submit" class="text-sm rounded-xl bg-rose-600 px-4 py-2 font-bold text-white hover:bg-rose-700">رد درخواست</button>
            </div>
        </form>
    </div>
</div>

@push('styles')
<style>
.exa-wrap { display: flex; flex-direction: column; gap: 1rem; max-width: 60rem; }
.exa-chat { display: flex; flex-direction: column; gap: .85rem; max-height: 32rem; overflow-y: auto; padding: 1rem; background: #fafafa; border: 1px solid #f0f0f0; border-radius: 1rem; scroll-behavior: smooth; }
.exa-msg { display: flex; }
.exa-msg--self { justify-content: flex-end; }
.exa-msg--other { justify-content: flex-start; align-items: flex-end; gap: .5rem; }
.exa-avatar { width: 2rem; height: 2rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: .8rem; font-weight: 800; }
.exa-avatar--bot { background: linear-gradient(135deg, #0e5e58, #16827d); color: #fff; }
.exa-avatar--user { background: #e0e7ff; color: #4338ca; }
.exa-bubble { max-width: min(85%, 28rem); border-radius: 1.1rem; padding: .65rem .9rem; font-size: .86rem; line-height: 1.9; word-break: break-word; }
.exa-bubble--self { background: linear-gradient(135deg, #4f46e5, #6366f1); color: #fff; border-end-start-radius: .25rem; }
.exa-bubble--user { background: #fff; border: 1px solid #e4e4e7; color: #27272a; border-end-end-radius: .25rem; }
.exa-bubble--bot { background: #f2faf9; border: 1px solid rgba(14,94,88,.12); color: #27272a; border-end-end-radius: .25rem; }
.exa-sender { display: block; font-size: .68rem; font-weight: 800; opacity: .65; margin-bottom: .15rem; }
.exa-time { display: block; margin-top: .3rem; font-size: .65rem; opacity: .6; }
.exa-attachments { display: grid; grid-template-columns: repeat(auto-fill, minmax(5rem, 1fr)); gap: .4rem; margin-top: .5rem; }
.exa-attachments img { border-radius: .65rem; border: 1px solid rgba(0,0,0,.1); object-fit: cover; aspect-ratio: 1; width: 100%; transition: transform .15s; }
.exa-attachments img:hover { transform: scale(1.03); }
.exa-modal-backdrop { position: fixed; inset: 0; z-index: 60; background: rgba(0,0,0,.45); backdrop-filter: blur(3px); display: flex; align-items: center; justify-content: center; padding: 1rem; }
.exa-modal-card { background: #fff; border-radius: 1.25rem; padding: 1.4rem; max-width: 24rem; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.2); }
.exa-modal-card h3 { font-weight: 900; font-size: .95rem; color: #18181b; }
.exa-modal-card > p { margin-top: .5rem; font-size: .82rem; color: #71717a; line-height: 1.9; }
.exa-modal-actions { margin-top: 1.1rem; display: flex; justify-content: flex-end; gap: .6rem; }
@media (max-width: 640px) { .exa-bubble { max-width: 92%; } }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var chat = document.getElementById('exa-chat');
    if (chat) chat.scrollTop = chat.scrollHeight;
})();
</script>
@endpush
@endsection