<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Services;

use App\Modules\AuditLog\Enums\AuditEvent;
use App\Modules\AuditLog\Services\AuditLogger;
use App\Modules\ExchangeRates\Enums\RateType;
use App\Modules\ExchangeRates\Models\ExchangeCurrencyDefinition;
use App\Modules\ExchangeRates\Models\ExchangeRate;
use App\Modules\ExchangeRates\Models\ExchangeRatePreference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;

/**
 * Günlük Döviz Kurları (TCMB + Manuel) ve Döviz Çevirici servisi.
 *
 * Cari hesap (ledger_entries), konaklama (stays) ve tahsilat (payments) tablolarına
 * yazmaz; bağımsız bilgi ve çeviri aracıdır.
 */
class ExchangeRateService
{
    public const HEADER_TICKER_CACHE_KEY = 'exchange_rates.header_ticker';

    /** @var list<string> */
    public const HEADER_TICKER_CODES = ['EUR', 'USD', 'GBP', 'RUB'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Standart TCMB para birimleri kataloğu.
     *
     * @return array<string, array{name: string, symbol: string, unit: int, flag: string}>
     */
    public function tcmbCatalog(): array
    {
        return [
            'USD' => ['name' => 'ABD Doları', 'symbol' => '$', 'unit' => 1, 'flag' => '🇺🇸'],
            'EUR' => ['name' => 'Euro', 'symbol' => '€', 'unit' => 1, 'flag' => '🇪🇺'],
            'GBP' => ['name' => 'İngiliz Sterlini', 'symbol' => '£', 'unit' => 1, 'flag' => '🇬🇧'],
            'CHF' => ['name' => 'İsviçre Frangı', 'symbol' => 'CHF', 'unit' => 1, 'flag' => '🇨🇭'],
            'CAD' => ['name' => 'Kanada Doları', 'symbol' => 'C$', 'unit' => 1, 'flag' => '🇨🇦'],
            'RUB' => ['name' => 'Rus Rublesi', 'symbol' => '₽', 'unit' => 1, 'flag' => '🇷🇺'],
            'AED' => ['name' => 'BAE Dirhemi', 'symbol' => 'AED', 'unit' => 1, 'flag' => '🇦🇪'],
            'AUD' => ['name' => 'Avustralya Doları', 'symbol' => 'A$', 'unit' => 1, 'flag' => '🇦🇺'],
            'DKK' => ['name' => 'Danimarka Kronu', 'symbol' => 'kr', 'unit' => 1, 'flag' => '🇩🇰'],
            'SEK' => ['name' => 'İsveç Kronu', 'symbol' => 'kr', 'unit' => 1, 'flag' => '🇸🇪'],
            'NOK' => ['name' => 'Norveç Kronu', 'symbol' => 'kr', 'unit' => 1, 'flag' => '🇳🇴'],
            'SAR' => ['name' => 'Suudi Arabistan Riyali', 'symbol' => 'SAR', 'unit' => 1, 'flag' => '🇸🇦'],
            'JPY' => ['name' => 'Japon Yeni', 'symbol' => '¥', 'unit' => 100, 'flag' => '🇯🇵'],
            'KWD' => ['name' => 'Kuveyt Dinarı', 'symbol' => 'KWD', 'unit' => 1, 'flag' => '🇰🇼'],
            'RON' => ['name' => 'Rumen Leyi', 'symbol' => 'RON', 'unit' => 1, 'flag' => '🇷🇴'],
            'CNY' => ['name' => 'Çin Yuanı', 'symbol' => '¥', 'unit' => 1, 'flag' => '🇨🇳'],
            'PKR' => ['name' => 'Pakistan Rupisi', 'symbol' => '₨', 'unit' => 1, 'flag' => '🇵🇰'],
            'QAR' => ['name' => 'Katar Riyali', 'symbol' => 'QAR', 'unit' => 1, 'flag' => '🇶🇦'],
            'KRW' => ['name' => 'Güney Kore Wonu', 'symbol' => '₩', 'unit' => 1, 'flag' => '🇰🇷'],
            'AZN' => ['name' => 'Azerbaycan Manatı', 'symbol' => '₼', 'unit' => 1, 'flag' => '🇦🇿'],
            'KZT' => ['name' => 'Kazak Tengesi', 'symbol' => '₸', 'unit' => 1, 'flag' => '🇰🇿'],
            'XDR' => ['name' => 'Özel Çekme Hakkı (SDR)', 'symbol' => 'SDR', 'unit' => 1, 'flag' => '🌐'],
        ];
    }

    public function flagFor(string $code): string
    {
        if ($code === 'TRY') {
            return '🇹🇷';
        }

        return $this->tcmbCatalog()[$code]['flag'] ?? '💱';
    }

    /**
     * TR veya noktalı ondalık sayıyı çözer; <= 0 veya geçersiz ise null,
     * geçerliyse 6 ondalıklı noktalı metin döndürür.
     */
    public function parseNumber(mixed $raw): ?string
    {
        if ($raw === null || is_bool($raw) || is_array($raw) || is_object($raw)) {
            return null;
        }

        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }

        $s = str_replace([' ', "\xc2\xa0"], '', $s);

        $commaPos = strrpos($s, ',');
        $dotPos = strrpos($s, '.');

        if ($commaPos !== false && $dotPos !== false) {
            if ($commaPos > $dotPos) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif ($commaPos !== false) {
            if (substr_count($s, ',') > 1) {
                return null;
            }
            $s = str_replace(',', '.', $s);
        } elseif (substr_count($s, '.') > 1) {
            return null;
        }

        if (! preg_match('/^\d+(?:\.\d+)?$/', $s)) {
            return null;
        }

        $value = (float) $s;
        if (! is_finite($value) || $value <= 0.0) {
            return null;
        }

        return number_format($value, 6, '.', '');
    }

    public function formatRate(?string $value, int $decimals = 4): string
    {
        if ($value === null || trim($value) === '' || ! is_numeric($value)) {
            return '—';
        }

        $dec = max(0, min(6, $decimals));

        return number_format((float) $value, $dec, ',', '.');
    }

    public function resolveDate(mixed $raw): ?string
    {
        $t = trim(is_scalar($raw) ? (string) $raw : '');
        if ($t === '') {
            return null;
        }

        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $t, $m)) {
            $t = "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m)) {
            return null;
        }

        $y = (int) $m[1];
        $a = (int) $m[2];
        $g = (int) $m[3];

        return ($y >= 2000 && $y <= 2100 && checkdate($a, $g, $y)) ? $t : null;
    }

    public function tcmbArchiveUrl(string $date): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            return 'https://www.tcmb.gov.tr/kurlar/today.xml';
        }

        return sprintf('https://www.tcmb.gov.tr/kurlar/%s%s/%s%s%s.xml', $m[1], $m[2], $m[3], $m[2], $m[1]);
    }

    public function tcmbUrl(?string $date = null): string
    {
        $today = Carbon::today()->toDateString();
        if ($date === null || $date === '' || $date >= $today) {
            return 'https://www.tcmb.gov.tr/kurlar/today.xml';
        }

        return $this->tcmbArchiveUrl($date);
    }

    /**
     * TCMB XML içeriğini güvenle (LIBXML_NONET) ayrıştırır.
     *
     * @return array{ok: bool, date?: string, bulletin_no?: string, rates?: list<array<string, mixed>>, error?: string}
     */
    public function parseTcmbXml(string $xml): array
    {
        $xml = ltrim($xml, "\xEF\xBB\xBF \t\r\n");
        if ($xml === '' || ! str_starts_with($xml, '<')) {
            return ['ok' => false, 'error' => 'Geçersiz TCMB XML yanıtı.'];
        }

        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $root = new SimpleXMLElement($xml, LIBXML_NONET);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'TCMB XML ayrıştırılamadı.'];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }

        $dateRaw = trim((string) ($root['Tarih'] ?? ''));
        $date = $this->resolveDate($dateRaw);
        if ($date === null) {
            $dateAttr = trim((string) ($root['Date'] ?? ''));
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dateAttr, $m)) {
                $date = $this->resolveDate("{$m[3]}-{$m[1]}-{$m[2]}");
            }
        }

        if ($date === null) {
            return ['ok' => false, 'error' => 'TCMB XML içinde geçerli bülten tarihi bulunamadı.'];
        }

        $bulletinNo = trim((string) ($root['Bulten_No'] ?? ''));
        $rates = [];

        foreach ($root->Currency as $c) {
            $code = strtoupper(trim((string) ($c['Kod'] ?? $c['CurrencyCode'] ?? '')));
            if ($code === '' || ! preg_match('/^[A-Z]{3,10}$/', $code)) {
                continue;
            }

            $unit = max(1, min(10000, (int) trim((string) $c->Unit)));
            $fb = $this->parseNumber((string) $c->ForexBuying);
            $fs = $this->parseNumber((string) $c->ForexSelling);
            $bb = $this->parseNumber((string) $c->BanknoteBuying);
            $bs = $this->parseNumber((string) $c->BanknoteSelling);
            $cu = $this->parseNumber((string) $c->CrossRateUSD);
            $co = $this->parseNumber((string) $c->CrossRateOther);

            if ($fb === null && $fs === null && $bb === null && $bs === null && $cu === null && $co === null) {
                continue;
            }

            $rates[] = [
                'currency_code' => $code,
                'unit' => $unit,
                'forex_buying' => $fb,
                'forex_selling' => $fs,
                'banknote_buying' => $bb,
                'banknote_selling' => $bs,
                'cross_rate_usd' => $cu,
                'cross_rate_other' => $co,
            ];
        }

        if ($rates === []) {
            return ['ok' => false, 'error' => 'TCMB XML içinde kur kaydı bulunamadı.'];
        }

        return [
            'ok' => true,
            'date' => $date,
            'bulletin_no' => $bulletinNo,
            'rates' => $rates,
        ];
    }

    /**
     * TCMB XML'ini çeker ve exchange_rates tablosuna yazar.
     * Tatil/hafta sonu 404 durumunda $lookback=true ise en fazla 5 gün geriye bakar.
     *
     * @return array<string, mixed>
     */
    public function syncFromTcmb(?string $date = null, ?int $userId = null, bool $overwriteManual = false, bool $lookback = true): array
    {
        $requested = null;
        if ($date !== null && trim($date) !== '') {
            $requested = $this->resolveDate($date);
            if ($requested === null) {
                return ['ok' => false, 'error' => 'Geçersiz tarih formatı.'];
            }
        }

        $today = Carbon::today('Europe/Istanbul')->toDateString();
        $res = null;
        $lastError = 'TCMB kurları alınamadı.';

        if ($requested === null || $requested >= $today) {
            $res = $this->httpGet($this->tcmbUrl(null));
            if (! $res['ok']) {
                $archiveRes = $this->httpGet($this->tcmbArchiveUrl($today));
                if ($archiveRes['ok']) {
                    $res = $archiveRes;
                } else {
                    return ['ok' => false, 'error' => 'TCMB bağlantısı başarısız: '.($res['error'] !== '' ? $res['error'] : 'HTTP '.$res['status'])];
                }
            }
        } else {
            $maxAttempts = $lookback ? 6 : 1;
            $base = Carbon::parse($requested);

            for ($i = 0; $i < $maxAttempts; $i++) {
                $candidate = $base->copy()->subDays($i)->toDateString();
                $attempt = $this->httpGet($this->tcmbUrl($candidate));
                if ($attempt['ok']) {
                    $res = $attempt;
                    break;
                }
                $lastError = $attempt['error'] !== '' ? $attempt['error'] : ('HTTP '.$attempt['status']);
                if ($attempt['status'] !== 404 && $attempt['status'] !== 0) {
                    break;
                }
            }

            if ($res === null) {
                return ['ok' => false, 'error' => 'TCMB bülteni bulunamadı ('.$lastError.').'];
            }
        }

        $parsed = $this->parseTcmbXml($res['body']);
        if (! $parsed['ok']) {
            return ['ok' => false, 'error' => (string) ($parsed['error'] ?? 'XML çözümlenemedi.')];
        }

        // Bugün istenip today.xml CDN önbelleğinden eski bülten döndüyse bugünün arşiv XML'ini dene
        if (($requested === null || $requested >= $today) && ($parsed['date'] ?? '') < $today) {
            $todayRes = $this->httpGet($this->tcmbArchiveUrl($today));
            if ($todayRes['ok']) {
                $parsedToday = $this->parseTcmbXml($todayRes['body']);
                if ($parsedToday['ok'] && ($parsedToday['date'] ?? '') > ($parsed['date'] ?? '')) {
                    $parsed = $parsedToday;
                }
            }
        }

        $bulletinDate = (string) $parsed['date'];
        $bulletinNo = (string) ($parsed['bulletin_no'] ?? '');
        $rates = $parsed['rates'] ?? [];
        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($bulletinDate, $bulletinNo, $rates, $userId, $overwriteManual, &$inserted, &$updated, &$skipped): void {
            foreach ($rates as $r) {
                $existing = ExchangeRate::query()
                    ->whereDate('rate_date', $bulletinDate)
                    ->where('currency_code', $r['currency_code'])
                    ->first();

                if ($existing !== null) {
                    if ($existing->source === 'manual' && ! $overwriteManual) {
                        $skipped++;

                        continue;
                    }

                    $existing->update([
                        'unit' => $r['unit'],
                        'forex_buying' => $r['forex_buying'],
                        'forex_selling' => $r['forex_selling'],
                        'banknote_buying' => $r['banknote_buying'],
                        'banknote_selling' => $r['banknote_selling'],
                        'cross_rate_usd' => $r['cross_rate_usd'],
                        'cross_rate_other' => $r['cross_rate_other'],
                        'bulletin_no' => $bulletinNo !== '' ? $bulletinNo : null,
                        'source' => 'tcmb',
                        'updated_by' => $userId,
                    ]);
                    $updated++;
                } else {
                    ExchangeRate::query()->create([
                        'rate_date' => $bulletinDate,
                        'currency_code' => $r['currency_code'],
                        'unit' => $r['unit'],
                        'forex_buying' => $r['forex_buying'],
                        'forex_selling' => $r['forex_selling'],
                        'banknote_buying' => $r['banknote_buying'],
                        'banknote_selling' => $r['banknote_selling'],
                        'cross_rate_usd' => $r['cross_rate_usd'],
                        'cross_rate_other' => $r['cross_rate_other'],
                        'bulletin_no' => $bulletinNo !== '' ? $bulletinNo : null,
                        'source' => 'tcmb',
                        'created_by' => $userId,
                    ]);
                    $inserted++;
                }
            }
        });

        Cache::forget(self::HEADER_TICKER_CACHE_KEY);

        $this->audit->log(
            event: AuditEvent::Updated,
            newValues: [
                'action' => 'tcmb_sync',
                'rate_date' => $bulletinDate,
                'bulletin_no' => $bulletinNo,
                'inserted' => $inserted,
                'updated' => $updated,
                'skipped' => $skipped,
                'total' => count($rates),
            ],
        );

        return [
            'ok' => true,
            'date' => $bulletinDate,
            'bulletin_no' => $bulletinNo,
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'total' => count($rates),
        ];
    }

    /**
     * Sayfa açılışında günün TCMB bülteni henüz çekilmemişse otomatik günceller;
     * o günün kuru zaten veritabanındaysa hemen pas geçer.
     *
     * - İş günü 15:30 öncesi: sabah ilk girişte 1 kez kontrol eder (15:30'a kadar tekrar istek atmaz).
     * - İş günü 15:30 sonrası: bugünün bülteni gelene kadar 5 dk soğuma ile kontrol eder; gelince gün boyu pas geçer.
     * - Hafta sonu: günde 1 kez kontrol eder (eksik Cuma bülteni varsa alır, sonra gün boyu pas geçer).
     */
    public function autoSyncTodayIfNeeded(?int $userId = null): ?string
    {
        $now = Carbon::now('Europe/Istanbul');
        $today = $now->toDateString();

        if ($this->latestRateDate() === $today) {
            return $today;
        }

        if ($now->dayOfWeekIso > 5) {
            $cacheKey = "exchange_rates.auto_sync.weekend.{$today}";
            $ttl = $now->copy()->endOfDay();
        } elseif ($now->format('H:i') < '15:30') {
            $cacheKey = "exchange_rates.auto_sync.morning.{$today}";
            $ttl = $now->copy()->setTime(15, 30);
        } else {
            $cacheKey = "exchange_rates.auto_sync.{$today}";
            $ttl = now()->addMinutes(5);
        }

        if (! Cache::add($cacheKey, 1, $ttl)) {
            return null;
        }

        $res = $this->syncFromTcmb(null, $userId, false, false);

        return ! empty($res['ok']) && is_string($res['date'] ?? null) ? $res['date'] : null;
    }

    /**
     * Son N iş gününün (en fazla 15, hafta sonu hariç) eksik olanlarını TCMB'den çeker.
     *
     * @return array<string, mixed>
     */
    public function syncBusinessDays(int $days = 7, ?int $userId = null): array
    {
        $target = max(1, min(15, $days));
        $today = Carbon::today('Europe/Istanbul');
        $businessDays = [];

        for ($i = 0; $i < 30 && count($businessDays) < $target; $i++) {
            $d = $today->copy()->subDays($i);
            if ($d->dayOfWeekIso <= 5) {
                $businessDays[] = $d->toDateString();
            }
        }

        $syncedDays = 0;
        $existingDays = 0;
        $skippedDays = 0;
        $totalInserted = 0;
        $dates = [];

        foreach ($businessDays as $day) {
            $hasRate = ExchangeRate::query()->whereDate('rate_date', $day)->exists();
            if ($hasRate) {
                $existingDays++;

                continue;
            }

            $res = $this->syncFromTcmb($day, $userId, false, false);
            if ($res['ok']) {
                $syncedDays++;
                $totalInserted += (int) ($res['inserted'] ?? 0);
                $dates[] = (string) $res['date'];
            } else {
                $skippedDays++;
            }
        }

        return [
            'ok' => true,
            'requested_days' => $target,
            'synced_days' => $syncedDays,
            'existing_days' => $existingDays,
            'skipped_days' => $skippedDays,
            'total_inserted' => $totalInserted,
            'dates' => $dates,
        ];
    }

    /**
     * Belirli bir tarihin kurlarını tanım bilgileri ve önceki iş gününe göre
     * günlük değişim yüzdesiyle döndürür.
     *
     * @return list<array<string, mixed>>
     */
    public function dailyList(string $date, bool $onlyActive = false): array
    {
        if ($this->resolveDate($date) === null) {
            return [];
        }

        $query = DB::table('exchange_rates as k')
            ->leftJoin('exchange_currency_definitions as t', 't.code', '=', 'k.currency_code')
            ->select([
                'k.id',
                'k.rate_date',
                'k.currency_code',
                'k.unit',
                'k.forex_buying',
                'k.forex_selling',
                'k.banknote_buying',
                'k.banknote_selling',
                'k.cross_rate_usd',
                'k.cross_rate_other',
                'k.bulletin_no',
                'k.source',
                't.name as def_name',
                't.symbol as def_symbol',
                't.decimal_places as def_decimals',
                't.default_rate_type',
                't.is_active as def_active',
                't.sort_order as def_sort',
            ])
            ->whereDate('k.rate_date', $date);

        if ($onlyActive) {
            $query->where('t.is_active', true);
        }

        $rows = $query
            ->orderByRaw('CASE WHEN t.sort_order IS NULL THEN 9999 ELSE t.sort_order END ASC')
            ->orderBy('k.currency_code')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        /** @var string|null $prevDate */
        $prevDate = DB::table('exchange_rates')
            ->whereDate('rate_date', '<', $date)
            ->max('rate_date');

        /** @var array<string, object> $prevMap */
        $prevMap = [];
        if (is_string($prevDate) && $prevDate !== '') {
            $prevRows = DB::table('exchange_rates')
                ->select(['currency_code', 'forex_selling', 'forex_buying'])
                ->whereDate('rate_date', $prevDate)
                ->get();

            foreach ($prevRows as $pr) {
                $prevMap[(string) $pr->currency_code] = $pr;
            }
        }

        $catalog = $this->tcmbCatalog();
        $result = [];

        foreach ($rows as $row) {
            $code = (string) $row->currency_code;
            $cat = $catalog[$code] ?? null;

            $name = is_string($row->def_name) && $row->def_name !== '' ? $row->def_name : ($cat['name'] ?? $code);
            $symbol = is_string($row->def_symbol) && $row->def_symbol !== '' ? $row->def_symbol : ($cat['symbol'] ?? $code);
            $decimals = $row->def_decimals !== null ? (int) $row->def_decimals : 4;

            $prevRow = $prevMap[$code] ?? null;
            $prevSelling = $prevRow !== null ? ($prevRow->forex_selling ?? $prevRow->forex_buying ?? null) : null;
            $currSelling = $row->forex_selling ?? $row->forex_buying ?? null;

            $changePercent = null;
            if ($prevSelling !== null && $currSelling !== null && (float) $prevSelling > 0.0) {
                $changePercent = round((((float) $currSelling - (float) $prevSelling) / (float) $prevSelling) * 100.0, 4);
            }

            $result[] = [
                'id' => (int) $row->id,
                'rate_date' => substr((string) $row->rate_date, 0, 10),
                'currency_code' => $code,
                'name' => $name,
                'symbol' => $symbol,
                'flag' => $this->flagFor($code),
                'unit' => max(1, (int) $row->unit),
                'decimal_places' => $decimals,
                'forex_buying' => $row->forex_buying !== null ? (string) $row->forex_buying : null,
                'forex_selling' => $row->forex_selling !== null ? (string) $row->forex_selling : null,
                'banknote_buying' => $row->banknote_buying !== null ? (string) $row->banknote_buying : null,
                'banknote_selling' => $row->banknote_selling !== null ? (string) $row->banknote_selling : null,
                'cross_rate_usd' => $row->cross_rate_usd !== null ? (string) $row->cross_rate_usd : null,
                'cross_rate_other' => $row->cross_rate_other !== null ? (string) $row->cross_rate_other : null,
                'bulletin_no' => $row->bulletin_no !== null ? (string) $row->bulletin_no : null,
                'source' => (string) $row->source,
                'is_active' => (bool) ($row->def_active ?? false),
                'prev_date' => is_string($prevDate) && $prevDate !== '' ? substr($prevDate, 0, 10) : null,
                'change_percent' => $changePercent,
            ];
        }

        return $result;
    }

    public function latestRateDate(): ?string
    {
        $max = DB::table('exchange_rates')->max('rate_date');

        return is_string($max) && $max !== '' ? substr($max, 0, 10) : null;
    }

    /**
     * Üst bilgi kartı (desktop FX ticker) için son bülten tarihli EUR/USD/GBP/RUB kurlarını döndürür.
     *
     * @return list<array{
     *     code: string,
     *     name: string,
     *     symbol: string,
     *     tone: string,
     *     rate_formatted: string,
     *     rate_date: ?string
     * }>
     */
    public function headerTickerRates(): array
    {
        /** @var list<array{code: string, name: string, symbol: string, tone: string, rate_formatted: string, rate_date: ?string}> $rates */
        $rates = Cache::remember(self::HEADER_TICKER_CACHE_KEY, now()->addMinutes(10), function (): array {
            $latestDate = $this->latestRateDate();
            $rows = $latestDate !== null
                ? DB::table('exchange_rates')
                    ->whereDate('rate_date', $latestDate)
                    ->whereIn('currency_code', self::HEADER_TICKER_CODES)
                    ->get()
                    ->keyBy('currency_code')
                : collect();

            $formattedDate = $latestDate !== null ? Carbon::parse($latestDate)->format('d.m.Y') : null;

            $meta = [
                'EUR' => ['name' => 'Euro', 'symbol' => '€', 'tone' => 'eur'],
                'USD' => ['name' => 'Dolar', 'symbol' => '$', 'tone' => 'usd'],
                'GBP' => ['name' => 'Sterlin', 'symbol' => '£', 'tone' => 'gbp'],
                'RUB' => ['name' => 'Ruble', 'symbol' => '₽', 'tone' => 'rub'],
            ];

            $items = [];
            foreach (self::HEADER_TICKER_CODES as $code) {
                $row = $rows->get($code);
                $rawRate = is_object($row)
                    ? ($row->forex_selling ?? $row->banknote_selling ?? $row->forex_buying)
                    : null;

                $rateFormatted = ($rawRate !== null && is_numeric($rawRate))
                    ? number_format((float) $rawRate, 4, ',', '.').' ₺'
                    : '—';

                $items[] = [
                    'code' => $code,
                    'name' => $meta[$code]['name'],
                    'symbol' => $meta[$code]['symbol'],
                    'tone' => $meta[$code]['tone'],
                    'rate_formatted' => $rateFormatted,
                    'rate_date' => $formattedDate,
                ];
            }

            return $items;
        });

        return $rates;
    }

    /**
     * @return list<array{rate_date: string, bulletin_no: ?string, rate_count: int}>
     */
    public function availableDates(int $limit = 60): array
    {
        $lim = max(1, min(365, $limit));
        $rows = DB::table('exchange_rates')
            ->selectRaw('rate_date, MAX(bulletin_no) AS bulletin_no, COUNT(*) AS rate_count')
            ->groupBy('rate_date')
            ->orderByDesc('rate_date')
            ->limit($lim)
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'rate_date' => substr((string) $row->rate_date, 0, 10),
                'bulletin_no' => $row->bulletin_no !== null ? (string) $row->bulletin_no : null,
                'rate_count' => (int) $row->rate_count,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyList(string $code = '', string $from = '', string $to = '', int $limit = 150): array
    {
        $query = DB::table('exchange_rates as k')
            ->leftJoin('exchange_currency_definitions as t', 't.code', '=', 'k.currency_code')
            ->select([
                'k.id',
                'k.rate_date',
                'k.currency_code',
                'k.unit',
                'k.forex_buying',
                'k.forex_selling',
                'k.banknote_buying',
                'k.banknote_selling',
                'k.cross_rate_usd',
                'k.cross_rate_other',
                'k.bulletin_no',
                'k.source',
                't.name as def_name',
                't.symbol as def_symbol',
                't.decimal_places as def_decimals',
            ]);

        $code = strtoupper(trim($code));
        if ($code !== '' && preg_match('/^[A-Z]{3,10}$/', $code)) {
            $query->where('k.currency_code', $code);
        }

        if ($from !== '' && ($resolvedFrom = $this->resolveDate($from)) !== null) {
            $query->whereDate('k.rate_date', '>=', $resolvedFrom);
        }

        if ($to !== '' && ($resolvedTo = $this->resolveDate($to)) !== null) {
            $query->whereDate('k.rate_date', '<=', $resolvedTo);
        }

        $lim = max(1, min(500, $limit));
        $rows = $query->orderByDesc('k.rate_date')->orderBy('k.currency_code')->limit($lim)->get();

        $catalog = $this->tcmbCatalog();
        $out = [];
        foreach ($rows as $row) {
            $c = (string) $row->currency_code;
            $cat = $catalog[$c] ?? null;

            $out[] = [
                'id' => (int) $row->id,
                'rate_date' => substr((string) $row->rate_date, 0, 10),
                'currency_code' => $c,
                'name' => is_string($row->def_name) && $row->def_name !== '' ? $row->def_name : ($cat['name'] ?? $c),
                'symbol' => is_string($row->def_symbol) && $row->def_symbol !== '' ? $row->def_symbol : ($cat['symbol'] ?? $c),
                'unit' => max(1, (int) $row->unit),
                'decimal_places' => $row->def_decimals !== null ? (int) $row->def_decimals : 4,
                'forex_buying' => $row->forex_buying !== null ? (string) $row->forex_buying : null,
                'forex_selling' => $row->forex_selling !== null ? (string) $row->forex_selling : null,
                'banknote_buying' => $row->banknote_buying !== null ? (string) $row->banknote_buying : null,
                'banknote_selling' => $row->banknote_selling !== null ? (string) $row->banknote_selling : null,
                'cross_rate_usd' => $row->cross_rate_usd !== null ? (string) $row->cross_rate_usd : null,
                'cross_rate_other' => $row->cross_rate_other !== null ? (string) $row->cross_rate_other : null,
                'bulletin_no' => $row->bulletin_no !== null ? (string) $row->bulletin_no : null,
                'source' => (string) $row->source,
            ];
        }

        return $out;
    }

    /**
     * Manuel kur ekler veya günceller (tarih + kod bazında upsert, source='manual').
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveManualRate(array $data, ?int $userId = null): array
    {
        $date = $this->resolveDate($data['rate_date'] ?? '');
        if ($date === null) {
            return ['ok' => false, 'error' => 'Geçerli bir tarih giriniz.'];
        }

        $code = strtoupper(trim((string) ($data['currency_code'] ?? '')));
        if (! preg_match('/^[A-Z]{3,10}$/', $code) || $code === 'TRY') {
            return ['ok' => false, 'error' => 'Geçerli bir döviz kodu seçiniz (TRY hariç).'];
        }

        $fields = ['forex_buying', 'forex_selling', 'banknote_buying', 'banknote_selling', 'cross_rate_usd', 'cross_rate_other'];
        $parsed = [];
        foreach ($fields as $field) {
            $raw = trim((string) ($data[$field] ?? ''));
            if ($raw === '') {
                $parsed[$field] = null;
            } else {
                $val = $this->parseNumber($raw);
                if ($val === null) {
                    return ['ok' => false, 'error' => 'Kur değerleri pozitif sayı olmalıdır.'];
                }
                $parsed[$field] = $val;
            }
        }

        if (
            $parsed['forex_buying'] === null
            && $parsed['forex_selling'] === null
            && $parsed['banknote_buying'] === null
            && $parsed['banknote_selling'] === null
        ) {
            return ['ok' => false, 'error' => 'En az bir kur alanı (Döviz Alış/Satış veya Efektif Alış/Satış) girilmelidir.'];
        }

        $def = ExchangeCurrencyDefinition::query()->where('code', $code)->first();
        $unit = isset($data['unit']) && (int) $data['unit'] > 0 ? (int) $data['unit'] : ($def->unit ?? 1);
        $unit = max(1, min(10000, $unit));

        $bulletinNo = trim((string) ($data['bulletin_no'] ?? ''));
        $bulletinNo = $bulletinNo !== '' ? mb_substr($bulletinNo, 0, 30) : null;

        $existing = ExchangeRate::query()
            ->whereDate('rate_date', $date)
            ->where('currency_code', $code)
            ->first();

        if ($existing !== null) {
            $old = [
                'rate_date' => $date,
                'currency_code' => $code,
                'forex_buying' => $existing->forex_buying,
                'forex_selling' => $existing->forex_selling,
            ];

            $existing->update([
                'unit' => $unit,
                'forex_buying' => $parsed['forex_buying'],
                'forex_selling' => $parsed['forex_selling'],
                'banknote_buying' => $parsed['banknote_buying'],
                'banknote_selling' => $parsed['banknote_selling'],
                'cross_rate_usd' => $parsed['cross_rate_usd'],
                'cross_rate_other' => $parsed['cross_rate_other'],
                'bulletin_no' => $bulletinNo,
                'source' => 'manual',
                'updated_by' => $userId,
            ]);

            Cache::forget(self::HEADER_TICKER_CACHE_KEY);

            $this->audit->log(
                event: AuditEvent::Updated,
                subject: $existing,
                oldValues: $old,
                newValues: [
                    'rate_date' => $date,
                    'currency_code' => $code,
                    'forex_buying' => $parsed['forex_buying'],
                    'forex_selling' => $parsed['forex_selling'],
                    'source' => 'manual',
                ],
            );

            return ['ok' => true, 'id' => $existing->id, 'date' => $date, 'code' => $code];
        }

        $created = ExchangeRate::query()->create([
            'rate_date' => $date,
            'currency_code' => $code,
            'unit' => $unit,
            'forex_buying' => $parsed['forex_buying'],
            'forex_selling' => $parsed['forex_selling'],
            'banknote_buying' => $parsed['banknote_buying'],
            'banknote_selling' => $parsed['banknote_selling'],
            'cross_rate_usd' => $parsed['cross_rate_usd'],
            'cross_rate_other' => $parsed['cross_rate_other'],
            'bulletin_no' => $bulletinNo,
            'source' => 'manual',
            'created_by' => $userId,
        ]);

        Cache::forget(self::HEADER_TICKER_CACHE_KEY);

        $this->audit->log(
            event: AuditEvent::Created,
            subject: $created,
            newValues: [
                'rate_date' => $date,
                'currency_code' => $code,
                'forex_buying' => $parsed['forex_buying'],
                'forex_selling' => $parsed['forex_selling'],
                'source' => 'manual',
            ],
        );

        return ['ok' => true, 'id' => $created->id, 'date' => $date, 'code' => $code];
    }

    public function deleteRate(ExchangeRate $rate): void
    {
        $old = [
            'rate_date' => $rate->rate_date->toDateString(),
            'currency_code' => $rate->currency_code,
            'forex_buying' => $rate->forex_buying,
            'forex_selling' => $rate->forex_selling,
            'source' => $rate->source,
        ];

        $this->audit->log(
            event: AuditEvent::Deleted,
            subject: $rate,
            oldValues: $old,
        );

        $rate->delete();
        Cache::forget(self::HEADER_TICKER_CACHE_KEY);
    }

    /**
     * @return Collection<int, ExchangeCurrencyDefinition>
     */
    public function definitionsList(bool $onlyActive = false): Collection
    {
        $query = ExchangeCurrencyDefinition::query()
            ->select('exchange_currency_definitions.*')
            ->selectSub(
                DB::table('exchange_rates')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('exchange_rates.currency_code', 'exchange_currency_definitions.code'),
                'rates_count',
            )
            ->orderBy('sort_order')
            ->orderBy('code');

        if ($onlyActive) {
            $query->where('is_active', true);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveDefinition(array $data, ?int $userId = null): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? ExchangeCurrencyDefinition::query()->find($id) : null;
        if ($id > 0 && $existing === null) {
            return ['ok' => false, 'error' => 'Para birimi tanımı bulunamadı.'];
        }

        $code = strtoupper(trim((string) ($data['code'] ?? ($existing->code ?? ''))));
        if ($existing !== null && $existing->code === 'TRY') {
            $code = 'TRY';
        }
        if (! preg_match('/^[A-Z]{3,10}$/', $code)) {
            return ['ok' => false, 'error' => 'Para birimi kodu 3-10 büyük Latin harf olmalıdır (örn. USD).'];
        }

        $name = mb_strtoupper(trim((string) ($data['name'] ?? '')), 'UTF-8');
        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'error' => 'Para birimi adı 1-100 karakter olmalıdır.'];
        }

        $symbol = trim((string) ($data['symbol'] ?? ''));
        if (mb_strlen($symbol) > 10) {
            return ['ok' => false, 'error' => 'Sembol en fazla 10 karakter olabilir.'];
        }

        $unit = (int) ($data['unit'] ?? 1);
        $decimals = (int) ($data['decimal_places'] ?? 4);
        if ($unit < 1 || $unit > 10000) {
            return ['ok' => false, 'error' => 'Birim 1 ile 10000 arasında olmalıdır.'];
        }
        if ($decimals < 2 || $decimals > 6) {
            return ['ok' => false, 'error' => 'Ondalık basamak 2 ile 6 arasında olmalıdır.'];
        }

        $rateType = trim((string) ($data['default_rate_type'] ?? RateType::ForexSelling->value));
        if (RateType::tryFrom($rateType) === null) {
            $rateType = RateType::ForexSelling->value;
        }

        $tcmbEnabled = filter_var($data['tcmb_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isActive = filter_var($data['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $sortOrder = (int) ($data['sort_order'] ?? 90);

        if ($code === 'TRY') {
            if (! $isActive) {
                return ['ok' => false, 'error' => 'TRY (ana para birimi) pasifleştirilemez.'];
            }
            $tcmbEnabled = false;
        }

        $conflict = ExchangeCurrencyDefinition::query()
            ->where('code', $code)
            ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
            ->exists();

        if ($conflict) {
            return ['ok' => false, 'error' => $code.' kodu zaten tanımlı.'];
        }

        if ($existing === null) {
            $created = ExchangeCurrencyDefinition::query()->create([
                'code' => $code,
                'name' => $name,
                'symbol' => $symbol,
                'unit' => $unit,
                'decimal_places' => $decimals,
                'tcmb_enabled' => $tcmbEnabled,
                'is_active' => $isActive,
                'default_rate_type' => $rateType,
                'sort_order' => $sortOrder,
                'created_by' => $userId,
            ]);

            $this->audit->log(
                event: AuditEvent::Created,
                subject: $created,
                newValues: ['code' => $code, 'name' => $name, 'is_active' => $isActive],
            );

            return ['ok' => true, 'id' => $created->id, 'code' => $code];
        }

        $old = ['code' => $existing->code, 'name' => $existing->name, 'is_active' => $existing->is_active];
        $existing->update([
            'code' => $code,
            'name' => $name,
            'symbol' => $symbol,
            'unit' => $unit,
            'decimal_places' => $decimals,
            'tcmb_enabled' => $tcmbEnabled,
            'is_active' => $isActive,
            'default_rate_type' => $rateType,
            'sort_order' => $sortOrder,
            'updated_by' => $userId,
        ]);

        $this->audit->log(
            event: AuditEvent::Updated,
            subject: $existing,
            oldValues: $old,
            newValues: ['code' => $code, 'name' => $name, 'is_active' => $isActive],
        );

        return ['ok' => true, 'id' => $existing->id, 'code' => $code];
    }

    /**
     * @return array<string, mixed>
     */
    public function toggleDefinitionFlag(ExchangeCurrencyDefinition $definition, string $field, bool $value, ?int $userId = null): array
    {
        if (! in_array($field, ['is_active', 'tcmb_enabled'], true)) {
            return ['ok' => false, 'error' => 'Geçersiz durum alanı.'];
        }

        if ($definition->code === 'TRY' && $field === 'is_active' && ! $value) {
            return ['ok' => false, 'error' => 'TRY (ana para birimi) pasifleştirilemez.'];
        }

        if ($definition->code === 'TRY' && $field === 'tcmb_enabled' && $value) {
            return ['ok' => false, 'error' => 'TRY için TCMB kur çekimi aktif edilemez.'];
        }

        $old = [$field => $definition->{$field}];
        $definition->update([
            $field => $value,
            'updated_by' => $userId,
        ]);

        $this->audit->log(
            event: AuditEvent::Updated,
            subject: $definition,
            oldValues: $old,
            newValues: [$field => $value],
        );

        return ['ok' => true, 'id' => $definition->id];
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteDefinition(ExchangeCurrencyDefinition $definition): array
    {
        if ($definition->code === 'TRY') {
            return ['ok' => false, 'error' => 'TRY (ana para birimi) silinemez.'];
        }

        $hasRates = ExchangeRate::query()->where('currency_code', $definition->code)->exists();
        if ($hasRates) {
            return ['ok' => false, 'error' => 'Bu para birimine ait kur kayıtları var; silmek yerine pasifleştirin.'];
        }

        $old = ['code' => $definition->code, 'name' => $definition->name];
        $this->audit->log(
            event: AuditEvent::Deleted,
            subject: $definition,
            oldValues: $old,
        );

        $definition->delete();

        return ['ok' => true];
    }

    /**
     * Hızlı Çevirici ve doviz.com tarzı Çoklu Döviz Çevirici için JSON veri seti üretir.
     *
     * @param  list<array<string, mixed>>  $allDailyRates
     * @return list<array<string, mixed>>
     */
    public function converterRatesPayload(array $allDailyRates): array
    {
        $items = [
            [
                'code' => 'TRY',
                'name' => 'Türk Lirası',
                'symbol' => '₺',
                'flag' => '🇹🇷',
                'unit' => 1,
                'is_active' => true,
                'forex_buying' => 1.0,
                'forex_selling' => 1.0,
                'banknote_buying' => 1.0,
                'banknote_selling' => 1.0,
            ],
        ];

        foreach ($allDailyRates as $row) {
            $items[] = [
                'code' => (string) $row['currency_code'],
                'name' => (string) $row['name'],
                'symbol' => (string) $row['symbol'],
                'flag' => (string) $row['flag'],
                'unit' => max(1, (int) $row['unit']),
                'is_active' => (bool) $row['is_active'],
                'forex_buying' => $row['forex_buying'] !== null ? (float) $row['forex_buying'] : null,
                'forex_selling' => $row['forex_selling'] !== null ? (float) $row['forex_selling'] : null,
                'banknote_buying' => $row['banknote_buying'] !== null ? (float) $row['banknote_buying'] : null,
                'banknote_selling' => $row['banknote_selling'] !== null ? (float) $row['banknote_selling'] : null,
            ];
        }

        return $items;
    }

    /**
     * Kullanıcının kayıtlı Hızlı Çeviri komisyon tercihini döner.
     *
     * @return array{type: string, direction: string, value: float, saved: bool}
     */
    public function getCommissionPreference(?int $userId): array
    {
        $default = [
            'type' => 'none',
            'direction' => 'add',
            'value' => 0.0,
            'saved' => false,
        ];

        if ($userId === null) {
            return $default;
        }

        $pref = ExchangeRatePreference::query()->where('user_id', $userId)->first();
        if ($pref === null) {
            return $default;
        }

        return [
            'type' => in_array($pref->commission_type, ['none', 'percent', 'fixed'], true) ? $pref->commission_type : 'none',
            'direction' => in_array($pref->commission_direction, ['add', 'subtract'], true) ? $pref->commission_direction : 'add',
            'value' => (float) $pref->commission_value,
            'saved' => true,
        ];
    }

    /**
     * Kullanıcının Hızlı Çeviri komisyon tercihini kaydeder (yüzde veya sabit tutar).
     *
     * @param  array<string, mixed>  $data
     * @return array{ok: bool, error?: string, preference?: array{type: string, direction: string, value: float, saved: bool}}
     */
    public function saveCommissionPreference(int $userId, array $data): array
    {
        $type = trim((string) ($data['commission_type'] ?? 'none'));
        if (! in_array($type, ['none', 'percent', 'fixed'], true)) {
            return ['ok' => false, 'error' => 'Geçersiz komisyon tipi.'];
        }

        $direction = trim((string) ($data['commission_direction'] ?? 'add'));
        if (! in_array($direction, ['add', 'subtract'], true)) {
            $direction = 'add';
        }

        $rawValue = trim((string) ($data['commission_value'] ?? ''));
        $numericValue = 0.0;

        if ($type !== 'none' && $rawValue !== '') {
            $normalized = str_replace(' ', '', $rawValue);
            if (str_contains($normalized, ',')) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $normalized) === 1) {
                $normalized = str_replace('.', '', $normalized);
            }

            if (! is_numeric($normalized) || (float) $normalized < 0) {
                return ['ok' => false, 'error' => 'Komisyon değeri 0 veya pozitif bir sayı olmalıdır.'];
            }

            $numericValue = (float) $normalized;
            if ($type === 'percent' && $numericValue > 100.0) {
                return ['ok' => false, 'error' => 'Yüzde komisyon 100\'den büyük olamaz.'];
            }
        }

        if ($type === 'none') {
            $numericValue = 0.0;
        }

        $pref = ExchangeRatePreference::query()->updateOrCreate(
            ['user_id' => $userId],
            [
                'commission_type' => $type,
                'commission_direction' => $direction,
                'commission_value' => number_format($numericValue, 4, '.', ''),
            ],
        );

        return [
            'ok' => true,
            'preference' => [
                'type' => $pref->commission_type,
                'direction' => $pref->commission_direction,
                'value' => (float) $pref->commission_value,
                'saved' => true,
            ],
        ];
    }

    /**
     * @return array{ok: bool, status: int, body: string, error: string}
     */
    private function httpGet(string $url): array
    {
        try {
            $response = Http::timeout(8)
                ->connectTimeout(5)
                ->withHeaders([
                    'User-Agent' => 'LemonHotel-ERP/1.0 (+TCMB-Kur)',
                    'Cache-Control' => 'no-cache',
                    'Pragma' => 'no-cache',
                ])
                ->get($url);

            if ($response->successful()) {
                return [
                    'ok' => true,
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'error' => '',
                ];
            }

            return [
                'ok' => false,
                'status' => $response->status(),
                'body' => $response->body(),
                'error' => 'HTTP '.$response->status(),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 0,
                'body' => '',
                'error' => $e->getMessage(),
            ];
        }
    }
}
