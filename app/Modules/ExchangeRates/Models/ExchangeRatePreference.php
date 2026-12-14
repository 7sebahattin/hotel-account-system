<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Hızlı Çeviri ekranında kullanıcıya ait kayıtlı komisyon tercihi.
 *
 * @property int $id
 * @property int $user_id
 * @property string $commission_type
 * @property string $commission_direction
 * @property string $commission_value
 */
class ExchangeRatePreference extends Model
{
    protected $table = 'exchange_rate_preferences';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'commission_type',
        'commission_direction',
        'commission_value',
    ];
}
