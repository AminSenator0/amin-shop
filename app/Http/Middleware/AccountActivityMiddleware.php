<?php

namespace App\Http\Middleware;

use App\Services\AccountSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountActivityMiddleware
{
    public function __construct(private AccountSessionService $accountSessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // بعد از پاسخ، تا تأخیری در پاسخ کاربر ایجاد نشود
        if ($request->user() && $request->session()->isStarted()) {
            try {
                $this->accountSessions->touch($request, $request->user());
            } catch (\Throwable) {
                // آپدیت فعالیت نباید روی درخواست کاربر اثر بگذارد
            }
        }

        return $response;
    }
}