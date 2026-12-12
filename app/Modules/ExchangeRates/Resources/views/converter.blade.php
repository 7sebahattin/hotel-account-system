@extends('layouts.app')

@section('title', 'Döviz Çevirici')

@section('content')
    <x-ui.page-header title="Döviz Çevirici" icon="calculator"
        :subtitle="$date ? 'TCMB kurları · '.\Illuminate\Support\Carbon::parse($date)->format('d.m.Y').' · Bilgi amaçlıdır.' : 'Henüz kur verisi yok.'">
        <x-slot:actions>
            <x-ui.button href="{{ route('exchange-rates.index') }}" variant="secondary">Günlük Kurlar</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($date === null)
        <x-ui.empty message="Kur verisi yok. Önce Günlük Kurlar sayfasından TCMB kurlarını çekin." class="mt-4" />
    @else
        <div data-fx-multi class="mt-4 space-y-4">
            <script type="application/json" data-fx-data>@json($converter)</script>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="fx-search" class="block text-sm text-mut">Kur Ara</label>
                    <input id="fx-search" data-fx-search type="search" placeholder="Dolar, EUR…" class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
                </div>
                <div>
                    <label for="fx-type" class="block text-sm text-mut">Kur Tipi</label>
                    <select id="fx-type" data-fx-type class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
                        @foreach ($rateTypes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
            </div>
            <p class="text-sm text-mut">Herhangi bir satırdaki tutarı değiştirin; diğer tüm para birimleri otomatik hesaplanır.</p>

            <ul class="divide-y divide-line rounded-xl border border-line bg-card">
                @foreach ($converter as $c)
                    <li data-fx-row="{{ $c['code'] }}" data-fx-search="{{ mb_strtolower($c['code'].' '.$c['name'], 'UTF-8') }}" class="flex flex-wrap items-center gap-3 p-3">
                        <div class="min-w-48 flex-1 text-tx">
                            <span aria-hidden="true">{{ $c['flag'] }}</span> <strong>{{ $c['code'] }}</strong>
                            <span class="text-sm text-mut">{{ $c['name'] }}</span>
                        </div>
                        <div class="hidden text-right text-xs tabular-nums text-mut sm:block">
                            @if ($c['code'] !== 'TRY')
                                Alış {{ $c['forex_buying'] !== null ? number_format($c['forex_buying'], 4, ',', '.') : '—' }}<br>
                                Satış {{ $c['forex_selling'] !== null ? number_format($c['forex_selling'], 4, ',', '.') : '—' }}
                            @endif
                        </div>
                        <input data-fx-input inputmode="decimal" aria-label="{{ $c['code'] }} tutarı"
                               class="block min-h-11 w-44 rounded-lg border border-field bg-card px-3 text-right tabular-nums text-tx">
                    </li>
                @endforeach
            </ul>
            <p class="text-xs text-mut">Fiyatlar TCMB verileridir; yalnızca bilgi amaçlıdır.</p>
        </div>
    @endif
@endsection
