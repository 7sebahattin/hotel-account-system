<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $symbol
 * @property int $unit
 * @property int $decimal_places
 * @property bool $tcmb_enabled
 * @property bool $is_active
 * @property string $default_rate_type
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $rates_count
 */
class ExchangeCurrencyDefinition extends Model
{
    protected $table = 'exchange_currency_definitions';

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'unit',
        'decimal_places',
        'tcmb_enabled',
        'is_active',
        'default_rate_type',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'unit' => 'integer',
            'decimal_places' => 'integer',
            'tcmb_enabled' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
