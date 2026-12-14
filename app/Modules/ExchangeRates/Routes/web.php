<?php

declare(strict_types=1);

use App\Modules\Authorization\Enums\Permission;
use App\Modules\ExchangeRates\Http\Controllers\ExchangeRateController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('exchange-rates')->name('exchange-rates.')->group(function (): void {
    Route::middleware('can:'.Permission::ExchangeRatesView->value)->group(function (): void {
        Route::get('/', [ExchangeRateController::class, 'index'])->name('index');
        Route::get('converter', [ExchangeRateController::class, 'converter'])->name('converter');
        Route::post('commission', [ExchangeRateController::class, 'saveCommission'])->name('commission.save');
    });

    Route::middleware('can:'.Permission::ExchangeRatesManage->value)->group(function (): void {
        Route::post('sync', [ExchangeRateController::class, 'sync'])->name('sync');
        Route::post('sync-days', [ExchangeRateController::class, 'syncDays'])->name('sync-days');
        Route::post('/', [ExchangeRateController::class, 'store'])->name('store');
        Route::delete('{rate}', [ExchangeRateController::class, 'destroy'])->name('destroy');
    });
});
