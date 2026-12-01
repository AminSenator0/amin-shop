<?php

namespace App\Services;

use App\Models\Order;
use App\Models\WalletDeposit;
use App\Support\StoreSettings;
use Illuminate\Support\Facades\Http;

/**
 * درگاه پرداخت زیبال (REST API v1)
 * مستندات: https://help.zibal.ir/ipg/
 *
 * نکته: واحد مبلغ در API زیبال «ریال» است (مثل زرین‌پال).
 * شناسه تراکنش زیبال trackId است و برای سازگاری با ساختار فعلی
 * در همان ستون payment_authority / authority ذخیره می‌شود
 * (هیچ تغییری در دیتابیس لازم نیست).
 */
class ZibalService
{
    private const API_BASE_URL = 'https://gateway.zibal.ir';

    // حداقل مبلغ مجاز طبق مستندات زیبال (کد خطای 105)
    private const MIN_AMOUNT_RIALS = 1000;

    public function isConfigured(): bool
    {
        return $this->merchantKey() !== '';
    }

    public function isSandbox(): bool
    {
        return filter_var(StoreSettings::get('zibal_sandbox', '0'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * درخواست پرداخت برای سفارش (مبلغ سفارش: تومان → ریال تبدیل می‌شود).
     * خروجی سازگار با ZarinpalService: کلید authority = trackId زیبال.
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
            orderId: (string) $order->order_number,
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
            orderId: 'WALLET-'.$deposit->id,
            mobile: $deposit->user?->phone ? (string) $deposit->user->phone : null,
        );
    }

    /**
     * تایید پرداخت (ورودی: تومان).
     */
    public function verifyPayment(string $trackId, int $amountToman): array
    {
        return $this->verify($trackId, $this->amountInRials($amountToman));
    }

    /**
     * تایید پرداخت (ورودی: ریال — بدون تبدیل).
     */
    public function verifyPaymentByRials(string $trackId, int $amountRials): array
    {
        return $this->verify($trackId, $amountRials);
    }

    public function amountInRials(int $amountInStoreCurrency): int
    {
        return StoreSettings::zarinpalAmountInRials($amountInStoreCurrency);
    }

    // ─────────────────────────────────────────────
    //  بخش خصوصی
    // ─────────────────────────────────────────────

    private function requestGatewayPayment(int $amountRials, string $description, string $callbackUrl, ?string $orderId, ?string $mobile): array
    {
        if ($amountRials < self::MIN_AMOUNT_RIALS) {
            throw new \RuntimeException('حداقل مبلغ قابل پرداخت از طریق زیبال ۱٬۰۰۰ ریال است.');
        }

        if (! str_starts_with($callbackUrl, 'http://') && ! str_starts_with($callbackUrl, 'https://')) {
            throw new \RuntimeException('آدرس بازگشت (callback) زیبال نامعتبر است؛ باید با http یا https شروع شود.');
        }

        $payload = [
            'amount'      => $amountRials,
            'callbackUrl' => $callbackUrl,
            'description' => $description,
        ];

        if ($orderId) {
            $payload['orderId'] = $orderId;
        }

        if ($mobile) {
            $payload['mobile'] = $mobile;
        }

        $result = $this->post('/v1/request', $payload);

        // طبق مستندات: result=100 یعنی موفق
        if ((int) ($result['result'] ?? 0) !== 100 || empty($result['trackId'])) {
            throw new \RuntimeException($this->resultMessage($result, 'خطا در ایجاد درخواست پرداخت زیبال.'));
        }

        $trackId = (string) $result['trackId'];

        return [
            'authority'    => $trackId, // سازگاری با ستون payment_authority فعلی
            'redirect_url' => self::API_BASE_URL.'/start/'.$trackId,
        ];
    }

    private function verify(string $trackId, ?int $expectedAmountRials): array
    {
        $trackId = trim($trackId);

        if ($trackId === '' || ! ctype_digit($trackId)) {
            throw new \RuntimeException('شناسه پیگیری (trackId) نامعتبر است.');
        }

        if ($expectedAmountRials !== null && $expectedAmountRials < 1) {
            throw new \RuntimeException('مبلغ برای تایید پرداخت نامعتبر است.');
        }

        $result = $this->post('/v1/verify', ['trackId' => (int) $trackId]);

        $code = (int) ($result['result'] ?? 0);

        // طبق مستندات: 100 = تایید موفق، 201 = قبلاً تایید شده
        if (! in_array($code, [100, 201], true)) {
            throw new \RuntimeException($this->resultMessage($result, 'تایید پرداخت ناموفق بود.'));
        }

        // ⚠️ کنترل مبلغ فقط وقتی که زیبال فیلد amount را برگردانده باشد —
        // سندباکس زیبال گاهی پاسخ مینیمال می‌دهد (فقط result + message)
        if ($code === 100
            && $expectedAmountRials !== null
            && array_key_exists('amount', $result)
            && (int) $result['amount'] !== $expectedAmountRials) {
            throw new \RuntimeException('مغایرت مبلغ پرداخت‌شده با مبلغ سفارش.');
        }

        return [
            'code'             => $code,
            // سندباکس refNumber نمی‌فرستد؛ برای جلوگیری از گیر کردن جریان، trackId جایگزین می‌شود
            'ref_id'           => $result['refNumber'] ?? ('ZBL-'.$trackId),
            'card_pan'         => $result['cardNumber'] ?? null,
            'already_verified' => $code === 201,
        ];
    }

    private function post(string $path, array $payload): array
    {
        $merchant = $this->merchantKey();

        if ($merchant === '') {
            throw new \RuntimeException('درگاه زیبال پیکربندی نشده است. مرچنت‌کد زیبال را از پنل مدیریت وارد کنید یا حالت تست (Sandbox) را فعال کنید.');
        }

        $payload['merchant'] = $merchant;

        $response = Http::acceptJson()
            ->asJson()
            ->timeout(30)
            ->post(self::API_BASE_URL.$path, $payload);

        if (! $response->successful() && empty($response->json())) {
            throw new \RuntimeException('خطا در اتصال به درگاه پرداخت زیبال.');
        }

        return $response->json() ?? [];
    }

    /**
     * آدرس کامل callback سفارش‌ها (همان پترن ZarinpalService).
     */
    private function orderCallbackUrl(): string
    {
        $path = route('payment.callback', absolute: false);

        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        return StoreSettings::zarinpalCallbackBaseUrl().$path;
    }

    /**
     * آدرس کامل callback کیف پول.
     */
    private function walletCallbackUrl(): string
    {
        $path = route('wallet.callback', absolute: false);

        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        return StoreSettings::zarinpalCallbackBaseUrl().$path;
    }

    private function merchantKey(): string
    {
        $merchant = trim((string) StoreSettings::get('zibal_merchant_id', ''));

        if ($merchant !== '') {
            return $merchant;
        }

        // حساب تست رسمی زیبال طبق مستندات: merchant = zibal
        if ($this->isSandbox()) {
            return 'zibal';
        }

        return '';
    }

    private function resultMessage(array $result, string $fallback): string
    {
        $descriptions = [
            102 => 'درگاه (merchant) یافت نشد.',
            103 => 'درگاه زیبال غیرفعال است.',
            104 => 'درگاه زیبال نامعتبر است.',
            105 => 'مبلغ باید حداقل ۱٬۰۰۰ ریال باشد.',
            106 => 'آدرس بازگشت (callback) نامعتبر است.',
            113 => 'مبلغ تراکنش از سقف مجاز بیشتر است.',
            115 => 'IP سرور در پنل زیبال ثبت نشده است.',
            201 => 'این تراکنش قبلاً تایید شده است.',
            202 => 'سفارش پرداخت نشده یا ناموفق بوده است.',
            203 => 'شناسه پیگیری (trackId) نامعتبر است.',
        ];

        $code = (int) ($result['result'] ?? 0);

        if (isset($result['description']) && is_string($result['description']) && $result['description'] !== '') {
            return $result['description'];
        }

        return $descriptions[$code] ?? $fallback;
    }
}