<?php

namespace App\Http\Middleware;

use App\Enums\LogAction;
use App\Enums\LogSeverity;
use App\Services\AuditLogService;
use App\Services\SecurityAlertService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuditLogMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AuditLogService::isIpBlocked()) {
            abort(403, 'دسترسی از این آی‌پی موقتاً محدود شده است.');
        }

        $path = $request->path();
        $method = $request->method();

        // Capture logout user BEFORE processing
        $isLogout = $path === 'logout' && $method === 'POST';
        $logoutUserId = $isLogout ? Auth::id() : null;
        $logoutUserEmail = $isLogout ? (Auth::user()?->email ?? 'unknown') : null;

        // ── تشخیص درگاه از روی پارامترهای کال‌بک (قبل از پردازش) ──
        $isPaymentCallback = in_array($path, ['payment/callback', 'wallet/callback'], true);

        $callbackAuthority = '';
        $callbackIsSuccess = false;
        if ($isPaymentCallback) {
            $callbackAuthority = (string) (
                $request->input('Authority')
                ?: $request->input('trackId')
                ?: $request->input('purchaseId')
                ?: $request->input('orderId')
                ?: ''
            );

            $statusRaw = strtoupper((string) $request->input('status', ''));
            $callbackIsSuccess = $request->input('Status') === 'OK'
                || $request->input('success') === '1'
                || in_array($statusRaw, ['READY_TO_VERIFY', 'SUCCESS', 'SUCCESSFUL'], true);
        }

        // ── شناسه سفارش (برای لاگ‌های ادمین و شروع پرداخت) ──
        $adminOrderId = null;
        if (str_starts_with($path, 'admin/orders/')) {
            $adminOrderId = explode('/', $path)[2] ?? null;
        }

        // ── capture وضعیت BEFORE (فقط وقتی لازمه) ──
        $settingsBefore = [];
        if ($method === 'PUT' && $path === 'admin/settings' && Auth::check()) {
            $settingsBefore = $this->captureSettings();
        }

        $orderBefore = null;
        if ($adminOrderId && $method === 'PATCH') {
            $orderBefore = \App\Models\Order::find($adminOrderId);
        }

        $response = $next($request);

        // ═══════════════════════════════════════════════
        // LOGIN / LOGOUT
        // ═══════════════════════════════════════════════
        if (($path === 'login' || $path === 'admin/login') && $method === 'POST') {
            $this->handleLogin($request, $response);
        }

        if ($isLogout && $logoutUserId) {
            $this->logLogout($logoutUserId, $logoutUserEmail, $request);
        }

        // ═══════════════════════════════════════════════
        // PASSWORD CHANGE (when logged in)
        // ═══════════════════════════════════════════════
        if ($method === 'PUT' && str_contains($path, 'password') && Auth::check()) {
            if ($response->isRedirect() || $response->isSuccessful()) {
                $this->logPasswordChanged(Auth::user(), $request);
            }
        }

        // ═══════════════════════════════════════════════
        // FORGOT PASSWORD REQUEST
        // ═══════════════════════════════════════════════
        if ($method === 'POST' && str_contains($path, 'forgot-password')) {
            $email = $request->input('email', 'unknown');
            AuditLogService::log(
                LogAction::FORGOT_PASSWORD_REQUESTED,
                null,
                ['email' => $email],
                severity: LogSeverity::WARNING
            );
        }

        // ═══════════════════════════════════════════════
        // PAYMENT START (شروع پرداخت از صفحه سفارش)
        // ═══════════════════════════════════════════════
        if (str_starts_with($path, 'checkout/payment/') && $method === 'POST') {
            $orderId = basename($path);
            AuditLogService::log(
                LogAction::PAYMENT_STARTED,
                Auth::id(),
                ['order_id' => $orderId, 'gateway' => \App\Services\GatewayManager::active()],
                severity: LogSeverity::INFO
            );
        }

        // ═══════════════════════════════════════════════
        // PAYMENT CALLBACK (زرین‌پال / زیبال / جیبیت + کیف پول)
        // ═══════════════════════════════════════════════
        if ($isPaymentCallback) {
            AuditLogService::log(
                LogAction::PAYMENT_CALLBACK,
                Auth::id(),
                [
                    'authority' => $callbackAuthority,
                    'status' => $callbackIsSuccess ? 'success' : 'failed',
                    'wallet' => $path === 'wallet/callback',
                ],
                severity: $callbackIsSuccess ? LogSeverity::INFO : LogSeverity::WARNING
            );
        }

        // ═══════════════════════════════════════════════
        // ADMIN ORDER ACTIONS
        // ═══════════════════════════════════════════════
        if ($adminOrderId && $method === 'PATCH') {
            if (str_contains($path, '/status') && ! str_contains($path, '/payment-status')) {
                AuditLogService::log(
                    LogAction::ORDER_STATUS_CHANGED,
                    Auth::id(),
                    [
                        'order_id' => $adminOrderId,
                        'old_status' => $orderBefore?->status?->value ?? null,
                        'new_status' => $request->input('status'),
                    ],
                    severity: LogSeverity::INFO
                );
            }

            if (str_contains($path, '/payment-status')) {
                AuditLogService::log(
                    LogAction::PAYMENT_STATUS_MANUAL,
                    Auth::id(),
                    [
                        'order_id' => $adminOrderId,
                        'old_payment_status' => $orderBefore?->payment_status?->value ?? null,
                        'new_payment_status' => $request->input('payment_status'),
                    ],
                    severity: LogSeverity::HIGH
                );
            }
        }

        if ($adminOrderId && $method === 'POST' && str_contains($path, '/cancel')) {
            AuditLogService::log(
                LogAction::ORDER_CANCELLED,
                Auth::id(),
                ['order_id' => $adminOrderId],
                severity: LogSeverity::HIGH
            );
        }

        // ═══════════════════════════════════════════════
        // RESET PASSWORD
        // ═══════════════════════════════════════════════
        if ($method === 'POST' && str_contains($path, 'reset-password')) {
            $email = $request->input('email', 'unknown');
            if ($response->isRedirect() || $response->isSuccessful()) {
                AuditLogService::log(
                    LogAction::RESET_PASSWORD_SUCCESS,
                    null,
                    ['email' => $email],
                    severity: LogSeverity::INFO
                );
            }
        }

        // ═══════════════════════════════════════════════
        // STORE SETTINGS UPDATE
        // ═══════════════════════════════════════════════
        if ($method === 'PUT' && $path === 'admin/settings' && Auth::check()) {
            if ($response->isRedirect() || $response->isSuccessful()) {
                $this->logSettingsUpdate($request, $settingsBefore);
            }
        }

        // ═══════════════════════════════════════════════
        // LOGIN SUCCESS (via PostAuthAuditMiddleware)
        // ═══════════════════════════════════════════════
        if (Auth::check() && session()->has('audit_login_pending')) {
            $loginData = session()->pull('audit_login_pending');
            $this->logLoginSuccessFromSession($loginData);
        }

        if ($response->getStatusCode() >= 400) {
            $this->logErrorResponse($request, $response);
        }

        return $response;
    }

    private function handleLogin(Request $request, Response $response): void
    {
        $email = $request->input('email', 'unknown');
        $ip = $request->ip();
        $path = $request->path();
        $location = $response->headers->get('Location', '');
        $isFailed = str_contains($location, 'login');
        $isAdmin = $path === 'admin/login';

        if (! $isFailed && $response->isRedirect()) {
            session(['audit_login_pending' => [
                'email' => $email,
                'ip' => $ip,
                'is_admin' => $isAdmin,
            ]]);
        } else {
            $this->logLoginFailed($email, $ip, $isAdmin);
        }
    }

    private function logLoginSuccessFromSession(array $data): void
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return;
            }

            $isAdmin = $data['is_admin'] ?? (method_exists($user, 'isAdmin') && $user->isAdmin());
            $action = $isAdmin ? LogAction::ADMIN_LOGIN_SUCCESS : LogAction::LOGIN_SUCCESS;

            AuditLogService::log(
                $action,
                $user->id,
                ['email' => $data['email'] ?? $user->email],
                severity: $action->defaultSeverity()
            );
        } catch (\Throwable $e) {
            \Log::error('[AuditLog] logLoginSuccess failed: '.$e->getMessage());
        }
    }

    private function logLoginFailed(string $email, string $ip, bool $isAdmin = false): void
    {
        try {
            $action = $isAdmin ? LogAction::ADMIN_LOGIN_FAILED : LogAction::LOGIN_FAILED;

            AuditLogService::log(
                $action,
                null,
                ['email' => $email],
                severity: $action->defaultSeverity()
            );

            // تلاش لاگین برای چندین حساب مختلف از یک IP
            SecurityAlertService::checkMultiAccountLogin($ip, $email);
        } catch (\Throwable $e) {
            \Log::error('[AuditLog] logLoginFailed failed: '.$e->getMessage());
        }
    }

    private function logLogout(int $userId, string $email, Request $request): void
    {
        try {
            AuditLogService::log(
                LogAction::LOGOUT,
                $userId,
                ['email' => $email],
                severity: LogSeverity::INFO
            );
        } catch (\Throwable $e) {
            \Log::error('[AuditLog] logLogout failed: '.$e->getMessage());
        }
    }

    private function logPasswordChanged($user, Request $request): void
    {
        try {
            AuditLogService::log(
                LogAction::PASSWORD_CHANGED,
                $user->id,
                ['email' => $user->email],
                severity: LogSeverity::HIGH
            );
        } catch (\Throwable $e) {
            \Log::error('[AuditLog] logPasswordChanged failed: '.$e->getMessage());
        }
    }

    /**
     * مقایسه فیلدها با مقدار «قبل» از ذخیره — قبل از آپدیت capture شده.
     * (خواندن بعد از ذخیره همیشه «همه چیز تغییر کرده» گزارش می‌ده؛ باگ قبلی همین بود)
     */
    private function logSettingsUpdate(Request $request, array $settingsBefore): void
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return;
            }

            $all = $request->all();

            $siteFields = [
                'store_name', 'tagline', 'meta_description', 'footer_description',
                'contact_email', 'contact_phone', 'contact_address', 'contact_hours',
                'primary_color', 'accent_color', 'logo', 'favicon', 'maintenance_mode',
            ];

            $paymentFields = [
                'online_gateway',
                'zarinpal_merchant_id', 'zarinpal_sandbox', 'zarinpal_callback_base_url',
                'zibal_merchant_id', 'zibal_sandbox',
                'jibit_api_key', 'jibit_secret_key', 'jibit_base_url', 'jibit_pass_fee_to_customer',
                'c2c_cards',
            ];

            $smtpFields = [
                'mail_mailer', 'mail_host', 'mail_port', 'mail_username',
                'mail_password', 'mail_encryption', 'mail_from_address', 'mail_from_name',
            ];

            $changedSite = $this->diffFields($all, $settingsBefore, $siteFields);
            $changedPayment = $this->diffFields($all, $settingsBefore, $paymentFields);
            $changedSmtp = $this->diffFields($all, $settingsBefore, $smtpFields);

            if ($changedSite !== []) {
                AuditLogService::log(
                    LogAction::SITE_SETTINGS_CHANGED,
                    $user->id,
                    ['fields' => $changedSite],
                    severity: LogSeverity::HIGH
                );
            }

            if ($changedPayment !== []) {
                AuditLogService::log(
                    LogAction::PAYMENT_SETTINGS_CHANGED,
                    $user->id,
                    ['fields' => $changedPayment],
                    severity: LogSeverity::CRITICAL
                );
            }

            if ($changedSmtp !== []) {
                AuditLogService::log(
                    LogAction::SMTP_SETTINGS_CHANGED,
                    $user->id,
                    ['fields' => $changedSmtp],
                    severity: LogSeverity::CRITICAL
                );
            }
        } catch (\Throwable $e) {
            \Log::error('[AuditLog] logSettingsUpdate failed: '.$e->getMessage());
        }
    }

    /**
     * فیلدهایی که واقعاً تغییر کرده‌اند (مقایسه مقدار جدید با مقدار قبل از ذخیره)
     */
    private function diffFields(array $all, array $before, array $fields): array
    {
        $changed = [];

        foreach ($fields as $field) {
            if (! array_key_exists($field, $all)) {
                continue;
            }

            $newValue = is_scalar($all[$field])
                ? (string) $all[$field]
                : json_encode($all[$field], JSON_UNESCAPED_UNICODE);

            $oldValue = (string) ($before[$field] ?? '');

            if ($newValue !== $oldValue) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    private function captureSettings(): array
    {
        try {
            if (\Schema::hasTable('store_settings')) {
                return \App\Models\StoreSetting::pluck('value', 'key')->toArray();
            }
        } catch (\Throwable) {
            // اگه table نبود، مقایسه انجام نمی‌شود
        }

        return [];
    }

    private function logErrorResponse(Request $request, Response $response): void
    {
        try {
            $status = $response->getStatusCode();
            $path = strtolower($request->path());

            // نادیده گرفتن 404 برای فایل‌های استاتیک و مسیرهای رایج ربات‌ها
            // (جلوگیری از flood جدول audit_logs توسط اسکنرها)
            if ($status === 404) {
                if (preg_match('/\.(css|js|png|jpe?g|gif|webp|avif|ico|svg|woff2?|ttf|eot|map|txt|xml)$/i', $path)
                    || preg_match('/(wp-|xmlrpc|\.env|\.git|\.svn|favicon|well-known|phpmyadmin|adminer)/i', $path)) {
                    return;
                }
            }

            $action = match ($status) {
                403 => LogAction::MASS_403_ERRORS,
                404 => LogAction::ABNORMAL_HTTP_REQUESTS,
                500, 502, 503 => LogAction::EXCEPTION_THROWN,
                default => LogAction::ABNORMAL_HTTP_REQUESTS,
            };

            AuditLogService::log(
                $action,
                Auth::id(),
                [
                    'status_code' => $status,
                    'url' => $request->fullUrl(),
                    'method' => $request->method(),
                ],
                severity: $status >= 500 ? LogSeverity::CRITICAL : LogSeverity::WARNING
            );
        } catch (\Throwable $e) {
            \Log::error('[AuditLogMiddleware] logErrorResponse failed: '.$e->getMessage());
        }
    }
}