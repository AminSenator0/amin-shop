<?php

namespace App\Console\Commands;

use App\Services\ExchangeService;
use Illuminate\Console\Command;

class AutoCloseExchanges extends Command
{
    protected $signature = 'exchanges:auto-close';

    protected $description = 'بستن خودکار تیکت‌های تعویضی که مهلتشان پس از تایید نهایی به پایان رسیده است';

    public function handle(ExchangeService $exchanges): int
    {
        $count = $exchanges->autoCloseCompleted();

        if ($count > 0) {
            $this->info("{$count} تیکت تعویض به‌صورت خودکار بسته شد.");
        } else {
            $this->info('هیچ تیکت در انتظار بستن خودکاری یافت نشد.');
        }

        return self::SUCCESS;
    }
}