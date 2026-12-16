<?php

use App\Http\Middleware\AuditLogMiddleware;
use App\Http\Middleware\SuspiciousActivityMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        // جلوگیری از جایگزینی نشست مرورگر در بازگشت POST جیبیت
        $middleware->prepend(\App\Http\Middleware\PreserveJibitSessionCookie::class);
        // اعتماد به Proxy برای تشخیص صحیح HTTPS پشت ArvanCloud و Nginx
        // 127.0.0.1/::1 → Nginx داخلی (fastcgi از همان سرور) | 172.16.0.0/12 → شبکه‌های Docker
        // ⚠️ هرگز '*' نگذار: جعل X-Forwarded-By تمام rate limitها را بی‌اثر می‌کند
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '172.18.0.1', '172.16.0.0/12']);

        // کال‌بک‌های درگاه از سمت سرور PSP می‌آیند (نه از فرم سایت) → نباید CSRF داشته باشند
        // فقط همین دو مسیر، نه بیشتر
        $middleware->validateCsrfTokens(except: [
            'payment/callback',
            'wallet/callback',
        ]);

        // Middlewareهای وب
        $middleware->web(append: [
            \App\Http\Middleware\ShareStoreSettings::class,
            \App\Http\Middleware\NormalizePersianInput::class,
            \App\Http\Middleware\StoreMaintenanceMiddleware::class,
            \App\Http\Middleware\TrackSiteVisit::class,
            \App\Http\Middleware\PostAuthAuditMiddleware::class,
            \App\Http\Middleware\AccountActivityMiddleware::class,
            \App\Http\Middleware\MinifyHtml::class,
            \App\Http\Middleware\SecurityHeaders::class,
            AuditLogMiddleware::class,
            SuspiciousActivityMiddleware::class,
        ]);

        // Aliasها
        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'seller.auth' => \App\Http\Middleware\SellerApiAuth::class,
        ]);

        $middleware->redirectGuestsTo(function ($request) {
            return route('login');
        });

        $middleware->redirectUsersTo(function ($request) {
            $user = $request->user();

            if ($request->is(config('admin.login_path')) && $user?->isAdmin()) {
                return route('admin.dashboard');
            }

            if ($user?->isAdmin()) {
                return route('admin.dashboard');
            }

            return route('user.dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->reportable(function (Throwable $e) {
            try {
                \App\Services\AuditLogService::log(
                    \App\Enums\LogAction::EXCEPTION_THROWN,
                    auth()->id(),
                    [
                        'message' => $e->getMessage(),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                        'class' => get_class($e),
                    ],
                    severity: \App\Enums\LogSeverity::CRITICAL
                );
            } catch (\Throwable) {
                // Silent fail
            }
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'نشست شما منقضی شده است. لطفاً صفحه را رفرش کنید.',
                ], 419);
            }

            $redirectTo = $request->is('logout') ? route('home') : url()->previous();

            return redirect($redirectTo)
                ->with('error', 'نشست شما منقضی شده است. لطفاً صفحه را رفرش کنید و دوباره تلاش کنید.');
        });
    })->create();