<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class PreserveJibitSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
$isJibitCallback = $request->isMethod('POST')
    && in_array($request->path(), [
        'payment/callback',
        'wallet/callback',
    ], true)
    && $request->query('gateway') === 'jibit';

        $sessionCookie = (string) config('session.cookie');
        $hadSessionCookie = $request->cookies->has($sessionCookie);

        $response = $next($request);

        if (! $isJibitCallback || $hadSessionCookie) {
            return $response;
        }

        // از جایگزین شدن نشست قبلی مرورگر با نشست موقت کال‌بک جلوگیری می‌کنیم.
        $response->headers->removeCookie(
            $sessionCookie,
            config('session.path', '/'),
            config('session.domain')
        );

        // پیام Flash نشست موقت را به یک نشانگر محدود در URL تبدیل می‌کنیم.
        if ($request->hasSession() && $response instanceof RedirectResponse) {
            $notice = null;

            foreach (['error', 'success', 'info'] as $type) {
                if ($request->session()->has($type)) {
                    $notice = $type;
                    break;
                }
            }

            if ($notice !== null) {
                $target = $response->getTargetUrl();
                $fragment = '';

                if (($position = strpos($target, '#')) !== false) {
                    $fragment = substr($target, $position);
                    $target = substr($target, 0, $position);
                }

                $separator = str_contains($target, '?') ? '&' : '?';

                $response->setTargetUrl(
                    $target . $separator . 'payment_notice=' . $notice . $fragment
                );
            }
        }

        return $response;
    }
}
