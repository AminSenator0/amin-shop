<?php

namespace App\Services;

use App\Models\Order;
use App\Models\WalletDeposit;
use App\Support\StoreSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * درگاه پرداخت جیبیت (PPG API v3)
 * مستندات: https://developers.jibit.ir/internet-payment-gateway
 *
 * نکته‌ها:
 * - واحد مبلغ «ریال» است.
 * - احراز هویت با apiKey + secretKey و دریافت توکن Bearer انجام می‌شود
 *   (توکن در کش نگه داشته می‌شود و با 401 به‌صورت خودکار بازسازی می‌شود).
 * - شناسه تراکنش = purchaseId (نسخه رشته‌ای purchaseIdStr) که برای
 *   سازگاری با ساختار فعلی در همان ستون payment_authority ذخیره می‌شود
 *   (هیچ تغییری در دیتابیس لازم نیست).
 * - ویژگی انتقال کارمزد به مشتری (wage): اگر تنظیم
 *   jibit_pass_fee_to_customer فعال باشد، کارمزد دقیق از
 *   /purchases/fee استعلام و به‌عنوان wage روی خرید اعمال می‌شود.
 */
class JibitService
{
    private const DEFAULT_BASE_URL = 'https://napi.jibit.ir/ppg';

    // حداقل مبلغ مجاز طبق مستندات جیبیت
    private const MIN_AMOUNT_RIALS = 5000;

    // حداکثر درصد مجاز wage طبق مستندات (۱۵٪ مبلغ خرید)
    private const MAX_WAGE_PERCENT = 0.15;

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->secretKey() !== '';
    }

    /**
     * درخواست پرداخت برای سفارش (مبلغ سفارش: تومان → ریال تبدیل می‌شود).
     * خروجی سازگار با ZarinpalService/ZibalService: کلید authority = purchaseId جیبیت.
     */
    public function requestPayment(Order $order, ?int $customAmountToman = null): array
    {
        $order->loadMissing('user');

        $mobile = data_get($order->shipping_address, 'phone')
            ?: $order->user?->phone;

        return $this->requestGatewayPayment(
            amountRials: $this->amountInRials($customAmountToman ?? (int) $order->gatewayPayable()),
            description: "سفارش {$order->order_number}",
            callbackUrl: $this->orderCallbackUrl(),
           clientReferenceNumber: $order->order_number.'-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(6)),
            mobile: $mobile ? (string) $mobile : null,
        );
    }

    /**
     * درخواست پرداخت برای شارژ کیف پول.
     * ⚠️ مبلغ deposit قبلاً به ریال است — تبدیل واحد انجام نمی‌شود.
     */
    public function requestWalletPayment(WalletDeposit $deposit): array
    {
        $deposit->loadMissing('user');

        return $this->requestGatewayPayment(
            amountRials: $this->amountInRials((int) $deposit->amount),
            description: 'شارژ کیف پول',
            callbackUrl: $this->walletCallbackUrl(),
           clientReferenceNumber: 'WALLET-'.$deposit->id.'-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(6)),
            mobile: $deposit->user?->phone ? (string) $deposit->user->phone : null,
        );
    }

    /**
     * تایید پرداخت (ورودی: تومان).
     */
    public function verifyPayment(string $purchaseId, int $amountToman): array
    {
        return $this->verify($purchaseId, $this->amountInRials($amountToman));
    }

    /**
     * تایید پرداخت (ورودی: ریال — بدون تبدیل).
     */
    public function verifyPaymentByRials(string $purchaseId, int $amountRials): array
    {
        return $this->verify($purchaseId, $amountRials);
    }

    public function amountInRials(int $amountInStoreCurrency): int
    {
        return StoreSettings::zarinpalAmountInRials($amountInStoreCurrency);
    }

    // ─────────────────────────────────────────────
    //  بخش خصوصی
    // ─────────────────────────────────────────────

    private function requestGatewayPayment(
        int $amountRials,
        string $description,
        string $callbackUrl,
        string $clientReferenceNumber,
        ?string $mobile
    ): array {
        if ($amountRials < self::MIN_AMOUNT_RIALS) {
            throw new \RuntimeException('حداقل مبلغ قابل پرداخت از طریق جیبیت ۵٬۰۰۰ ریال است.');
        }

        if (! str_starts_with($callbackUrl, 'http://') && ! str_starts_with($callbackUrl, 'https://')) {
            throw new \RuntimeException('آدرس بازگشت (callback) جیبیت نامعتبر است؛ باید با http یا https شروع شود.');
        }

        $wage = $this->wageFor($amountRials);

        $payload = [
            'amount'                => $amountRials,
            'wage'                  => $wage,
            'currency'              => 'IRR',
            'clientReferenceNumber' => $clientReferenceNumber,
            'callbackUrl'           => $callbackUrl,
            'description'           => mb_substr($description, 0, 256),
        ];

        if ($mobile) {
            // تکمیل خودکار فرم پرداخت در PSP با شماره موبایل
            $payload['payerMobileNumber'] = $mobile;
        }

        $result = $this->request('post', '/v3/purchases', $payload);

        $purchaseIdStr = (string) ($result['purchaseIdStr'] ?? '');
        $redirectUrl   = (string) ($result['pspSwitchingUrl'] ?? '');

        if ($purchaseIdStr === '' || $redirectUrl === '') {
            throw new \RuntimeException($this->errorMessage($result, 'خطا در ایجاد درخواست پرداخت جیبیت.'));
        }

        return [
            'authority'    => $purchaseIdStr, // سازگاری با ستون payment_authority فعلی
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * استعلام و محاسبه کارمزد انتقالی به مشتری (wage).
     * اگر تنظیم مربوطه فعال نباشد یا استعلام با خطا مواجه شود، ۰ برمی‌گردد
     * تا جریان پرداخت هرگز بلاک نشود.
     */
    private function wageFor(int $amountRials): int
    {
        if (! filter_var(StoreSettings::get('jibit_pass_fee_to_customer', '0'), FILTER_VALIDATE_BOOLEAN)) {
            return 0;
        }

        try {
            $quote = $this->request('post', '/v3/purchases/fee', [
                'amount' => $amountRials,
                'wage'   => 0,
            ]);

            $wage = (int) ($quote['totalFee'] ?? 0);

            if ($wage < 1) {
                return 0;
            }

            // طبق مستندات، wage نمی‌تواند بیشتر از ۱۵٪ مبلغ خرید باشد
            $maxWage = (int) floor($amountRials * self::MAX_WAGE_PERCENT);

            return min($wage, $maxWage);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Jibit] fee quote failed, wage=0: '.$e->getMessage());
            return 0;
        }
    }

    private function verify(string $purchaseId, ?int $expectedAmountRials): array
    {
        $purchaseId = trim($purchaseId);

        if ($purchaseId === '' || ! ctype_digit($purchaseId)) {
            throw new \RuntimeException('شناسه خرید (purchaseId) نامعتبر است.');
        }

        $result = $this->request('post', '/v3/purchases/'.$purchaseId.'/verify');

        $status = (string) ($result['status'] ?? '');

        // فقط این دو وضعیت مجازند — هر مقدار دیگری (از جمله خالی/ناشناخته) رد می‌شود
        if (! in_array($status, ['SUCCESSFUL', 'ALREADY_VERIFIED'], true)) {
            $messages = [
                'FAILED'         => 'تایید پرداخت ناموفق بود و مبلغ به حساب پرداخت‌کننده برمی‌گردد.',
                'NOT_VERIFIABLE' => 'این پرداخت آماده تایید نیست (NOT_VERIFIABLE).',
                'UNKNOWN'        => 'نتیجه تایید نامشخص است (UNKNOWN)؛ لطفاً کمی بعد دوباره تلاش کنید.',
            ];

            throw new \RuntimeException($messages[$status] ?? "وضعیت تایید پرداخت نامعتبر است ({$status}).");
        }

        $alreadyVerified = $status === 'ALREADY_VERIFIED';

        // جزئیات خرید برای هر دو حالت لازم است: کنترل مبلغ + شماره کارت/RRN
        // ⚠️ fail-closed: اگر جزئیات دریافت نشد، پرداخت تایید نمی‌شود (امنیت مبلغ)
        $details = $this->purchaseDetails($purchaseId);

        if ($details === null) {
            throw new \RuntimeException('دریافت جزئیات خرید از جیبیت ناموفق بود؛ پرداخت برای اطمینان تایید نشد. لطفاً دوباره تلاش کنید.');
        }

        if ($expectedAmountRials !== null && $expectedAmountRials >= 1
            && (int) ($details['amount'] ?? 0) !== $expectedAmountRials) {
            throw new \RuntimeException('مغایرت مبلغ پرداخت‌شده با مبلغ سفارش.');
        }

        return [
            'code'             => $alreadyVerified ? 201 : 100,
            'ref_id'           => (string) ($details['pspRrn'] ?? ('JBT-'.$purchaseId)),
            'card_pan'         => $details['pspMaskedCardNumber'] ?? null,
            'already_verified' => $alreadyVerified,
        ];
    }
    /**
     * دریافت جزئیات خرید (شماره کارت پنهان‌شده، مبلغ، شاپرک RRN) —
     * در صورت خطا، null برمی‌گردد تا جریان تایید مختل نشود.
     */
    private function purchaseDetails(string $purchaseId): ?array
    {
        try {
            $result = $this->request('get', '/v3/purchases', [
                'criteria' => [
                    'purchaseId' => (int) $purchaseId,
                ],
            ]);

            $element = $result['elements'][0] ?? null;

            return is_array($element) ? $element : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ─────────────────────────────────────────────
    //  توکن و ارتباط با API
    // ─────────────────────────────────────────────

    /**
     * درخواست احرازشده به API جیبیت.
     * توکن را از کش می‌خواند؛ اگر منقضی شده باشد (401) یک بار
     * توکن جدید می‌گیرد و درخواست را تکرار می‌کند.
     */
    private function request(string $method, string $path, array $payload = [], bool $retried = false): array
    {
        $cacheKey = $this->tokenCacheKey();
        $token    = Cache::get($cacheKey);

        if (! is_string($token) || $token === '') {
            $token = $this->generateTokens($cacheKey);
        }

        $fullUrl = $this->baseUrl().$path;

        $http = Http::acceptJson()
            ->asJson()
            ->timeout(30)
            ->withToken($token);

        $response = $method === 'get'
            ? $http->get($fullUrl, $payload)
            : $http->post($fullUrl, $payload);

        $result = $response->json() ?? [];

        // توکن منقضی شده → بازسازی توکن و یک بار تکرار درخواست
        if ($this->isAuthError($response, $result)) {
            if ($retried) {
                throw new \RuntimeException('احراز هویت با درگاه جیبیت ناموفق بود؛ کلیدهای API را بررسی کنید.');
            }

            Cache::forget($cacheKey);
            $this->generateTokens($cacheKey);

            return $this->request($method, $path, $payload, true);
        }

        if (! $response->successful() && empty($result)) {
            throw new \RuntimeException('خطا در اتصال به درگاه پرداخت جیبیت.');
        }

        if (! $response->successful()) {
            throw new \RuntimeException($this->errorMessage($result, 'درگاه جیبیت با خطا پاسخ داد.'));
        }

        return $result;
    }

    private function generateTokens(string $cacheKey): string
    {
        $response = Http::acceptJson()
            ->asJson()
            ->timeout(30)
            ->post($this->baseUrl().'/v3/tokens', [
                'apiKey'    => $this->apiKey(),
                'secretKey' => $this->secretKey(),
            ]);

        $result = $response->json() ?? [];

        $accessToken  = (string) ($result['accessToken'] ?? '');
        $refreshToken = (string) ($result['refreshToken'] ?? '');

        if (! $response->successful() || $accessToken === '') {
            throw new \RuntimeException($this->errorMessage($result, 'دریافت توکن از جیبیت ناموفق بود؛ کلیدهای API را بررسی کنید.'));
        }

        // نگه‌داری توکن تا ۲۰ ساعت (اعتبار رسمی حدود ۲۴ ساعت است)
        Cache::put($cacheKey, $accessToken, now()->addHours(20));

        // refreshToken برای استفاده‌های آینده (تمدید صریح) نگه داشته می‌شود
        Cache::put($cacheKey.':refresh', $refreshToken, now()->addHours(40));

        return $accessToken;
    }

    private function isAuthError(\Illuminate\Http\Client\Response $response, array $result): bool
    {
        if ($response->status() === 401) {
            return true;
        }

        $codes = array_column($result['errors'] ?? [], 'code');

        return in_array('security.auth_required', $codes, true)
            || in_array('token.verification_failed', $codes, true);
    }

    private function errorMessage(array $result, string $fallback): string
    {
        $error = $result['errors'][0] ?? null;

        if (is_array($error) && ! empty($error['message'])) {
            return (string) $error['message'];
        }

        $code = is_array($error) ? (string) ($error['code'] ?? '') : '';

        $messages = [
            'client.not_active'                    => 'درگاه جیبیت غیرفعال است.',
            'security.bad_credentials'             => 'کلیدهای API جیبیت نامعتبر است.',
            'ip.not_trusted'                       => 'آی‌پی سرور در پنل جیبیت ثبت نشده است.',
            'amount.not_enough'                    => 'حداقل مبلغ قابل پرداخت ۵٬۰۰۰ ریال است.',
            'callbackUrl.domain_not_in_whitelist'    => 'دامنه آدرس بازگشت در پنل جیبیت ثبت نشده است.',
            'clientReferenceNumber.duplicated'     => 'شماره مرجع سفارش تکراری است.',
            'purchase.not_found'                   => 'خرید مورد نظر در جیبیت یافت نشد.',
            'purchase.invalid_state'               => 'وضعیت این خرید برای تایید نامعتبر است.',
            'payment.already_verified'             => 'این پرداخت قبلاً تایید شده است.',
        ];

        return $messages[$code] ?? ($code !== '' ? "خطای جیبیت: {$code}" : $fallback);
    }

    // ─────────────────────────────────────────────
    //  تنظیمات و آدرس‌ها
    // ─────────────────────────────────────────────

    private function apiKey(): string
    {
        return trim((string) StoreSettings::get('jibit_api_key', ''));
    }

    private function secretKey(): string
    {
        return trim((string) StoreSettings::get('jibit_secret_key', ''));
    }

    /**
     * امکان تغییر آدرس پایه (مثلاً برای محیط تست جدا) از طریق تنظیمات —
     * اگر خالی باشد آدرس رسمی استفاده می‌شود.
     */
    private function baseUrl(): string
    {
        $base = rtrim(trim((string) StoreSettings::get('jibit_base_url', '')), '/');

        return $base !== '' ? $base : self::DEFAULT_BASE_URL;
    }

    private function tokenCacheKey(): string
    {
        return 'jibit_token_'.md5($this->apiKey().':'.$this->secretKey());
    }

    private function orderCallbackUrl(): string
    {
        $path = route('payment.callback', absolute: false);

        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        return StoreSettings::zarinpalCallbackBaseUrl().$path.'?gateway=jibit';
    }

    private function walletCallbackUrl(): string
    {
        $path = route('wallet.callback', absolute: false);

        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        return StoreSettings::zarinpalCallbackBaseUrl().$path.'?gateway=jibit';
    }
}