<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $rate_date
 * @property string $currency_code
 * @property int $unit
 * @property string|null $forex_buying
 * @property string|null $forex_selling
 * @property string|null $banknote_buying
 * @property string|null $banknote_selling
 * @property string|null $cross_rate_usd
 * @property string|null $cross_rate_other
 * @property string|null $bulletin_no
 * @property string $source
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ExchangeRate extends Model
{
    protected $table = 'exchange_rates';

    protected $fillable = [
        'rate_date',
        'currency_code',
        'unit',
        'forex_buying',
        'forex_selling',
        'banknote_buying',
        'banknote_selling',
        'cross_rate_usd',
        'cross_rate_other',
        'bulletin_no',
        'source',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'rate_date' => 'date',
            'unit' => 'integer',
        ];
    }
}
