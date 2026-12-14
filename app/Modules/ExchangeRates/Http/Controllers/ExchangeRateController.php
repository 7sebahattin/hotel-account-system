<?php

declare(strict_types=1);

namespace App\Modules\ExchangeRates\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ExchangeRates\Enums\RateType;
use App\Modules\ExchangeRates\Models\ExchangeRate;
use App\Modules\ExchangeRates\Services\ExchangeRateService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExchangeRateController extends Controller
{
    public function __construct(private readonly ExchangeRateService $service) {}

    public function index(Request $request): View
    {
        $view = $request->query('gorunum') === 'gecmis' ? 'gecmis' : 'gunluk';
        if ($view === 'gunluk' && ! $request->filled('tarih') && ! app()->runningUnitTests()) {
            $this->service->autoSyncTodayIfNeeded($request->user()?->id);
        }

        $latest = $this->service->latestRateDate();
        $date = $this->service->resolveDate($request->query('tarih')) ?? $latest ?? now('Europe/Istanbul')->toDateString();
        $all = $request->boolean('tumu');

        $rates = $this->service->dailyList($date, ! $all);
        $payloadSource = $this->service->dailyList($date, false);

        $history = [];
        if ($view === 'gecmis') {
            $history = $this->service->historyList(
                (string) $request->query('kod', ''),
                (string) $request->query('bas', ''),
                (string) $request->query('bit', ''),
            );
        }

        $dates = $this->service->availableDates();
        $dateStrings = array_column($dates, 'rate_date');
        $prev = null;
        $next = null;
        foreach ($dateStrings as $i => $d) {
            if ($d === $date) {
                $next = $dateStrings[$i - 1] ?? null;
                $prev = $dateStrings[$i + 1] ?? null;
            }
        }

        $kpiRates = [];
        foreach (['USD', 'EUR', 'GBP', 'RUB'] as $code) {
            foreach ($rates as $r) {
                if ($r['currency_code'] === $code) {
                    $kpiRates[] = $r;
                }
            }
        }

        return view('exchangerates::index', [
            'view' => $view,
            'date' => $date,
            'all' => $all,
            'rates' => $rates,
            'kpiRates' => $kpiRates,
            'history' => $history,
            'prevDate' => $prev,
            'nextDate' => $next,
            'latest' => $latest,
            'dates' => $dates,
            'rateTypes' => RateType::options(),
            'converter' => $this->service->converterRatesPayload($payloadSource),
            'commission' => $this->service->getCommissionPreference($request->user()?->id),
            'filters' => [
                'kod' => (string) $request->query('kod', ''),
                'bas' => (string) $request->query('bas', ''),
                'bit' => (string) $request->query('bit', ''),
            ],
        ]);
    }

    public function saveCommission(Request $request): JsonResponse|RedirectResponse
    {
        $userId = $request->user()?->id;
        abort_if($userId === null, 403);

        $data = $request->validate([
            'commission_type' => ['required', 'in:none,percent,fixed'],
            'commission_direction' => ['required', 'in:add,subtract'],
            'commission_value' => ['nullable', 'string', 'max:30'],
        ]);

        $res = $this->service->saveCommissionPreference($userId, $data);

        if ($request->expectsJson()) {
            if (! $res['ok']) {
                return response()->json(['ok' => false, 'error' => $res['error'] ?? 'Kaydedilemedi.'], 422);
            }

            return response()->json(['ok' => true, 'preference' => $res['preference']]);
        }

        if (! $res['ok']) {
            return back()->with('error', (string) ($res['error'] ?? 'Komisyon tercihi kaydedilemedi.'));
        }

        return back()->with('success', 'Komisyon tercihi kaydedildi.');
    }

    public function converter(Request $request): View
    {
        if (! app()->runningUnitTests()) {
            $this->service->autoSyncTodayIfNeeded($request->user()?->id);
        }

        $date = $this->service->latestRateDate();
        $list = $date !== null ? $this->service->dailyList($date, false) : [];

        return view('exchangerates::converter', [
            'date' => $date,
            'rateTypes' => RateType::options(),
            'converter' => $this->service->converterRatesPayload($list),
        ]);
    }

    public function sync(Request $request): RedirectResponse
    {
        $data = $request->validate(['tarih' => ['nullable', 'date_format:Y-m-d']]);
        $res = $this->service->syncFromTcmb($data['tarih'] ?? null, $request->user()?->id);

        if (! $res['ok']) {
            return back()->with('error', (string) $res['error']);
        }

        return redirect()->route('exchange-rates.index', ['tarih' => $res['date']])->with(
            'success',
            "TCMB kurları alındı ({$res['date']}): {$res['inserted']} yeni, {$res['updated']} güncellendi, {$res['skipped']} atlandı."
        );
    }

    public function syncDays(Request $request): RedirectResponse
    {
        $res = $this->service->syncBusinessDays(7, $request->user()?->id);

        if (! $res['ok']) {
            return back()->with('error', (string) ($res['error'] ?? 'TCMB kurları alınamadı.'));
        }

        return back()->with('success', "Son 7 iş günü işlendi: {$res['synced_days']} gün çekildi, {$res['existing_days']} gün zaten vardı.");
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'currency_code' => ['required', 'string', 'max:10'],
            'forex_buying' => ['nullable', 'string', 'max:30'],
            'forex_selling' => ['nullable', 'string', 'max:30'],
            'banknote_buying' => ['nullable', 'string', 'max:30'],
            'banknote_selling' => ['nullable', 'string', 'max:30'],
        ]);

        $res = $this->service->saveManualRate($data, $request->user()?->id);

        if (! $res['ok']) {
            return back()->withInput()->with('error', (string) $res['error']);
        }

        return redirect()->route('exchange-rates.index', ['tarih' => $res['date']])->with('success', 'Manuel kur kaydedildi.');
    }

    public function destroy(ExchangeRate $rate): RedirectResponse
    {
        $date = $rate->rate_date->toDateString();
        $this->service->deleteRate($rate);

        return redirect()->route('exchange-rates.index', ['tarih' => $date])->with('success', 'Kur kaydı silindi.');
    }
}
