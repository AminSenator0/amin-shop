<?php

namespace App\Services;

use App\Enums\WalletGateway;
use App\Support\StoreSettings;
use Illuminate\Http\Request;

/**
 * مدیر درگاه پرداخت آنلاین — سوییچ زرین‌پال / زیبال / جیبیت از تنظیمات فروشگاه.
 *
 * قانون مهم:
 * - شروع پرداخت → همیشه با درایور درگاه «فعال» (از تنظیمات)
 * - تایید پرداخت → همیشه با درایور «تشخیص‌داده‌شده از کال‌بک» یا «ستون method رکورد»
 *   (نه از تنظیمات — چون ممکن است وسط یک پرداخت، درگاه عوض شده باشد)
 *
 * پیش‌فرض درگاه زرین‌پال است؛ تا وقتی online_gateway در تنظیمات ذخیره نشده،
 * رفتار سایت دقیقاً مثل قبل است. هر مقدار نامشخص دیگری هم به زرین‌پال
 * برمی‌گردد تا سازگاری با داده‌های قدیمی حفظ شود.
 */
class GatewayManager
{
    public const ZARINPAL = 'zarinpal';
    public const ZIBAL = 'zibal';
    public const JIBIT = 'jibit';

    public function __construct(
        private ZarinpalService $zarinpal,
        private ZibalService $zibal,
        private JibitService $jibit,
    ) {}

    /**
     * درگاه فعال پرداخت آنلاین (از تنظیمات فروشگاه).
     */
    public function active(): string
    {
        return StoreSettings::onlineGateway();
    }

    /**
     * درایور درگاه فعال — API عمومی one-to-one با ZarinpalService دارد:
     * isConfigured / requestPayment / requestWalletPayment /
     * verifyPayment / verifyPaymentByRials / amountInRials
     */
    public function driver(): ZarinpalService|ZibalService|JibitService
    {
        return $this->driverFor($this->active());
    }

    /**
     * درایور یک درگاه مشخص (مثلاً از روی ستون method یک رکورد قدیمی).
     * مقادیر نامشخص → زرین‌پال (سازگاری با داده‌های قدیمی).
     */
    public function driverFor(string $gateway): ZarinpalService|ZibalService|JibitService
    {
        return match ($gateway) {
            self::ZIBAL  => $this->zibal,
            self::JIBIT  => $this->jibit,
            default      => $this->zarinpal,
        };
    }

    public function isConfigured(): bool
    {
        return $this->driver()->isConfigured();
    }

    public function label(): string
    {
        return $this->labelFor($this->driver());
    }

    public function labelFor(ZarinpalService|ZibalService|JibitService $driver): string
    {
        return match (true) {
            $driver instanceof ZibalService  => 'زیبال',
            $driver instanceof JibitService  => 'جیبیت',
            default                          => 'زرین‌پال',
        };
    }

    /**
     * مقدار enum برای ستون gateway کیف پول.
     */
    public function walletGateway(): WalletGateway
    {
        return $this->walletGatewayFor($this->driver());
    }

    public function walletGatewayFor(ZarinpalService|ZibalService|JibitService $driver): WalletGateway
    {
        return match (true) {
            $driver instanceof ZibalService  => WalletGateway::Zibal,
            $driver instanceof JibitService  => WalletGateway::Jibit,
            default                          => WalletGateway::Zarinpal,
        };
    }

    /**
     * تشخیص درگاه از روی پارامترهای کال‌بک (نه تنظیمات!):
     * زرین‌پال → Authority، زیبال → trackId، جیبیت → مارکر gateway=jibit
     * (مارکر برای قطعیت کامل؛ چون نام پارامترهای برگشتی جیبیت در
     * مستندات صریح نیامده است).
     */
    public function detectFromCallback(Request $request): ZarinpalService|ZibalService|JibitService|null
    {
        if ($request->query('gateway') === self::JIBIT) {
            return $this->jibit;
        }

        if (filled($request->query('Authority'))) {
            return $this->zarinpal;
        }

        if (filled($request->query('trackId'))) {
            return $this->zibal;
        }

        return null;
    }
}