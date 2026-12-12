@extends('layouts.app')

@section('title', 'Günlük Kurlar')

@php
    $fmt = fn (?string $v, int $d = 4) => $v === null ? '—' : number_format((float) $v, $d, ',', '.');
    $dateLabel = \Illuminate\Support\Carbon::parse($date)->format('d.m.Y');
    $change = function (?float $p): string {
        if ($p === null) return '—';
        return ($p > 0 ? '+' : '').number_format($p, 2, ',', '.').'%';
    };
@endphp

@section('content')
    <x-ui.page-header title="Günlük Kurlar" icon="swap"
        subtitle="TCMB döviz kurları. Bilgi amaçlıdır; cari hesap, konaklama ve tahsilat kayıtlarını etkilemez.">
        <x-slot:actions>
            <x-ui.button href="{{ route('exchange-rates.converter') }}" variant="secondary">Döviz Çevirici</x-ui.button>
            @can(\App\Modules\Authorization\Enums\Permission::ExchangeRatesManage->value)
                <form method="POST" action="{{ route('exchange-rates.sync') }}">
                    @csrf
                    <input type="hidden" name="tarih" value="{{ $date }}">
                    <x-ui.button variant="secondary">TCMB'den Çek</x-ui.button>
                </form>
                <form method="POST" action="{{ route('exchange-rates.sync-days') }}">
                    @csrf
                    <x-ui.button variant="secondary">Son 7 İş Günü</x-ui.button>
                </form>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mt-4">@include('exchangerates::_tabs')</div>

    <div data-fx-page class="mt-4 space-y-4">
    @if ($view === 'gunluk')
        <div class="flex flex-wrap items-end gap-2">
            @if ($prevDate)
                <x-ui.button href="{{ route('exchange-rates.index', ['tarih' => $prevDate, 'tumu' => $all ? 1 : null]) }}" variant="secondary">← Önceki</x-ui.button>
            @endif
            @if ($latest && $latest !== $date)
                <x-ui.button href="{{ route('exchange-rates.index', ['tumu' => $all ? 1 : null]) }}" variant="secondary">Bugün / Son</x-ui.button>
            @endif
            @if ($nextDate)
                <x-ui.button href="{{ route('exchange-rates.index', ['tarih' => $nextDate, 'tumu' => $all ? 1 : null]) }}" variant="secondary">Sonraki →</x-ui.button>
            @endif
            <form method="GET" action="{{ route('exchange-rates.index') }}" class="flex flex-wrap items-end gap-2">
                @if ($all)<input type="hidden" name="tumu" value="1">@endif
                <x-ui.input label="Tarih" name="tarih" type="date" :value="$date" />
                <x-ui.button variant="secondary">Göster</x-ui.button>
            </form>
            <p class="pb-3 text-sm text-mut">
                @if ($rates !== [] && $rates[0]['bulletin_no']) Bülten: {{ $rates[0]['bulletin_no'] }} · @endif {{ $dateLabel }}
            </p>
        </div>

        @if ($kpiRates !== [])
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($kpiRates as $k)
                    <x-ui.kpi-card :label="$k['currency_code'].' · '.$k['name']" :value="$fmt($k['forex_selling'], 4)" glyph="{{ $k['symbol'] }}" variant="plain"
                        :hint="'Alış '.$fmt($k['forex_buying'], 4).' · Efektif '.$fmt($k['banknote_selling'], 4).' · Günlük '.$change($k['change_percent'])" />
                @endforeach
            </div>
        @endif

        <x-ui.panel title="Hızlı Çeviri">
            @include('exchangerates::_quick', ['converter' => $converter, 'rateTypes' => $rateTypes])
        </x-ui.panel>

        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-48 flex-1">
                <label for="fx-filter" class="block text-sm text-mut">Ara</label>
                <input id="fx-filter" data-fx-filter type="search" placeholder="Kod veya ad…"
                       class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
            </div>
            <x-ui.tabs label="Görünüm" variant="pill" :items="[
                ['href' => route('exchange-rates.index', ['tarih' => $date]), 'label' => 'Sadece Aktif Dövizler', 'active' => ! $all],
                ['href' => route('exchange-rates.index', ['tarih' => $date, 'tumu' => 1]), 'label' => 'Tüm TCMB Kurları', 'active' => $all],
            ]"/>
        </div>

        @if ($rates === [])
            <x-ui.empty message="Bu tarih için kur yok. Yetkiliyseniz \"TCMB'den Çek\" ile kurları alabilirsiniz." />
        @else
            <x-ui.table>
                <thead class="bg-well text-left text-mut">
                    <tr>
                        <th class="px-3 py-2 font-medium">Döviz</th>
                        <th class="px-3 py-2 text-right font-medium">Döviz Alış</th>
                        <th class="px-3 py-2 text-right font-medium">Döviz Satış</th>
                        <th class="px-3 py-2 text-right font-medium">Efektif Alış</th>
                        <th class="px-3 py-2 text-right font-medium">Efektif Satış</th>
                        <th class="px-3 py-2 text-right font-medium">Günlük Değişim</th>
                        <th class="px-3 py-2 font-medium">Kaynak</th>
                        <th class="px-3 py-2 text-right font-medium">İşlem</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rates as $r)
                        <tr data-fx-filter-row="{{ mb_strtolower($r['currency_code'].' '.$r['name'], 'UTF-8') }}">
                            <td class="px-3 py-2 text-tx"><span aria-hidden="true">{{ $r['flag'] }}</span> <strong>{{ $r['currency_code'] }}</strong> <span class="text-mut">{{ $r['name'] }}@if ($r['unit'] > 1) ({{ $r['unit'] }})@endif</span></td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($r['forex_buying'], $r['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($r['forex_selling'], $r['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($r['banknote_buying'], $r['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($r['banknote_selling'], $r['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $change($r['change_percent']) }}</td>
                            <td class="px-3 py-2"><x-ui.badge>{{ $r['source'] === 'manual' ? 'Manuel' : 'TCMB' }}</x-ui.badge></td>
                            <td class="px-3 py-2 text-right">
                                @can(\App\Modules\Authorization\Enums\Permission::ExchangeRatesManage->value)
                                    <form method="POST" action="{{ route('exchange-rates.destroy', $r['id']) }}" class="inline"
                                          onsubmit="return confirm('Bu kur kaydı silinsin mi?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="min-h-11 px-2 text-sm text-danger hover:underline">Sil</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <ul class="space-y-2 lg:hidden">
                @foreach ($rates as $r)
                    <li data-fx-filter-row="{{ mb_strtolower($r['currency_code'].' '.$r['name'], 'UTF-8') }}" class="rounded-xl border border-line bg-card p-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-tx"><span aria-hidden="true">{{ $r['flag'] }}</span> <strong>{{ $r['currency_code'] }}</strong> <span class="text-mut">{{ $r['name'] }}</span></span>
                            <x-ui.badge>{{ $r['source'] === 'manual' ? 'Manuel' : 'TCMB' }}</x-ui.badge>
                        </div>
                        <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 tabular-nums">
                            <dt class="text-mut">Döviz Alış</dt><dd class="text-right text-tx">{{ $fmt($r['forex_buying'], $r['decimal_places']) }}</dd>
                            <dt class="text-mut">Döviz Satış</dt><dd class="text-right text-tx">{{ $fmt($r['forex_selling'], $r['decimal_places']) }}</dd>
                            <dt class="text-mut">Efektif Alış</dt><dd class="text-right text-tx">{{ $fmt($r['banknote_buying'], $r['decimal_places']) }}</dd>
                            <dt class="text-mut">Efektif Satış</dt><dd class="text-right text-tx">{{ $fmt($r['banknote_selling'], $r['decimal_places']) }}</dd>
                            <dt class="text-mut">Günlük Değişim</dt><dd class="text-right text-tx">{{ $change($r['change_percent']) }}</dd>
                        </dl>
                        @can(\App\Modules\Authorization\Enums\Permission::ExchangeRatesManage->value)
                            <form method="POST" action="{{ route('exchange-rates.destroy', $r['id']) }}" class="mt-2 text-right"
                                  onsubmit="return confirm('Bu kur kaydı silinsin mi?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="min-h-11 px-2 text-sm text-danger hover:underline">Sil</button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        <form method="GET" action="{{ route('exchange-rates.index') }}" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="gorunum" value="gecmis">
            <x-ui.input label="Döviz kodu" name="kod" :value="$filters['kod']" placeholder="USD" />
            <x-ui.input label="Başlangıç" name="bas" type="date" :value="$filters['bas']" />
            <x-ui.input label="Bitiş" name="bit" type="date" :value="$filters['bit']" />
            <x-ui.button variant="secondary">Filtrele</x-ui.button>
        </form>

        @if ($history === [])
            <x-ui.empty message="Seçilen aralıkta kur kaydı yok." />
        @else
            <x-ui.table>
                <thead class="bg-well text-left text-mut">
                    <tr>
                        <th class="px-3 py-2 font-medium">Tarih</th>
                        <th class="px-3 py-2 font-medium">Döviz</th>
                        <th class="px-3 py-2 text-right font-medium">Döviz Alış</th>
                        <th class="px-3 py-2 text-right font-medium">Döviz Satış</th>
                        <th class="px-3 py-2 text-right font-medium">Efektif Alış</th>
                        <th class="px-3 py-2 text-right font-medium">Efektif Satış</th>
                        <th class="px-3 py-2 font-medium">Kaynak</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($history as $h)
                        <tr>
                            <td class="px-3 py-2 text-tx">{{ \Illuminate\Support\Carbon::parse($h['rate_date'])->format('d.m.Y') }}</td>
                            <td class="px-3 py-2 text-tx"><strong>{{ $h['currency_code'] }}</strong> <span class="text-mut">{{ $h['name'] }}</span></td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($h['forex_buying'], $h['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($h['forex_selling'], $h['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($h['banknote_buying'], $h['decimal_places']) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums text-tx">{{ $fmt($h['banknote_selling'], $h['decimal_places']) }}</td>
                            <td class="px-3 py-2"><x-ui.badge>{{ $h['source'] === 'manual' ? 'Manuel' : 'TCMB' }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <ul class="space-y-2 lg:hidden">
                @foreach ($history as $h)
                    <li class="rounded-xl border border-line bg-card p-3 text-sm tabular-nums">
                        <div class="flex justify-between text-tx"><strong>{{ $h['currency_code'] }}</strong><span>{{ \Illuminate\Support\Carbon::parse($h['rate_date'])->format('d.m.Y') }}</span></div>
                        <div class="mt-1 text-mut">Alış {{ $fmt($h['forex_buying'], $h['decimal_places']) }} · Satış {{ $fmt($h['forex_selling'], $h['decimal_places']) }}</div>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
    </div>

    @can(\App\Modules\Authorization\Enums\Permission::ExchangeRatesManage->value)
        <x-ui.panel title="Manuel Kur Ekle" class="mt-6">
            <form method="POST" action="{{ route('exchange-rates.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @csrf
                <x-ui.input label="Tarih" name="rate_date" type="date" :value="$date" required />
                <x-ui.input label="Döviz kodu" name="currency_code" placeholder="USD" required />
                <x-ui.input label="Döviz Alış" name="forex_buying" inputmode="decimal" />
                <x-ui.input label="Döviz Satış" name="forex_selling" inputmode="decimal" />
                <x-ui.input label="Efektif Alış" name="banknote_buying" inputmode="decimal" />
                <x-ui.input label="Efektif Satış" name="banknote_selling" inputmode="decimal" />
                <div class="sm:col-span-2 lg:col-span-3"><x-ui.button>Kaydet</x-ui.button></div>
            </form>
        </x-ui.panel>
    @endcan
@endsection
