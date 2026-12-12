<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Enums;

enum RateType: string
{
    case ForexSelling = 'forex_selling';
    case ForexBuying = 'forex_buying';
    case BanknoteSelling = 'banknote_selling';
    case BanknoteBuying = 'banknote_buying';

    public function label(): string
    {
        return match ($this) {
            self::ForexSelling => 'Döviz Satış',
            self::ForexBuying => 'Döviz Alış',
            self::BanknoteSelling => 'Efektif Satış',
            self::BanknoteBuying => 'Efektif Alış',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
