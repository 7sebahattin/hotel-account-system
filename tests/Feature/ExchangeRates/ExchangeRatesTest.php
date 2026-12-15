<?php

declare(strict_types=1);

namespace Tests\Feature\ExchangeRates;

use App\Modules\Authorization\Enums\RoleName;
use App\Modules\ExchangeRates\Models\ExchangeRate;
use App\Modules\ExchangeRates\Services\ExchangeRateService;
use App\Modules\Ledger\Models\LedgerEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Günlük Kurlar / Döviz Çevirici — kullanıcı onaylı dar §3.2 istisnası.
 * Cari hesaba (ledger_entries) yazmaz.
 */
class ExchangeRatesTest extends TestCase
{
    use RefreshDatabase;

    private const XML = '<?xml version="1.0" encoding="UTF-8"?>'
        .'<Tarih_Date Tarih="11.12.2026" Date="12/11/2026" Bulten_No="2026/240">'
        .'<Currency CrossOrder="0" Kod="USD" CurrencyCode="USD"><Unit>1</Unit><Isim>ABD DOLARI</Isim>'
        .'<ForexBuying>40.1000</ForexBuying><ForexSelling>40.1500</ForexSelling>'
        .'<BanknoteBuying>40.0500</BanknoteBuying><BanknoteSelling>40.2000</BanknoteSelling></Currency>'
        .'<Currency CrossOrder="1" Kod="JPY" CurrencyCode="JPY"><Unit>100</Unit><Isim>JAPON YENI</Isim>'
        .'<ForexBuying>26.0000</ForexBuying><ForexSelling>26.1000</ForexSelling>'
        .'<BanknoteBuying></BanknoteBuying><BanknoteSelling></BanknoteSelling></Currency>'
        .'</Tarih_Date>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    #[Test]
    public function parse_number_turk_ve_nokta_bicimlerini_cozer(): void
    {
        $s = app(ExchangeRateService::class);

        $this->assertNull($s->parseNumber(''));
        $this->assertNull($s->parseNumber('abc'));
        $this->assertNull($s->parseNumber('-3'));
        $this->assertEquals(1234.56, (float) $s->parseNumber('1.234,56'));
        $this->assertEquals(40.15, (float) $s->parseNumber('40.15'));
    }

    #[Test]
    public function tcmb_xml_senkronu_kayit_ekler_ve_tekrarda_guncellemez_cogaltmaz(): void
    {
        Http::fake(['*tcmb.gov.tr/*' => Http::response(self::XML, 200)]);
        $admin = $this->userWithRole(RoleName::Admin);

        $this->actingAs($admin)->post(route('exchange-rates.sync'), ['tarih' => '2026-12-11'])
            ->assertRedirect();
        $this->actingAs($admin)->post(route('exchange-rates.sync'), ['tarih' => '2026-12-11'])
            ->assertRedirect();

        $this->assertSame(2, ExchangeRate::query()->count());
        $usd = ExchangeRate::query()->where('currency_code', 'USD')->firstOrFail();
        $this->assertEquals(40.15, (float) $usd->forex_selling);
        $this->assertSame('tcmb', $usd->source);
        $this->assertSame(0, LedgerEntry::query()->count());
    }

    #[Test]
    public function manuel_kur_kaydedilir_ve_gecersiz_kur_reddedilir(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);

        $this->actingAs($admin)->post(route('exchange-rates.store'), [
            'rate_date' => '2026-12-10', 'currency_code' => 'usd', 'forex_buying' => '40,10', 'forex_selling' => '40,20',
        ])->assertRedirect()->assertSessionHas('success');

        $rate = ExchangeRate::query()->firstOrFail();
        $this->assertSame('manual', $rate->source);
        $this->assertSame('USD', $rate->currency_code);

        $this->actingAs($admin)->post(route('exchange-rates.store'), [
            'rate_date' => '2026-12-10', 'currency_code' => 'TRY', 'forex_selling' => '1',
        ])->assertSessionHas('error');
        $this->assertSame(1, ExchangeRate::query()->count());
    }

    #[Test]
    public function sayfalar_acilir_ve_gunluk_degisim_hesaplanir(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        $svc = app(ExchangeRateService::class);
        $svc->saveManualRate(['rate_date' => '2026-12-09', 'currency_code' => 'USD', 'forex_selling' => '40,00']);
        $svc->saveManualRate(['rate_date' => '2026-12-10', 'currency_code' => 'USD', 'forex_selling' => '41,00']);

        $list = $svc->dailyList('2026-12-10', false);
        $usd = collect($list)->firstWhere('currency_code', 'USD');
        $this->assertEquals(2.5, $usd['change_percent']);

        $this->actingAs($admin)->get(route('exchange-rates.index'))->assertOk()->assertSee('Günlük Kurlar');
        $this->actingAs($admin)->get(route('exchange-rates.index', ['gorunum' => 'gecmis']))->assertOk();
        $this->actingAs($admin)->get(route('exchange-rates.converter'))->assertOk()->assertSee('Döviz Çevirici');
    }

    #[Test]
    public function personel_gorur_ama_yonetemez_misafir_giremez(): void
    {
        $this->get(route('exchange-rates.index'))->assertRedirect();

        $staff = $this->userWithRole(RoleName::Personel);
        $this->actingAs($staff)->get(route('exchange-rates.index'))->assertOk();
        $this->actingAs($staff)->get(route('exchange-rates.converter'))->assertOk();
        $this->actingAs($staff)->post(route('exchange-rates.sync'))->assertForbidden();
        $this->actingAs($staff)->post(route('exchange-rates.sync-days'))->assertForbidden();
        $this->actingAs($staff)->post(route('exchange-rates.store'), [])->assertForbidden();
    }

    #[Test]
    public function kur_silinebilir(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);
        app(ExchangeRateService::class)->saveManualRate(['rate_date' => '2026-12-10', 'currency_code' => 'EUR', 'forex_selling' => '43']);
        $rate = ExchangeRate::query()->firstOrFail();

        $this->actingAs($admin)->delete(route('exchange-rates.destroy', $rate))->assertRedirect();
        $this->assertSame(0, ExchangeRate::query()->count());
    }

    #[Test]
    public function tarihsiz_tcmb_cekimi_eski_kayit_varken_guncel_bulteni_alir(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 16:00:00', 'Europe/Istanbul'));

        try {
            $todayXml = str_replace(['11.12.2026', '12/11/2026', '2026/240'], ['14.12.2026', '12/14/2026', '2026/241'], self::XML);
            Http::fake(['*tcmb.gov.tr/kurlar/today.xml*' => Http::response($todayXml, 200)]);

            $admin = $this->userWithRole(RoleName::Admin);
            app(ExchangeRateService::class)->saveManualRate(['rate_date' => '2026-12-11', 'currency_code' => 'USD', 'forex_selling' => '51,11']);

            $this->actingAs($admin)->post(route('exchange-rates.sync'))
                ->assertRedirect(route('exchange-rates.index', ['tarih' => '2026-12-14']));

            $this->assertSame('2026-12-14', app(ExchangeRateService::class)->latestRateDate());
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function gunun_kuru_yoksa_ilk_giriste_otomatik_cekilir_varsa_pas_gecilir(): void
    {
        $fridayXml = self::XML;
        $mondayXml = str_replace(['11.12.2026', '12/11/2026', '2026/240'], ['14.12.2026', '12/14/2026', '2026/241'], self::XML);

        Http::fakeSequence('*tcmb.gov.tr/*')
            ->push($fridayXml, 200)
            ->push('', 404)
            ->push($mondayXml, 200);

        $svc = app(ExchangeRateService::class);

        // Pazartesi sabah ilk girişte (15:30 öncesi) 1 kez kontrol eder (today.xml + 404 arşiv kontrolü)
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Europe/Istanbul'));
        $this->assertSame('2026-12-11', $svc->autoSyncTodayIfNeeded());
        // Aynı sabah ikinci girişte pas geçer (yeni HTTP isteği atmaz)
        $this->assertNull($svc->autoSyncTodayIfNeeded());
        Http::assertSentCount(2);

        // Pazartesi 15:30 sonrası yeni bülten yayınlanınca çeker
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 16, 0, 0, 'Europe/Istanbul'));
        $this->assertSame('2026-12-14', $svc->autoSyncTodayIfNeeded());
        $this->assertSame('2026-12-14', $svc->latestRateDate());
        Http::assertSentCount(3);

        // Günün kuru artık DB'de olduğu için sonraki girişlerde tamamen pas geçer
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 17, 0, 0, 'Europe/Istanbul'));
        $this->assertSame('2026-12-14', $svc->autoSyncTodayIfNeeded());
        Http::assertSentCount(3);

        Carbon::setTestNow();
    }

    #[Test]
    public function komisyon_tercihi_yuzde_ve_tutar_olarak_kaydedilip_yeniden_yuklenir(): void
    {
        $staff = $this->userWithRole(RoleName::Personel);

        // Yüzde komisyon kaydı (JSON)
        $this->actingAs($staff)
            ->postJson(route('exchange-rates.commission.save'), [
                'commission_type' => 'percent',
                'commission_direction' => 'add',
                'commission_value' => '2,5',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('preference.type', 'percent')
            ->assertJsonPath('preference.direction', 'add')
            ->assertJsonPath('preference.value', 2.5);

        $this->actingAs($staff)
            ->get(route('exchange-rates.index'))
            ->assertOk()
            ->assertSee('data-fx-comm-init-type="percent"', false)
            ->assertSee('data-fx-comm-init-dir="add"', false)
            ->assertSee('value="2,5"', false);

        // Sabit tutar komisyon kaydı (düşme yönlü)
        $this->actingAs($staff)
            ->postJson(route('exchange-rates.commission.save'), [
                'commission_type' => 'fixed',
                'commission_direction' => 'subtract',
                'commission_value' => '150',
            ])
            ->assertOk()
            ->assertJsonPath('preference.type', 'fixed')
            ->assertJsonPath('preference.direction', 'subtract')
            ->assertJsonPath('preference.value', 150);

        // 100'den büyük yüzde reddedilir
        $this->actingAs($staff)
            ->postJson(route('exchange-rates.commission.save'), [
                'commission_type' => 'percent',
                'commission_direction' => 'add',
                'commission_value' => '150',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertSame(0, LedgerEntry::query()->count());
    }

    #[Test]
    public function sekme_basliklari_kaydirmasiz_buton_gorunumundedir(): void
    {
        $admin = $this->userWithRole(RoleName::Admin);

        $fxHtml = (string) $this->actingAs($admin)
            ->get(route('exchange-rates.index'))
            ->assertOk()
            ->assertDontSee('TCMB döviz kurları. Bilgi amaçlıdır', false)
            ->assertDontSee('Tarihçe (Gün Gün)', false)
            ->getContent();

        preg_match('/<nav aria-label="Görünüm".*?<\/nav>/s', $fxHtml, $fxNav);
        $this->assertNotEmpty($fxNav);
        $this->assertStringNotContainsString('overflow-x-auto', $fxNav[0]);
        $this->assertStringContainsString('flex-wrap', $fxNav[0]);

        $homeHtml = (string) $this->actingAs($admin)
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        if (preg_match('/<nav aria-label="Pano tablosu".*?<\/nav>/s', $homeHtml, $homeNav) === 1) {
            $this->assertStringNotContainsString('overflow-x-auto', $homeNav[0]);
            $this->assertStringContainsString('flex-wrap', $homeNav[0]);
        }
    }
}
