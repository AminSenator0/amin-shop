<?php

namespace App\Services;

use App\Models\AccountSession;
use App\Models\User;
use App\Support\GeoIp;
use App\Support\UserAgentParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AccountSessionService
{
public function record(Request $request, User $user): AccountSession
{
    $ip = (string) $request->ip();
    $sessionId = (string) $request->session()->getId();

    // هر نشست فقط با شناسه واقعی خودش شناسایی می‌شود؛ IP معیار ادغام نیست.
    $session = AccountSession::query()
        ->where('user_id', $user->id)
        ->where('session_id', $sessionId)
        ->first();

    if ($session) {
        $session->update([
            'ip_address' => $ip,
            'last_active_at' => now(),
        ]);

        return $session;
    }

    // GeoIP اختیاری است و نباید ورود کاربر را مختل کند.
    $geo = ['country' => null, 'city' => null];

    try {
        $geo = GeoIp::lookup($ip) ?? $geo;
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::warning(
            '[GeoIP] lookup failed for '.$ip.': '.$e->getMessage()
        );
    }

    return AccountSession::create([
        'user_id' => $user->id,
        'session_id' => $sessionId,
        'ip_address' => $ip,
        'user_agent' => substr((string) $request->userAgent(), 0, 500),
        'browser' => UserAgentParser::browser($request->userAgent()),
        'os' => UserAgentParser::os($request->userAgent()),
        'country' => $geo['country'] ?? null,
        'city' => $geo['city'] ?? null,
        'last_active_at' => now(),
    ]);
}

    /**
     * به‌روزرسانی «آخرین فعالیت» در حین استفاده کاربر — با throttle
     * (هر ۲ دقیقه حداکثر یکبار برای هر سشن) تا فشار دیتابیس نیاورد.
     */
    public function touch(Request $request, User $user): void
    {
        $sessionId = (string) $request->session()->getId();

        $cacheKey = 'acct_touch:'.$user->id.':'.substr($sessionId, 0, 16);

        if (\Illuminate\Support\Facades\Cache::has($cacheKey)) {
            return;
        }

        $updated = AccountSession::query()
            ->where('user_id', $user->id)
            ->where('session_id', $sessionId)
            ->update(['last_active_at' => now()]);

        if ($updated > 0) {
            Cache::put($cacheKey, 1, now()->addMinutes(2));
        }
    }

    /** خاتمه دادن به یک نشست (حذف رکورد + انهدام سشن واقعی) */
    public function terminate(AccountSession $session): void
    {
        if ($session->session_id) {
            try {
                app('session.handler')->destroy($session->session_id);
            } catch (\Throwable) {
                // سشن از قبل منقضی شده
            }
        }

        $session->delete();
    }
}