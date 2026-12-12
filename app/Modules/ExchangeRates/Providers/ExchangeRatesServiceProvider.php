<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;

class ExchangeRatesServiceProvider extends ModuleServiceProvider
{
    protected string $namespace = 'exchangerates';
}
