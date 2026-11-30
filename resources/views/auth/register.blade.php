<x-guest-layout>
    @php
        $otpEnabled = $otpEnabled ?? false;
        $otpChannel = $otpChannel ?? 'mobile';
        $otpSent = (bool) session('otp_sent') && session('otp_purpose') === 'register';
        $defaultMethod = $otpSent ? 'otp' : 'password';
        $otpDebugCode = \App\Services\OtpService::viewDebugCode($otpChannel);
    @endphp

    <div class="mb-7">
        <span class="badge mb-3">ثبت‌نام</span>
        <h2 class="text-xl font-black text-shop-text">ایجاد حساب کاربری</h2>
        <p class="mt-1.5 text-sm text-shop-muted">برای خرید و پیگیری سفارش، حساب جدید بسازید.</p>
    </div>

    <x-auth-session-status class="auth-alert-success" :status="session('status')" />

    @if ($errors->any())
        <div class="auth-alert-error mb-5">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div
        x-data="{
            method: @js($defaultMethod),
            otpSent: @js((bool) $otpSent),
            cooldown: @js($otpSent ? 60 : 0),
            termsAccepted: @js((bool) old('terms')),
            tick() {
                if (this.cooldown <= 0) return;
                setTimeout(() => { this.cooldown--; this.tick(); }, 1000);
            }
        }"
        x-init="if (cooldown > 0) tick()"
        class="space-y-5"
    >
        @if($otpEnabled)
            <div class="auth-method-switch" role="tablist" aria-label="روش ثبت‌نام">
                <button type="button" role="tab" class="auth-method-switch__btn" :class="method === 'password' && 'is-active'" :aria-selected="method === 'password'" @click="method = 'password'">رمز عبور</button>
                <button type="button" role="tab" class="auth-method-switch__btn" :class="method === 'otp' && 'is-active'" :aria-selected="method === 'otp'" @click="method = 'otp'">کد یکبارمصرف</button>
            </div>
        @endif

        <form method="POST" action="{{ route('register') }}" class="space-y-4" @if($otpEnabled) x-show="method === 'password'" x-cloak @endif>
            @csrf

            <div>
                <label for="name" class="auth-label">نام و نام خانوادگی</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name" class="auth-input !ps-4" />
            </div>

            <div>
                <label for="email" class="auth-label">ایمیل</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" placeholder="name@example.com" class="auth-input !ps-4" />
            </div>

            <div>
                <label for="phone" class="auth-label">شماره موبایل <span class="font-normal text-shop-muted">(اختیاری)</span></label>
                <input id="phone" type="text" name="phone" value="{{ old('phone') }}" data-phone-input autocomplete="tel" placeholder="09121234567" class="auth-input !ps-4" dir="ltr" />
                @error('phone')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>


<div>
    <label for="password" class="auth-label">رمز عبور</label>

    <div class="relative">
        <input
            id="password"
            type="password"
            name="password"
            required
            autocomplete="new-password"
            placeholder="••••••••"
            class="auth-input !ps-4 !pe-12"
        />

        <button
            type="button"
            onclick="togglePasswordVisibility('password', this)"
            class="absolute inset-y-0 left-3 flex items-center text-shop-muted transition-colors hover:text-shop-primary"
            aria-label="نمایش رمز عبور"
            aria-pressed="false"
        >
            <svg class="password-eye-show h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6 9.75-6 9.75 6 9.75 6-3.75 6-9.75 6-9.75-6-9.75-6z" />
                <circle cx="12" cy="12" r="2.5" />
            </svg>

            <svg class="password-eye-hide hidden h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.58 10.58a2 2 0 002.84 2.84M9.88 5.09A9.83 9.83 0 0112 4.5c6 0 9.75 6 9.75 6a17.6 17.6 0 01-3.08 3.82M6.23 6.23C3.75 7.9 2.25 10.5 2.25 10.5s3.75 6 9.75 6c1.02 0 1.96-.17 2.82-.44" />
            </svg>
        </button>
    </div>
</div>

<div>
    <label for="password_confirmation" class="auth-label">تکرار رمز عبور</label>

    <div class="relative">
        <input
            id="password_confirmation"
            type="password"
            name="password_confirmation"
            required
            autocomplete="new-password"
            placeholder="••••••••"
            class="auth-input !ps-4 !pe-12"
        />

        <button
            type="button"
            onclick="togglePasswordVisibility('password_confirmation', this)"
            class="absolute inset-y-0 left-3 flex items-center text-shop-muted transition-colors hover:text-shop-primary"
            aria-label="نمایش تکرار رمز عبور"
            aria-pressed="false"
        >
            <svg class="password-eye-show h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6 9.75-6 9.75 6 9.75 6-3.75 6-9.75 6-9.75-6-9.75-6z" />
                <circle cx="12" cy="12" r="2.5" />
            </svg>

            <svg class="password-eye-hide hidden h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.58 10.58a2 2 0 002.84 2.84M9.88 5.09A9.83 9.83 0 0112 4.5c6 0 9.75 6 9.75 6a17.6 17.6 0 01-3.08 3.82M6.23 6.23C3.75 7.9 2.25 10.5 2.25 10.5s3.75 6 9.75 6c1.02 0 1.96-.17 2.82-.44" />
            </svg>
        </button>
    </div>
</div>

<script>
    function togglePasswordVisibility(inputId, button) {
        const input = document.getElementById(inputId);

        if (!input) return;

        const isHidden = input.type === 'password';

        input.type = isHidden ? 'text' : 'password';

        button.querySelector('.password-eye-show').classList.toggle('hidden', isHidden);
        button.querySelector('.password-eye-hide').classList.toggle('hidden', !isHidden);

        button.setAttribute('aria-pressed', String(isHidden));
        button.setAttribute(
            'aria-label',
            isHidden ? 'مخفی کردن رمز عبور' : 'نمایش رمز عبور'
        );
    }
</script>


 
<label
    class="terms-accept-card group relative flex cursor-pointer items-start gap-3.5 rounded-2xl border p-4 sm:p-5 transition-all duration-300"
    :class="termsAccepted
        ? 'terms-accept-card--active'
        : 'terms-accept-card--idle'"
>
    {{-- Checkbox --}}
    <span class="terms-checkbox-wrap mt-0.5 relative flex h-6 w-6 shrink-0 items-center justify-center">
        <input
            type="checkbox"
            name="terms"
            value="1"
            x-model="termsAccepted"
            class="peer absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
        >

        <span
            class="terms-checkbox flex h-6 w-6 items-center justify-center rounded-lg border-2 transition-all duration-300"
            :class="termsAccepted
                ? 'border-teal-600 bg-teal-600 shadow-md shadow-teal-600/20'
                : 'border-gray-300 bg-white group-hover:border-teal-400'"
        >
            <svg
                class="h-4 w-4 text-white transition-all duration-200"
                :class="termsAccepted ? 'scale-100 opacity-100' : 'scale-50 opacity-0'"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                stroke-width="3"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M5 13l4 4L19 7"
                />
            </svg>
        </span>
    </span>

    {{-- Content --}}
    <span class="min-w-0 flex-1">
        <span class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-extrabold text-gray-800 transition-colors"
                  :class="termsAccepted ? 'text-teal-800' : 'group-hover:text-gray-900'">
                تأیید قوانین و مقررات
            </span>

            <span
                class="rounded-full px-2 py-0.5 text-[10px] font-bold transition-all duration-300"
                :class="termsAccepted
                    ? 'bg-teal-100 text-teal-700'
                    : 'bg-gray-100 text-gray-500'"
                x-text="termsAccepted ? 'تأیید شد' : 'ضروری'"
            ></span>
        </span>

        <span class="mt-1.5 block text-xs leading-6 text-gray-500 sm:text-sm">
            <a
                href="{{ route('pages.rules') }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 font-extrabold text-shop-primary underline decoration-teal-300 underline-offset-4 transition-colors hover:text-shop-accent"
                @click.stop
            >
                قوانین و مقررات انیبوم
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H18a1.5 1.5 0 011.5 1.5V12m-7.5-6l7.5 7.5M18 13.5V18a1.5 1.5 0 01-1.5 1.5H6A1.5 1.5 0 014.5 18V7.5A1.5 1.5 0 016 6h4.5"/>
                </svg>
            </a>
            را خوانده‌ام و با مفاد آن موافقم.
        </span>
    </span>

    {{-- Status icon --}}
    <span
        class="hidden sm:flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition-all duration-300"
        :class="termsAccepted
            ? 'bg-teal-100 text-teal-600'
            : 'bg-gray-100 text-gray-400'"
    >
        <svg x-show="!termsAccepted" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>

        <svg x-show="termsAccepted" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
        </svg>
    </span>
</label>

<style>
    .terms-accept-card {
        -webkit-tap-highlight-color: transparent;
    }

    .terms-accept-card--idle {
        border-color: #e5e7eb;
        background: linear-gradient(135deg, #ffffff, #f9fafb);
    }

    .terms-accept-card--idle:hover {
        border-color: #99e5d0;
        background: linear-gradient(135deg, #f0fdfa, #ffffff);
        box-shadow: 0 8px 24px rgba(13, 148, 136, .07);
        transform: translateY(-1px);
    }

    .terms-accept-card--active {
        border-color: #5eead4;
        background: linear-gradient(135deg, #f0fdfa, #f7fffd);
        box-shadow: 0 8px 25px rgba(13, 148, 136, .09);
    }

    .terms-accept-card:focus-within .terms-checkbox {
        outline: 3px solid rgba(13, 148, 136, .18);
        outline-offset: 3px;
    }

    @media (prefers-reduced-motion: reduce) {
        .terms-accept-card,
        .terms-accept-card * {
            transition-duration: .01ms !important;
        }
    }
</style>

            @error('terms')<p class="text-red-500 text-sm">{{ $message }}</p>@enderror

            <button
                type="submit"
                class="btn-primary w-full !py-3 !mt-2 transition disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="!termsAccepted"
            >
                ایجاد حساب
            </button>
            <p x-show="!termsAccepted" x-cloak class="text-center text-xs text-shop-muted">
                برای ادامه، ابتدا قوانین را بپذیرید.
            </p>
        </form>

        @if($otpEnabled)
            <div class="space-y-5" x-show="method === 'otp'" @if($defaultMethod === 'otp') style="display: block" @else x-cloak @endif>
                <form method="POST" action="{{ route('register.otp.send') }}" class="space-y-4" x-show="!otpSent" @if($otpSent) style="display: none" @endif>
                    @csrf

                    <div>
                        <label for="otp_reg_name" class="auth-label">نام و نام خانوادگی</label>
                        <input id="otp_reg_name" type="text" name="name" value="{{ old('name', session('otp_name')) }}" required autocomplete="name" class="auth-input !ps-4" />
                    </div>

                    @if($otpChannel === 'mobile')
                        <div>
                            <label for="otp_reg_phone" class="auth-label">شماره موبایل</label>
                            <input id="otp_reg_phone" type="text" name="phone" value="{{ old('phone', session('otp_phone', session('otp_destination'))) }}" required data-phone-input autocomplete="tel" placeholder="09121234567" class="auth-input !ps-4" dir="ltr" />
                        </div>
                        <div>
                            <label for="otp_reg_email" class="auth-label">ایمیل</label>
                            <input id="otp_reg_email" type="email" name="email" value="{{ old('email', session('otp_email')) }}" required autocomplete="email" placeholder="name@example.com" class="auth-input !ps-4" dir="ltr" />
                            <p class="mt-1 text-xs text-shop-muted">کد تایید به موبایل ارسال می‌شود؛ ایمیل برای حساب لازم است.</p>
                        </div>
                    @else
                        <div>
                            <label for="otp_reg_email" class="auth-label">ایمیل</label>
                            <input id="otp_reg_email" type="email" name="email" value="{{ old('email', session('otp_email', session('otp_destination'))) }}" required autocomplete="email" placeholder="name@example.com" class="auth-input !ps-4" dir="ltr" />
                            <p class="mt-1 text-xs text-shop-muted">کد تایید به این ایمیل ارسال می‌شود.</p>
                        </div>
                        <div>
                            <label for="otp_reg_phone" class="auth-label">شماره موبایل <span class="font-normal text-shop-muted">(اختیاری)</span></label>
                            <input id="otp_reg_phone" type="text" name="phone" value="{{ old('phone', session('otp_phone')) }}" data-phone-input autocomplete="tel" placeholder="09121234567" class="auth-input !ps-4" dir="ltr" />
                        </div>
                    @endif

 
<label
    class="terms-accept-card group relative flex cursor-pointer items-start gap-3.5 rounded-2xl border-2 p-4 transition-all duration-300"
    :class="termsAccepted
        ? 'is-accepted border-teal-500 bg-teal-50/60 shadow-sm shadow-teal-100'
        : 'border-gray-200 bg-gray-50/60 hover:border-teal-300 hover:bg-teal-50/30'"
>
    <span class="relative mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center">
        <input
            type="checkbox"
            name="terms"
            value="1"
            x-model="termsAccepted"
            class="peer absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
        >

        <span
            class="flex h-6 w-6 items-center justify-center rounded-lg border-2 border-gray-300 bg-white transition-all duration-200 peer-checked:scale-105 peer-checked:border-teal-600 peer-checked:bg-teal-600 peer-focus-visible:ring-4 peer-focus-visible:ring-teal-500/20"
        >
            <svg
                class="h-4 w-4 scale-0 text-white transition-transform duration-200 peer-checked:scale-100"
                :class="termsAccepted ? 'scale-100' : 'scale-0'"
                viewBox="0 0 20 20"
                fill="none"
                aria-hidden="true"
            >
                <path
                    d="M4.5 10.5L8.2 14L15.5 6.5"
                    stroke="currentColor"
                    stroke-width="2.2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </svg>
        </span>
    </span>

    <span class="min-w-0 flex-1">
        <span class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-extrabold text-gray-800">
                تأیید قوانین و مقررات
            </span>

            <span
                class="rounded-full px-2 py-0.5 text-[10px] font-bold transition-all duration-300"
                :class="termsAccepted
                    ? 'bg-teal-100 text-teal-700'
                    : 'bg-gray-200/80 text-gray-500'"
                x-text="termsAccepted ? 'تأیید شد' : 'ضروری'"
            ></span>
        </span>

        <span class="mt-1 block text-sm leading-7 text-gray-600">
            <a
                href="{{ route('pages.rules') }}"
                target="_blank"
                rel="noopener noreferrer"
                class="font-extrabold text-shop-primary underline decoration-teal-300 underline-offset-4 transition-colors hover:text-shop-accent"
                @click.stop
            >قوانین و مقررات انیبوم</a>
            را خوانده‌ام و با مفاد آن موافقم.
        </span>
    </span>

    <span
        class="mt-1 flex h-7 w-7 shrink-0 items-center justify-center rounded-full transition-all duration-300"
        :class="termsAccepted
            ? 'bg-teal-100 text-teal-600'
            : 'bg-gray-100 text-gray-400'"
    >
        <svg
            x-show="termsAccepted"
            x-cloak
            class="h-4 w-4"
            viewBox="0 0 20 20"
            fill="none"
            aria-hidden="true"
        >
            <path
                d="M4.5 10.5L8.2 14L15.5 6.5"
                stroke="currentColor"
                stroke-width="2.2"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
        </svg>

        <svg
            x-show="!termsAccepted"
            x-cloak
            class="h-4 w-4"
            viewBox="0 0 20 20"
            fill="none"
            aria-hidden="true"
        >
            <path
                d="M10 5V10M10 13.5V13.6"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
            />
            <circle cx="10" cy="10" r="8" stroke="currentColor" stroke-width="1.5"/>
        </svg>
    </span>
</label>

<style>
    .terms-accept-card {
        -webkit-tap-highlight-color: transparent;
    }

    .terms-accept-card:focus-within {
        outline: 3px solid rgba(13, 148, 136, 0.13);
        outline-offset: 3px;
    }

    .terms-accept-card.is-accepted {
        border-color: #14b8a6;
    }

    @media (prefers-reduced-motion: reduce) {
        .terms-accept-card,
        .terms-accept-card * {
            transition-duration: 0.01ms !important;
        }
    }
</style>

                    @error('terms')<p class="text-red-500 text-sm">{{ $message }}</p>@enderror

                    <button
                        type="submit"
                        class="btn-primary w-full !py-3 !mt-2 transition disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!termsAccepted"
                    >ارسال کد تایید</button>
                </form>

                <div class="space-y-5" x-show="otpSent" @if($otpSent) style="display: block" @else x-cloak @endif>
                    <form id="otp-register-verify" method="POST" action="{{ route('register.otp.verify') }}" class="space-y-4">
                        @csrf
                        @if($otpChannel === 'mobile')
                            <input type="hidden" name="phone" value="{{ old('phone', session('otp_destination')) }}">
                        @else
                            <input type="hidden" name="email" value="{{ old('email', session('otp_destination')) }}">
                        @endif

                        <p class="text-sm text-shop-muted">
                            کد به
                            <strong dir="ltr">{{ session('otp_destination_masked') }}</strong>
                            ارسال شد.
                        </p>

                        <x-auth-otp-debug :channel="$otpChannel" />

                        <div>
                            <label for="otp_reg_code" class="auth-label">کد ۶ رقمی</label>
                            <input id="otp_reg_code" type="text" name="code" inputmode="numeric" maxlength="6" required autofocus autocomplete="one-time-code" placeholder="------" value="{{ old('code', $otpDebugCode ?? '') }}" class="auth-input !ps-4 text-center tracking-[0.4em] font-mono text-lg" dir="ltr" />
                        </div>

                        <button type="submit" class="btn-primary w-full !py-3">تایید و ایجاد حساب</button>
                    </form>

                    <form id="otp-register-resend" method="POST" action="{{ route('register.otp.send') }}">
                        @csrf
                        <input type="hidden" name="name" value="{{ session('otp_name') }}">
                        <input type="hidden" name="email" value="{{ session('otp_email') }}">
                        <input type="hidden" name="phone" value="{{ session('otp_phone') }}">
                    </form>

                    <div class="flex items-center justify-between gap-3 text-sm">
                        <button type="button" class="font-bold text-shop-primary" @click="otpSent = false">ویرایش اطلاعات</button>
                        <button type="submit" form="otp-register-resend" class="font-bold text-shop-muted disabled:opacity-40" :disabled="cooldown > 0">
                            <span x-show="cooldown > 0">ارسال مجدد (<span x-text="cooldown"></span>)</span>
                            <span x-show="cooldown <= 0" x-cloak>ارسال مجدد کد</span>
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <p class="text-center text-sm text-shop-muted">
            قبلاً ثبت‌نام کرده‌اید؟
            <a href="{{ route('login') }}" class="font-bold text-shop-primary hover:text-shop-accent">ورود</a>
        </p>
    </div>
</x-guest-layout>
