@extends('layouts.user')

@section('title', 'تیکت تعویض سفارش ' . $exchange->order->order_number)

@section('content')
@php
    $status = $exchange->status;
    $maxPhotos = (int) config('exchange.max_photos', 5);
    $answers = collect($exchange->answers ?? []);
@endphp

<x-user.breadcrumb :items="[
    ['label' => 'داشبورد', 'url' => route('user.dashboard')],
    ['label' => 'درخواست‌های تعویض', 'url' => route('user.exchanges.index')],
    ['label' => 'سفارش ' . $exchange->order->order_number],
]" />

<div class="exchange-ticket" x-data="{ confirmFormId: null, confirmTitle: '', confirmMessage: '' }">

    {{-- ─── هدر تیکت ─── --}}
    <div class="ex-header">
        <div>
            <h1 class="ex-title">تیکت تعویض کالا</h1>
            <a href="{{ route('user.orders.show', $exchange->order) }}" class="ex-order-link">
                سفارش {{ $exchange->order->order_number }}
            </a>
        </div>
        <x-user.status-badge :status="$status" />
    </div>

    {{-- ─── اقلام انتخاب‌شده برای تعویض ─── --}}
    <div class="ex-items-card">
        <span class="ex-items-label">اقلام درخواستی برای تعویض:</span>
        <ul class="ex-items-list">
            @foreach($exchange->items ?? [] as $item)
                <li>
                    <span>{{ $item['product_name'] ?? '—' }}</span>
                    <span class="ex-item-qty">{{ to_persian_digits($item['quantity'] ?? 1) }} عدد</span>
                </li>
            @endforeach
        </ul>
        @if($exchange->return_tracking_code)
            <p class="ex-tracking">
                کد رهگیری مرسوله شما: <bdi dir="ltr">{{ $exchange->return_tracking_code }}</bdi>
            </p>
        @endif
    </div>

    {{-- ─── خلاصه پاسخ سوالات ─── --}}
    @if($answers->isNotEmpty())
        <div class="ex-answers-card">
            <span class="ex-items-label">پاسخ‌های شما به سوالات:</span>
            <ul class="ex-answers-list">
                @foreach($answers as $answer)
                    <li>
                        <span class="ex-answer-q">{{ $answer['question'] ?? '' }}</span>
                        <span class="ex-answer-a">{{ $answer['label'] ?? '' }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ─── باکس چت ─── --}}
    <div class="ex-chat" id="ex-chat">
        @foreach($exchange->messages->sortBy('id') as $message)
            @if($message->isFromUser())
                <div class="ex-msg ex-msg--user">
                    <div class="ex-bubble ex-bubble--user">
                        @if($message->body)
                            <p>{!! nl2br(e($message->body)) !!}</p>
                        @endif
                        @if($message->hasAttachments())
                            <div class="ex-attachments">
                                @foreach($message->attachmentUrls() as $url)
                                    <a href="{{ $url }}" target="_blank" rel="noopener">
                                        <img src="{{ $url }}" alt="تصویر پیوست" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        <span class="ex-time">{{ format_jalali($message->created_at, 'H:i — Y/m/d') }}</span>
                    </div>
                </div>
            @else
                <div class="ex-msg ex-msg--other">
                    <div class="ex-avatar {{ $message->isBot() ? 'ex-avatar--bot' : 'ex-avatar--admin' }}">
                        @if($message->isBot())
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5m-15 3.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h10.5a2.25 2.25 0 002.25-2.25V6.75a2.25 2.25 0 00-2.25-2.25H6.75A2.25 2.25 0 004.5 6.75v10.5a2.25 2.25 0 002.25 2.25z"/></svg>
                        @else
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        @endif
                    </div>
                    <div class="ex-bubble {{ $message->isBot() ? 'ex-bubble--bot' : 'ex-bubble--admin' }}">
                        <span class="ex-sender">{{ $message->senderLabel() }}</span>
                        <p>{!! nl2br(e($message->body)) !!}</p>
                        <span class="ex-time">{{ format_jalali($message->created_at, 'H:i — Y/m/d') }}</span>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    {{-- ─── خطاهای اعتبارسنجی ─── --}}
    @if($errors->any())
        <div class="ex-errors" role="alert">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    {{-- ─── پنل اکشن وابسته به وضعیت ─── --}}
    <div class="ex-actions">

        @if($status === \App\Enums\ExchangeStatus::RulesPending)
            <div class="ex-actions-row">
                <form id="ex-accept-rules" method="POST" action="{{ route('user.exchanges.accept-rules', $exchange) }}">
                    @csrf
                    <button type="submit" class="ex-btn ex-btn--primary">قبول دارم</button>
                </form>
                <form id="ex-reject-rules" method="POST" action="{{ route('user.exchanges.reject-rules', $exchange) }}">
                    @csrf
                    <button type="button"
                            @click="confirmFormId = 'ex-reject-rules'; confirmTitle = 'رد قوانین تعویض'; confirmMessage = 'با رد قوانین، درخواست تعویض شما بسته می‌شود. ادامه می‌دهید؟'"
                            class="ex-btn ex-btn--danger">قبول ندارم</button>
                </form>
            </div>

        @elseif($status === \App\Enums\ExchangeStatus::Questions && $currentQuestion)
            <div class="ex-question-box">
                <p class="ex-question-text">{{ $currentQuestion['text'] }}</p>
                <div class="ex-options">
                    @foreach($currentQuestion['options'] as $option)
                        <form method="POST" action="{{ route('user.exchanges.answer', $exchange) }}">
                            @csrf
                            <input type="hidden" name="question_key" value="{{ $currentQuestion['key'] }}">
                            <input type="hidden" name="value" value="{{ $option['value'] }}">
                            <button type="submit" class="ex-option-btn">{{ $option['label'] }}</button>
                        </form>
                    @endforeach
                </div>
            </div>

        @elseif($status === \App\Enums\ExchangeStatus::Details)
            <form method="POST" action="{{ route('user.exchanges.messages.store', $exchange) }}"
                  enctype="multipart/form-data" class="ex-message-form">
                @csrf
                <textarea name="body" rows="3" maxlength="2000"
                          placeholder="توضیح خود را اینجا بنویسید…">{{ old('body') }}</textarea>

                <div class="ex-upload-row">
                    <label class="ex-upload-btn">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25z"/></svg>
                        افزودن عکس (حداکثر {{ to_persian_digits($maxPhotos) }})
                        <input type="file" id="ex-photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="hidden">
                    </label>
                    <span id="ex-photos-count" class="ex-photos-count"></span>
                </div>
                <div id="ex-photos-preview" class="ex-photos-preview"></div>

                <div class="ex-actions-row">
                    <button type="submit" class="ex-btn ex-btn--primary">ارسال پیام</button>
                </div>
            </form>

            <div class="ex-actions-row ex-submit-row">
                <form id="ex-submit-final" method="POST" action="{{ route('user.exchanges.submit', $exchange) }}" class="w-full">
                    @csrf
                    <button type="button"
                            @click="confirmFormId = 'ex-submit-final'; confirmTitle = 'ثبت نهایی درخواست'; confirmMessage = 'پس از ثبت نهایی، امکان ارسال پیام جدید نخواهید داشت و درخواست برای بررسی فروشگاه ارسال می‌شود. ادامه می‌دهید؟'"
                            class="ex-btn ex-btn--accent w-full sm:w-auto">ثبت نهایی و ارسال برای بررسی</button>
                </form>
            </div>

        @elseif($status === \App\Enums\ExchangeStatus::Review)
            <div class="ex-state ex-state--info">
                درخواست شما در دست بررسی فروشگاه است. نتیجه از همین‌جا و پیامک اطلاع‌رسانی می‌شود.
            </div>

        @elseif($status === \App\Enums\ExchangeStatus::ApprovedSend)
            <form method="POST" action="{{ route('user.exchanges.tracking', $exchange) }}" class="ex-tracking-form">
                @csrf
                <label class="ex-items-label">پس از ارسال کالا به آدرس فروشگاه، کد رهگیری پستی را وارد کنید:</label>
                <div class="ex-tracking-row">
                    <input type="text" name="tracking_code" dir="ltr" maxlength="50"
                           value="{{ old('tracking_code') }}" placeholder="مثلاً 12345678901234567890" required>
                    <button type="submit" class="ex-btn ex-btn--primary">ثبت کد رهگیری</button>
                </div>
            </form>

        @elseif($status === \App\Enums\ExchangeStatus::ShippedBack)
            <div class="ex-state ex-state--info">
                کالای شما در راه فروشگاه است؛ پس از دریافت و بررسی، نتیجه نهایی اعلام می‌شود.
            </div>

        @elseif($status === \App\Enums\ExchangeStatus::Exchanging)
            <div class="ex-state ex-state--success">
                تعویض شما تایید نهایی شد و سفارش در حال آماده‌سازی است ✅
                @if($exchange->auto_close_at)
                    <span class="ex-state-sub">این تیکت در تاریخ {{ format_jalali($exchange->auto_close_at) }} به‌صورت خودکار بسته می‌شود.</span>
                @endif
            </div>

        @else
            <div class="ex-state {{ $status === \App\Enums\ExchangeStatus::Completed ? 'ex-state--success' : 'ex-state--neutral' }}">
                @if($status === \App\Enums\ExchangeStatus::Completed)
                    فرایند تعویض با موفقیت تکمیل شد. سپاس از همراهی شما 🌱
                @elseif($status === \App\Enums\ExchangeStatus::ClosedRejected && $exchange->admin_note)
                    این درخواست بسته شده است. دلیل: {{ $exchange->admin_note }}
                @else
                    این تیکت بسته شده است.
                @endif
            </div>
        @endif
    </div>

    {{-- ─── مودال تایید (Alpine) ─── --}}
    <div x-show="confirmFormId" x-cloak class="ex-confirm-backdrop" @click.self="confirmFormId = null"
         @keydown.escape.window="confirmFormId = null">
        <div class="ex-confirm-card" role="alertdialog" aria-modal="true">
            <h3 x-text="confirmTitle"></h3>
            <p x-text="confirmMessage"></p>
            <div class="ex-confirm-actions">
                <button type="button" class="ex-btn ex-btn--ghost" @click="confirmFormId = null">انصراف</button>
                <button type="button" class="ex-btn ex-btn--danger"
                        @click="document.getElementById(confirmFormId).submit()">تایید و ادامه</button>
            </div>
        </div>
    </div>
</div>

<style>
.exchange-ticket { max-width: 46rem; margin-inline: auto; display: flex; flex-direction: column; gap: 1rem; }
.ex-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
.ex-title { font-size: 1.15rem; font-weight: 900; color: var(--shop-text, #1f2937); }
.ex-order-link { font-size: .8rem; color: var(--shop-primary, #0e5e58); font-weight: 700; }
.ex-order-link:hover { text-decoration: underline; }
.ex-items-card, .ex-answers-card { background: var(--shop-surface, #fff); border: 1px solid rgba(0,0,0,.06); border-radius: 1rem; padding: .9rem 1.1rem; }
.ex-items-label { font-size: .78rem; font-weight: 800; color: var(--shop-muted, #6b7280); }
.ex-items-list, .ex-answers-list { margin-top: .5rem; display: flex; flex-direction: column; gap: .35rem; }
.ex-items-list li { display: flex; justify-content: space-between; gap: .5rem; font-size: .85rem; }
.ex-item-qty { color: var(--shop-primary, #0e5e58); font-weight: 800; white-space: nowrap; }
.ex-tracking { margin-top: .6rem; font-size: .8rem; color: var(--shop-muted, #6b7280); }
.ex-answers-list li { display: flex; flex-wrap: wrap; gap: .25rem .5rem; font-size: .82rem; }
.ex-answer-q { color: var(--shop-muted, #6b7280); }
.ex-answer-a { font-weight: 800; color: var(--shop-text, #1f2937); }
.ex-chat { display: flex; flex-direction: column; gap: .85rem; max-height: 30rem; overflow-y: auto; padding: 1rem; background: var(--shop-surface, #fff); border: 1px solid rgba(0,0,0,.06); border-radius: 1.25rem; scroll-behavior: smooth; }
.ex-msg { display: flex; }
.ex-msg--user { justify-content: flex-end; }
.ex-msg--other { justify-content: flex-start; align-items: flex-end; gap: .5rem; }
.ex-avatar { width: 2rem; height: 2rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.ex-avatar--bot { background: linear-gradient(135deg, #0e5e58, #16827d); color: #fff; }
.ex-avatar--admin { background: #e0e7ff; color: #4338ca; }
.ex-bubble { max-width: min(85%, 26rem); border-radius: 1.1rem; padding: .65rem .9rem; font-size: .86rem; line-height: 1.9; word-break: break-word; }
.ex-bubble--user { background: linear-gradient(135deg, #0e5e58, #16827d); color: #fff; border-end-start-radius: .25rem; }
.ex-bubble--bot { background: var(--shop-background, #f2faf9); border: 1px solid rgba(14,94,88,.12); color: var(--shop-text, #1f2937); border-end-end-radius: .25rem; }
.ex-bubble--admin { background: #eef2ff; border: 1px solid #e0e7ff; color: var(--shop-text, #1f2937); border-end-end-radius: .25rem; }
.ex-sender { display: block; font-size: .68rem; font-weight: 800; opacity: .65; margin-bottom: .15rem; }
.ex-time { display: block; margin-top: .3rem; font-size: .65rem; opacity: .6; }
.ex-attachments { display: grid; grid-template-columns: repeat(auto-fill, minmax(5rem, 1fr)); gap: .4rem; margin-top: .5rem; }
.ex-attachments img { border-radius: .65rem; border: 1px solid rgba(0,0,0,.1); object-fit: cover; aspect-ratio: 1; width: 100%; transition: transform .15s; }
.ex-attachments img:hover { transform: scale(1.03); }
.ex-errors { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 1rem; padding: .8rem 1rem; font-size: .82rem; display: flex; flex-direction: column; gap: .25rem; }
.ex-actions { background: var(--shop-surface, #fff); border: 1px solid rgba(0,0,0,.06); border-radius: 1.25rem; padding: 1rem; }
.ex-actions-row { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: .75rem; }
.ex-actions-row > form { display: contents; }
.ex-btn { border-radius: .9rem; padding: .6rem 1.3rem; font-size: .85rem; font-weight: 800; transition: filter .15s, transform .1s; }
.ex-btn:hover { filter: brightness(1.06); }
.ex-btn:active { transform: scale(.98); }
.ex-btn--primary { background: linear-gradient(135deg, #0e5e58, #16827d); color: #fff; }
.ex-btn--accent { background: linear-gradient(135deg, #7c3aed, #6d28d9); color: #fff; }
.ex-btn--danger { background: #e11d48; color: #fff; }
.ex-btn--ghost { background: transparent; border: 1px solid rgba(0,0,0,.12); color: var(--shop-text, #1f2937); }
.ex-question-box { display: flex; flex-direction: column; gap: .8rem; }
.ex-question-text { font-weight: 800; font-size: .9rem; }
.ex-options { display: flex; flex-wrap: wrap; gap: .55rem; }
.ex-options form { display: contents; }
.ex-option-btn { border: 1.5px solid var(--shop-primary, #0e5e58); color: var(--shop-primary, #0e5e58); border-radius: 9999px; padding: .5rem 1.15rem; font-size: .82rem; font-weight: 800; background: transparent; transition: all .15s; }
.ex-option-btn:hover { background: var(--shop-primary, #0e5e58); color: #fff; }
.ex-message-form { display: flex; flex-direction: column; gap: .7rem; }
.ex-message-form textarea { width: 100%; border: 1px solid rgba(0,0,0,.12); border-radius: .9rem; padding: .7rem .9rem; font-size: .86rem; background: var(--shop-background, #f2faf9); resize: vertical; }
.ex-message-form textarea:focus { outline: 2px solid rgba(14,94,88,.35); border-color: transparent; }
.ex-upload-row { display: flex; align-items: center; gap: .7rem; }
.ex-upload-btn { display: inline-flex; align-items: center; gap: .4rem; cursor: pointer; font-size: .8rem; font-weight: 800; color: var(--shop-primary, #0e5e58); border: 1.5px dashed rgba(14,94,88,.4); border-radius: .9rem; padding: .55rem 1rem; }
.ex-photos-count { font-size: .75rem; color: var(--shop-muted, #6b7280); }
.ex-photos-preview { display: flex; flex-wrap: wrap; gap: .5rem; }
.ex-thumb { position: relative; width: 4.5rem; height: 4.5rem; }
.ex-thumb img { width: 100%; height: 100%; object-fit: cover; border-radius: .75rem; border: 1px solid rgba(0,0,0,.1); }
.ex-thumb button { position: absolute; top: -.4rem; inset-inline-start: -.4rem; width: 1.3rem; height: 1.3rem; border-radius: 9999px; background: #e11d48; color: #fff; font-size: .8rem; line-height: 1; display: flex; align-items: center; justify-content: center; }
.ex-tracking-form { display: flex; flex-direction: column; gap: .6rem; }
.ex-tracking-row { display: flex; gap: .6rem; flex-wrap: wrap; }
.ex-tracking-row input { flex: 1; min-width: 12rem; border: 1px solid rgba(0,0,0,.12); border-radius: .9rem; padding: .6rem .9rem; font-size: .88rem; background: var(--shop-background, #f2faf9); }
.ex-state { border-radius: .9rem; padding: .8rem 1rem; font-size: .85rem; font-weight: 700; line-height: 1.9; }
.ex-state--info { background: #eff6ff; color: #1d4ed8; }
.ex-state--success { background: #ecfdf5; color: #047857; }
.ex-state--neutral { background: #f4f4f5; color: #52525b; }
.ex-state-sub { display: block; font-size: .75rem; font-weight: 500; opacity: .8; }
.ex-confirm-backdrop { position: fixed; inset: 0; z-index: 60; background: rgba(0,0,0,.45); backdrop-filter: blur(3px); display: flex; align-items: center; justify-content: center; padding: 1rem; }
.ex-confirm-card { background: #fff; border-radius: 1.25rem; padding: 1.4rem; max-width: 22rem; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.2); }
.ex-confirm-card h3 { font-weight: 900; font-size: .95rem; }
.ex-confirm-card p { margin-top: .5rem; font-size: .82rem; color: var(--shop-muted, #6b7280); line-height: 1.9; }
.ex-confirm-actions { margin-top: 1.1rem; display: flex; justify-content: flex-end; gap: .6rem; }
.ex-submit-row { margin-top: .1rem; }
.ex-submit-row form { display: block; }
@media (max-width: 640px) {
    .ex-bubble { max-width: 92%; }
    .ex-chat { max-height: 24rem; padding: .75rem; }
    .ex-actions-row .ex-btn { flex: 1; text-align: center; }
}
</style>

<script>
(function () {
    var chat = document.getElementById('ex-chat');
    if (chat) chat.scrollTop = chat.scrollHeight;

    var input = document.getElementById('ex-photos');
    var preview = document.getElementById('ex-photos-preview');
    var counter = document.getElementById('ex-photos-count');
    if (!input || !preview) return;

    var MAX = {{ $maxPhotos }};
    var dt = new DataTransfer();

    function render() {
        preview.innerHTML = '';
        Array.prototype.forEach.call(dt.files, function (file, i) {
            var url = URL.createObjectURL(file);
            var fig = document.createElement('div');
            fig.className = 'ex-thumb';
            var img = document.createElement('img');
            img.src = url;
            img.alt = 'پیش‌نمایش';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.i = i;
            btn.setAttribute('aria-label', 'حذف عکس');
            btn.textContent = '×';
            fig.appendChild(img);
            fig.appendChild(btn);
            preview.appendChild(fig);
        });
        counter.textContent = dt.files.length
            ? dt.files.length.toLocaleString('fa-IR') + ' عکس انتخاب شده'
            : '';
        input.files = dt.files;
    }

    input.addEventListener('change', function () {
        Array.prototype.forEach.call(input.files, function (f) {
            if (dt.files.length < MAX) dt.items.add(f);
        });
        render();
    });

    preview.addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-i]');
        if (!btn) return;
        dt.items.remove(parseInt(btn.dataset.i, 10));
        render();
    });
})();
</script>
@endsection