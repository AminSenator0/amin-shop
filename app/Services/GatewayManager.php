<?php

namespace App\Services;

use App\Enums\WalletGateway;
use App\Support\StoreSettings;
use Illuminate\Http\Request;

/**
 * مدیر درگاه پرداخت آنلاین — سوییچ زرین‌پال / زیبال از تنظیمات فروشگاه.
 *
 * قانون مهم:
 * - شروع پرداخت → همیشه با درایور درگاه «فعال» (از تنظیمات)
 * - تایید پرداخت → همیشه با درایور «تشخیص‌داده‌شده از کال‌بک» یا «ستون method رکورد»
 *   (نه از تنظیمات — چون ممکن است وسط یک پرداخت، درگاه عوض شده باشد)
 *
 * پیش‌فرض درگاه زرین‌پال است؛ تا وقتی online_gateway در تنظیمات ذخیره نشده،
 * رفتار سایت دقیقاً مثل قبل است.
 */
class GatewayManager
{
    public const ZARINPAL = 'zarinpal';
    public const ZIBAL = 'zibal';

    public function __construct(
        private ZarinpalService $zarinpal,
        private ZibalService $zibal,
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
    public function driver(): ZarinpalService|ZibalService
    {
        return $this->driverFor($this->active());
    }

    /**
     * درایور یک درگاه مشخص (مثلاً از روی ستون method یک رکورد قدیمی).
     */
    public function driverFor(string $gateway): ZarinpalService|ZibalService
    {
        return $gateway === self::ZIBAL ? $this->zibal : $this->zarinpal;
    }

    public function isConfigured(): bool
    {
        return $this->driver()->isConfigured();
    }

    public function label(): string
    {
        return $this->labelFor($this->driver());
    }

    public function labelFor(ZarinpalService|ZibalService $driver): string
    {
        return $driver instanceof ZibalService ? 'زیبال' : 'زرین‌پال';
    }

    /**
     * مقدار enum برای ستون gateway کیف پول.
     */
    public function walletGateway(): WalletGateway
    {
        return $this->walletGatewayFor($this->driver());
    }

    public function walletGatewayFor(ZarinpalService|ZibalService $driver): WalletGateway
    {
        return $driver instanceof ZibalService ? WalletGateway::Zibal : WalletGateway::Zarinpal;
    }

    /**
     * تشخیص درگاه از روی پارامترهای کال‌بک (نه تنظیمات!):
     * زرین‌پال → Authority، زیبال → trackId.
     */
    public function detectFromCallback(Request $request): ZarinpalService|ZibalService|null
    {
        if (filled($request->query('Authority'))) {
            return $this->zarinpal;
        }

        if (filled($request->query('trackId'))) {
            return $this->zibal;
        }

        return null;
    }
}