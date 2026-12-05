@extends('layouts.admin')

@section('header', 'اینماد')

@section('content')
<div class="space-y-6">

    {{-- Page Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="mb-2 flex items-center gap-2 text-xs text-zinc-400">
                <a href="{{ route('admin.dashboard') }}" class="transition-colors hover:text-zinc-700">
                    داشبورد
                </a>

                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd"
                          d="M7.21 14.77a.75.75 0 01.02-1.06L10.94 10 7.23 6.29a.75.75 0 111.06-1.06l4.24 4.24a.75.75 0 010 1.06l-4.24 4.24a.75.75 0 01-1.06 0z"
                          clip-rule="evenodd"/>
                </svg>

                <span class="text-zinc-600">اینماد</span>
            </div>

            <div class="flex items-center gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-teal-50 text-teal-600">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                    </svg>
                </div>

                <div>
                    <h1 class="text-lg font-black tracking-tight text-zinc-900">
                        نماد اعتماد الکترونیکی (اینماد)
                    </h1>
                    <p class="mt-0.5 text-sm text-zinc-500">
                        کد لوگوی اینماد را اینجا قرار دهید تا در فوتر، کنار مجوزها و با همان اندازه نمایش داده شود.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.enamad.update') }}" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        @csrf
        @method('PUT')

        {{-- Form --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm">

            <div class="border-b border-zinc-100 px-5 py-4">
                <h2 class="text-sm font-black text-zinc-900">
                    کد لوگوی اینماد
                </h2>
                <p class="mt-1 text-xs text-zinc-400">
                    کد را بدون هیچ تغییری از پنل کاربری اینماد کپی و اینجا paste کنید.
                </p>
            </div>

            <div class="space-y-6 p-5">

                {{-- Code --}}
                <div>
                    <label for="enamad-code" class="admin-field-label">
                        کد HTML
                    </label>

                    <textarea
                        id="enamad-code"
                        name="code"
                        rows="6"
                        dir="ltr"
                        class="admin-input w-full font-mono text-xs leading-6"
                        placeholder='<a referrerpolicy="origin" target="_blank" href="https://trustseal.enamad.ir/?id=...">...</a>'
                    >{{ old('code', $enamad->code ?? '') }}</textarea>

                    <p class="admin-field-hint">
                        فقط کد رسمی اینماد پذیرفته می‌شود؛ هر کد دیگری به‌صورت خودکار رد می‌شود.
                    </p>

                    @error('code')
                        <p class="admin-field-error">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Status --}}
                <div>
                    <label class="admin-field-label">
                        وضعیت نمایش
                    </label>

                    <div class="flex min-h-[46px] items-center justify-between rounded-xl border border-zinc-200 bg-zinc-50/50 px-4">
                        <div>
                            <p class="text-sm font-bold text-zinc-700">
                                نمایش لوگوی اینماد
                            </p>
                            <p class="mt-0.5 text-[11px] text-zinc-400">
                                در فوتر سایت، کنار مجوزها نمایش داده شود
                            </p>
                        </div>

                        <label class="relative inline-flex cursor-pointer items-center">
                            <input type="hidden" name="is_active" value="0">

                            <input
                                type="checkbox"
                                name="is_active"
                                value="1"
                                @checked(old('is_active', $enamad->is_active ?? false))
                                class="peer sr-only"
                            >

                            <div class="h-6 w-11 rounded-full bg-zinc-200 transition-colors peer-checked:bg-teal-500 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-teal-100 after:absolute after:left-[3px] after:top-[3px] after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow-sm after:transition-transform peer-checked:after:translate-x-5 rtl:peer-checked:after:-translate-x-0">
                            </div>
                        </label>
                    </div>

                    @error('is_active')
                        <p class="admin-field-error">{{ $message }}</p>
                    @enderror
                </div>

            </div>

            {{-- Actions --}}
            <div class="flex flex-col-reverse gap-3 border-t border-zinc-100 bg-zinc-50/40 px-5 py-4 sm:flex-row sm:items-center">
                <a href="{{ route('admin.footer-licenses.index') }}" class="admin-btn-secondary inline-flex justify-center">
                    بازگشت به مجوزها
                </a>

                <button type="submit" class="admin-btn-primary inline-flex items-center justify-center gap-2 sm:min-w-[120px]">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                    </svg>
                    ذخیره تنظیمات
                </button>
            </div>

        </div>

        {{-- Sidebar: قوانین اینماد --}}
        <aside class="space-y-4">

            <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm">
                <div class="border-b border-zinc-100 px-5 py-4">
                    <h2 class="text-sm font-black text-zinc-900">
                        قوانین درج لوگوی اینماد
                    </h2>
                </div>

                <div class="space-y-4 p-5 text-[11px] leading-5 text-zinc-500">

                    <div class="flex gap-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-black text-teal-600">۱</div>
                        <p>
                            لوگو باید بدون هیچ‌گونه ویرایشی و عیناً مطابق آنچه در پنل کاربری شما در بخش «دسترسی‌ها و امکانات» آمده، روی سایت قرار گیرد.
                        </p>
                    </div>

                    <div class="flex gap-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-black text-teal-600">۲</div>
                        <p>
                            کد لوگو یک سایت برای سایت دیگر قابل استفاده نیست و نمایش داده نمی‌شود.
                        </p>
                    </div>

                    <div class="flex gap-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-black text-teal-600">۳</div>
                        <p>
                            اگر دامنه روی دامنه دیگری ریدایرکت شود، لوگو باید جداگانه تهیه شود (مثلاً کد نسخه ir برای com کار نمی‌کند).
                        </p>
                    </div>

                    <div class="flex gap-3">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-black text-teal-600">۴</div>
                        <p>
                            عبارت <code dir="ltr" class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] text-rose-600">rel="noopener noreferrer"</code>
                            باعث عدم نمایش لوگو می‌شود. این سیستم آن را به‌صورت خودکار حذف می‌کند.
                        </p>
                    </div>

                </div>
            </div>

            <div class="rounded-2xl border border-teal-100 bg-teal-50/60 p-4">
                <div class="flex gap-3">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white text-teal-600 shadow-sm">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M11.25 11.25l.041-.02a.75.75 0 011.059.68v3.09a.75.75 0 01-1.5 0v-2.39l-.309.154a.75.75 0 01-.67-1.342l1.379-.689z"/>
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M12 21a9 9 0 100-18 9 9 0 000 18z"/>
                        </svg>
                    </div>

                    <div>
                        <p class="text-xs font-black text-teal-800">
                            نکته
                        </p>
                        <p class="mt-1 text-[11px] leading-5 text-teal-700/80">
                            لوگو دقیقاً با همان باکس، سایز و جایگذاری مجوزهای فوتر نمایش داده می‌شود؛ هیچ استایلی روی خود کد اعمال نمی‌شود.
                        </p>
                    </div>
                </div>
            </div>

        </aside>

    </form>

</div>
@endsection