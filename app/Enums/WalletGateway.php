<?php

namespace App\Enums;

enum WalletGateway: string
{
    case Zarinpal = 'zarinpal';
    case Zibal    = 'zibal';
    case Jibit    = 'jibit';
    case C2C      = 'c2c';

    public function label(): string
    {
        return match($this) {
            self::Zarinpal => 'زرین‌پال',
            self::Zibal    => 'زیبال',
            self::Jibit    => 'جیبیت',
            self::C2C      => 'کارت به کارت',
        };
    }
}