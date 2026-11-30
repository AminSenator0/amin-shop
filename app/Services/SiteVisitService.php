<?php

namespace App\Services;

use App\Models\SiteVisit;
use App\Support\UserAgentParser;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SiteVisitService
{
    public function record(Request $request): void
    {
        $key = $this->visitorKey($request);
        $today = today()->toDateString();
        $referrerHost = $this->referrerHost($request);

        // بازدیدکننده امروز قبلاً ثبت شده → شمارنده صفحه + آخرین بازدید آپدیت می‌شود
        $updated = SiteVisit::query()
            ->where('visit_date', $today)
            ->where('visitor_key', $key)
            ->update([
                'last_seen_at' => now(),
                'page_views' => DB::raw('page_views + 1'),
            ]);

        if (! $updated) {
            SiteVisit::query()->insertOrIgnore([
                'visit_date' => $today,
                'visitor_key' => $key,
                'page_views' => 1,
                'os' => UserAgentParser::os($request->userAgent()),
                'browser' => UserAgentParser::browser($request->userAgent()),
                'referrer_host' => $referrerHost,
                'last_seen_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($referrerHost) {
            // اگر رکورد فعلی منبع ندارد ولی حالا از یک سایت خارجی آمده، ثبت کن
            SiteVisit::query()
                ->where('visit_date', $today)
                ->where('visitor_key', $key)
                ->whereNull('referrer_host')
                ->update(['referrer_host' => $referrerHost]);
        }
    }

    public function shouldTrack(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($request->ajax() || $request->prefetch() || $request->header('Purpose') === 'prefetch') {
            return false;
        }

        if ($request->is('admin', 'admin/*', 'login', 'register', 'password/*', 'up', 'storage/*')) {
            return false;
        }

        return true;
    }

    public function todayCount(): int
    {
        return SiteVisit::query()
            ->whereDate('visit_date', today())
            ->count();
    }

    public function dailyChart(int $days = 30): Collection
    {
        $counts = SiteVisit::query()
            ->selectRaw('visit_date, COUNT(*) as visitors')
            ->where('visit_date', '>=', today()->subDays($days - 1))
            ->groupBy('visit_date')
            ->pluck('visitors', 'visit_date');

        return collect(range($days - 1, 0))->map(function (int $daysAgo) use ($counts) {
            $date = today()->subDays($daysAgo);

            return [
                'label' => format_jalali($date, 'm/d', false),
                'visitors' => (int) ($counts[$date->toDateString()] ?? 0),
            ];
        })->values();
    }

    /** فقط دامنه referrer خارجی؛ اگر رفرر از خود سایت باشد null برمی‌گرداند */
    private function referrerHost(Request $request): ?string
    {
        $referer = $request->header('referer');

        if (! $referer || ! ($host = parse_url($referer, PHP_URL_HOST))) {
            return null;
        }

        $host = strtolower(preg_replace('/^www\./', '', $host));
        $ownHost = parse_url(config('app.url'), PHP_URL_HOST);

        if ($ownHost && $host === strtolower(preg_replace('/^www\./', '', $ownHost))) {
            return null; // گشت‌زنی داخلی صفحات سایت - منبع محسوب نمی‌شود
        }

        return substr($host, 0, 255);
    }

    private function visitorKey(Request $request): string
    {
        return hash('sha256', implode('|', [
            $request->ip(),
            $request->userAgent() ?? '',
            $request->session()->getId(),
        ]));
    }
}