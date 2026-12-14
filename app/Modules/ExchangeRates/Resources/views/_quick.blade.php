@php
    use App\Modules\Core\Support\NavIcons;

    $quickCodes = ['TRY', 'USD', 'EUR', 'GBP', 'RUB'];
    $availableCodes = array_column($converter, 'code');
    $chipCodes = array_values(array_intersect($quickCodes, $availableCodes));

    $commType = $commission['type'] ?? 'none';
    $commDir = $commission['direction'] ?? 'add';
    $commVal = (float) ($commission['value'] ?? 0);
    $commSaved = (bool) ($commission['saved'] ?? false);
    $commValFormatted = $commVal > 0
        ? rtrim(rtrim(number_format($commVal, 4, ',', '.'), '0'), ',')
        : '';
@endphp

<section
    data-fx-quick
    data-fx-save-url="{{ route('exchange-rates.commission.save') }}"
    data-fx-csrf="{{ csrf_token() }}"
    data-fx-comm-init-type="{{ $commType }}"
    data-fx-comm-init-dir="{{ $commDir }}"
    data-fx-comm-init-saved="{{ $commSaved ? '1' : '0' }}"
    aria-label="Hızlı Çeviri"
    class="rounded-2xl border-2 border-acc bg-card p-3.5 sm:p-4"
>
    <script type="application/json" data-fx-data>@json($converter)</script>

    {{-- Üst şerit: başlık, canlı birim kur, yön değiştir ve kur tipi --}}
    <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-line pb-3">
        <div class="flex items-center gap-2.5">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-acc text-on-acc" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5">
                    <path d="{{ NavIcons::path('swap') }}" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            <div>
                <h2 class="text-base font-bold text-tx">Hızlı Çeviri</h2>
                <p class="text-xs font-medium text-tx" data-fx-unit-rate>Birim kur hesaplanıyor…</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                data-fx-swap
                aria-label="Kaynak ve hedef dövizi değiştir"
                title="Kaynak ve hedefi değiştir"
                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border-2 border-acc-strong bg-acc px-3 text-sm font-bold text-on-acc transition-colors hover:bg-acc-strong"
            >
                <span aria-hidden="true" class="text-base leading-none">⇄</span>
                <span>Yön Değiştir</span>
            </button>

            <label for="fx-type" class="sr-only">Kur Tipi</label>
            <select
                id="fx-type"
                data-fx-type
                class="min-h-11 rounded-xl border-2 border-acc bg-acc-bg px-3 text-sm font-bold text-tx focus:border-acc-tx"
            >
                @foreach ($rateTypes as $v => $l)
                    <option value="{{ $v }}">{{ $l }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- 4 Kart Tek Satırda (PC: xl'de 4 sütun, tablet: 2x2, mobil: tek sütun) --}}
    <div class="mt-3 grid gap-2.5 md:grid-cols-2 xl:grid-cols-4 xl:items-stretch">
        {{-- 1. Tutar ve Kaynak Döviz (Mavi kutu) --}}
        <div class="flex min-w-0 flex-col justify-between gap-2.5 rounded-xl border-2 border-tint-blue-line bg-tint-blue-bg p-3">
            <div class="flex items-center justify-between gap-2">
                <label for="fx-amount" class="text-xs font-bold uppercase tracking-wider text-tint-blue-tx">
                    Tutar ve Kaynak
                </label>
                <span class="rounded-md bg-tint-blue-icon px-2 py-0.5 text-xs font-bold text-tint-blue-tx" data-fx-from-badge>USD</span>
            </div>

            <input
                id="fx-amount"
                data-fx-amount
                inputmode="decimal"
                value="100"
                autocomplete="off"
                placeholder="0"
                class="block min-h-12 w-full rounded-xl border-2 border-tint-blue-line bg-card px-3 text-right text-2xl font-extrabold tabular-nums text-tx focus:border-tint-blue-tx"
            >

            <select
                id="fx-from"
                data-fx-from
                aria-label="Kaynak döviz"
                class="block min-h-11 w-full rounded-xl border-2 border-tint-blue-line bg-card px-2.5 text-sm font-bold text-tint-blue-tx focus:border-tint-blue-tx"
            >
                @foreach ($converter as $c)
                    <option value="{{ $c['code'] }}" @selected($c['code'] === 'USD')>{{ $c['flag'] }} {{ $c['code'] }} · {{ $c['name'] }}</option>
                @endforeach
            </select>

            @if ($chipCodes !== [])
                <div class="grid grid-cols-5 gap-1" role="group" aria-label="Hızlı kaynak döviz seçimi">
                    @foreach ($chipCodes as $code)
                        <button
                            type="button"
                            data-fx-quick-from="{{ $code }}"
                            class="min-h-11 rounded-lg border border-tint-blue-line bg-card px-1 text-xs font-bold text-tint-blue-tx transition-colors hover:bg-tint-blue-icon"
                        >{{ $code }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- 2. Hedef Döviz (Mor kutu) --}}
        <div class="flex min-w-0 flex-col justify-between gap-2.5 rounded-xl border-2 border-tint-purple-line bg-tint-purple-bg p-3">
            <div class="flex items-center justify-between gap-2">
                <label for="fx-to" class="text-xs font-bold uppercase tracking-wider text-tint-purple-tx">
                    Hedef Döviz
                </label>
                <span class="rounded-md bg-tint-purple-icon px-2 py-0.5 text-xs font-bold text-tint-purple-tx" data-fx-to-badge>TRY</span>
            </div>

            <select
                id="fx-to"
                data-fx-to
                class="block min-h-12 w-full rounded-xl border-2 border-tint-purple-line bg-card px-2.5 text-base font-bold text-tint-purple-tx focus:border-tint-purple-tx"
            >
                @foreach ($converter as $c)
                    <option value="{{ $c['code'] }}" @selected($c['code'] === 'TRY')>{{ $c['flag'] }} {{ $c['code'] }} · {{ $c['name'] }}</option>
                @endforeach
            </select>

            @if ($chipCodes !== [])
                <div class="grid grid-cols-5 gap-1" role="group" aria-label="Hızlı hedef döviz seçimi">
                    @foreach ($chipCodes as $code)
                        <button
                            type="button"
                            data-fx-quick-to="{{ $code }}"
                            class="min-h-11 rounded-lg border border-tint-purple-line bg-card px-1 text-xs font-bold text-tint-purple-tx transition-colors hover:bg-tint-purple-icon"
                        >{{ $code }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- 3. Komisyon (Kehribar kutu) --}}
        <div class="flex min-w-0 flex-col justify-between gap-2.5 rounded-xl border-2 border-tint-amber-line bg-tint-amber-bg p-3">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-xs font-bold uppercase tracking-wider text-tint-amber-tx">Komisyon</span>
                <span
                    data-fx-comm-status
                    aria-live="polite"
                    class="rounded-md bg-tint-amber-icon px-2 py-0.5 text-xs font-bold text-tint-amber-tx"
                >{{ $commSaved && $commType !== 'none' ? 'Kayıtlı' : 'Komisyonsuz' }}</span>
            </div>

            {{-- Komisyon türü (Yok / % / Tutar) --}}
            <div class="grid grid-cols-3 gap-1" role="group" aria-label="Komisyon türü">
                <button type="button" data-fx-comm-type="none" class="min-h-11 rounded-lg border-2 px-1.5 text-xs font-bold transition-colors">Yok</button>
                <button type="button" data-fx-comm-type="percent" class="min-h-11 rounded-lg border-2 px-1.5 text-xs font-bold transition-colors">Yüzde (%)</button>
                <button type="button" data-fx-comm-type="fixed" class="min-h-11 rounded-lg border-2 px-1.5 text-xs font-bold transition-colors">Tutar</button>
            </div>

            {{-- Komisyon yönü ve değeri --}}
            <div data-fx-comm-controls @class(['flex flex-col gap-1.5', 'hidden' => $commType === 'none']) @if ($commType === 'none') hidden @endif>
                <div class="grid grid-cols-2 gap-1" role="group" aria-label="Komisyon yönü">
                    <button type="button" data-fx-comm-dir="add" class="min-h-11 rounded-lg border-2 px-2 text-xs font-bold transition-colors">+ Ekle</button>
                    <button type="button" data-fx-comm-dir="subtract" class="min-h-11 rounded-lg border-2 px-2 text-xs font-bold transition-colors">- Düş</button>
                </div>

                <div class="flex items-stretch">
                    <label for="fx-comm-val" class="sr-only">Komisyon değeri</label>
                    <input
                        id="fx-comm-val"
                        data-fx-comm-val
                        inputmode="decimal"
                        value="{{ $commValFormatted }}"
                        placeholder="0"
                        autocomplete="off"
                        class="block min-h-11 min-w-0 flex-1 rounded-l-xl border-2 border-r-0 border-tint-amber-line bg-card px-2.5 text-right text-base font-extrabold tabular-nums text-tx focus:border-tint-amber-tx"
                    >
                    <span
                        data-fx-comm-unit
                        class="inline-flex min-h-11 min-w-12 shrink-0 items-center justify-center rounded-r-xl border-2 border-tint-amber-line bg-tint-amber-icon px-2 text-xs font-extrabold text-tint-amber-tx"
                    >%</span>
                </div>
            </div>

            {{-- Sıfırla / Kaydet --}}
            <div class="flex flex-col gap-1">
                <div class="grid grid-cols-[auto_1fr] gap-1.5">
                    <button
                        type="button"
                        data-fx-comm-reset
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-tint-amber-line bg-card px-2.5 text-xs font-bold text-tx transition-colors hover:bg-tint-amber-icon"
                    >Sıfırla</button>
                    <button
                        type="button"
                        data-fx-comm-save
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border-2 border-acc-strong bg-acc px-3 text-xs font-bold text-on-acc transition-colors hover:bg-acc-strong"
                    >Kaydet</button>
                </div>
                <p data-fx-comm-msg class="text-xs font-semibold text-tint-amber-tx" aria-live="polite"></p>
            </div>
        </div>

        {{-- 4. Büyük Sonuç Kutusu (Yeşil kutu) --}}
        <div class="flex min-w-0 flex-col justify-between gap-2.5 rounded-xl border-2 border-tint-green-line bg-tint-green-bg p-3">
            <div class="flex items-center justify-between gap-1.5">
                <span class="text-xs font-bold uppercase tracking-wider text-tint-green-tx">Çeviri Sonucu</span>
                <button
                    type="button"
                    data-fx-copy
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-tint-green-line bg-card px-2.5 text-xs font-bold text-tint-green-tx transition-colors hover:bg-tint-green-icon"
                >Kopyala</button>
            </div>

            <div class="min-w-0">
                <div
                    data-fx-result
                    aria-live="polite"
                    class="break-words text-2xl font-extrabold leading-tight tracking-tight tabular-nums text-tint-green-tx sm:text-3xl"
                >—</div>
                <p data-fx-formula class="mt-1 text-xs font-semibold tabular-nums text-tx"></p>
            </div>

            <div data-fx-breakdown hidden class="hidden flex-col gap-0.5 rounded-lg border border-tint-green-line bg-card px-2.5 py-1.5 text-xs font-semibold tabular-nums text-tx">
                <span data-fx-base-result></span>
                <span data-fx-comm-result class="text-tint-amber-tx"></span>
            </div>
        </div>
    </div>
</section>
