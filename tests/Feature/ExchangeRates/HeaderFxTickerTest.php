<?php

declare(strict_types=1);

namespace Tests\Feature\ExchangeRates;

use App\Models\User;
use App\Modules\Authorization\Enums\Permission;
use App\Modules\Authorization\Enums\RoleName;
use App\Modules\ExchangeRates\Models\ExchangeRate;
use App\Modules\ExchangeRates\Services\ExchangeRateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HeaderFxTickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Cache::forget(ExchangeRateService::HEADER_TICKER_CACHE_KEY);
    }

    #[Test]
    public function header_ticker_rates_returns_exact_order_formatted_try_and_caches_with_invalidation(): void
    {
        $service = app(ExchangeRateService::class);

        // Boş tabloda 4 para birimi de tire ile döner.
        $empty = $service->headerTickerRates();
        $this->assertSame(['EUR', 'USD', 'GBP', 'RUB'], array_column($empty, 'code'));
        $this->assertSame(['—', '—', '—', '—'], array_column($empty, 'rate_formatted'));
        $this->assertNull($empty[0]['rate_date']);
        $this->assertTrue(Cache::has(ExchangeRateService::HEADER_TICKER_CACHE_KEY));

        // Manuel kur kaydı önbelleği temizler.
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'RUB', 'forex_selling' => '0,4125']);
        $this->assertFalse(Cache::has(ExchangeRateService::HEADER_TICKER_CACHE_KEY));

        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'USD', 'forex_selling' => '38,5000']);
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'GBP', 'banknote_selling' => '49,1234']);
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'EUR', 'forex_selling' => '41,2540']);

        $rates = $service->headerTickerRates();

        $this->assertSame(['EUR', 'USD', 'GBP', 'RUB'], array_column($rates, 'code'));
        $this->assertSame(['Euro', 'Dolar', 'Sterlin', 'Ruble'], array_column($rates, 'name'));
        $this->assertSame(['€', '$', '£', '₽'], array_column($rates, 'symbol'));
        $this->assertSame(['eur', 'usd', 'gbp', 'rub'], array_column($rates, 'tone'));
        $this->assertSame(
            ['41,2540 ₺', '38,5000 ₺', '49,1234 ₺', '0,4125 ₺'],
            array_column($rates, 'rate_formatted'),
        );
        $this->assertSame('15.12.2026', $rates[0]['rate_date']);
        $this->assertTrue(Cache::has(ExchangeRateService::HEADER_TICKER_CACHE_KEY));

        // Güncelleme önbelleği geçersiz kılar ve yeni değeri yansıtır.
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'EUR', 'forex_selling' => '42,0000']);
        $this->assertFalse(Cache::has(ExchangeRateService::HEADER_TICKER_CACHE_KEY));

        $updated = $service->headerTickerRates();
        $this->assertSame('42,0000 ₺', $updated[0]['rate_formatted']);

        // Silme önbelleği geçersiz kılar.
        $eurRate = ExchangeRate::query()->where('currency_code', 'EUR')->firstOrFail();
        $service->deleteRate($eurRate);
        $this->assertFalse(Cache::has(ExchangeRateService::HEADER_TICKER_CACHE_KEY));
    }

    #[Test]
    public function authenticated_user_with_exchange_rates_view_sees_desktop_ticker_across_pages(): void
    {
        $service = app(ExchangeRateService::class);
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'EUR', 'forex_selling' => '41,2540']);
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'USD', 'forex_selling' => '38,5000']);
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'GBP', 'forex_selling' => '49,1234']);
        $service->saveManualRate(['rate_date' => '2026-12-15', 'currency_code' => 'RUB', 'forex_selling' => '0,4125']);

        $staff = $this->userWithRole(RoleName::Personel);

        foreach ([route('home'), route('companies.index'), route('stays.index')] as $url) {
            $response = $this->actingAs($staff)->get($url);

            $response->assertOk()
                ->assertSee('pointer-events-none absolute inset-x-0 top-5 z-20 hidden lg:flex justify-center', false)
                ->assertSee('pointer-events-auto', false)
                ->assertSee('data-fx-ticker', false)
                ->assertSee('href="'.route('exchange-rates.index').'"', false)
                ->assertSeeInOrder([
                    'data-currency-code="EUR"',
                    '41,2540 ₺',
                    'data-currency-code="USD"',
                    '38,5000 ₺',
                    'data-currency-code="GBP"',
                    '49,1234 ₺',
                    'data-currency-code="RUB"',
                    '0,4125 ₺',
                ], false);
        }
    }

    #[Test]
    public function user_without_exchange_rates_view_permission_does_not_see_ticker(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::CompaniesView->value);

        $this->actingAs($user)
            ->get(route('companies.index'))
            ->assertOk()
            ->assertDontSee('data-fx-ticker', false)
            ->assertDontSee('fx-ticker-card', false);
    }
}
