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
    class="rounded-2xl border-2 border-acc bg-card p-4 sm:p-5"
>
    <script type="application/json" data-fx-data>@json($converter)</script>

    {{-- Üst şerit: başlık, canlı birim kur rozeti ve kur tipi --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
        <div class="flex items-center gap-3">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-acc text-on-acc" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6">
                    <path d="{{ NavIcons::path('swap') }}" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
            <div>
                <h2 class="text-lg font-bold text-tx">Hızlı Çeviri</h2>
                <p class="text-xs font-medium text-tx" data-fx-unit-rate>Birim kur hesaplanıyor…</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <label for="fx-type" class="text-xs font-bold uppercase tracking-wide text-acc-tx">Kur Tipi</label>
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

    {{-- 1. Satır: Tutar & Kaynak Döviz | Değiştir | Hedef Döviz --}}
    <div class="mt-4 grid gap-3 lg:grid-cols-[1.25fr_auto_1fr] lg:items-stretch">
        {{-- Tutar ve Kaynak Döviz (Mavi kutu) --}}
        <div class="flex flex-col justify-between gap-3 rounded-xl border-2 border-tint-blue-line bg-tint-blue-bg p-4">
            <div class="flex items-center justify-between gap-2">
                <label for="fx-amount" class="text-xs font-bold uppercase tracking-wider text-tint-blue-tx">
                    Tutar ve Kaynak Döviz
                </label>
                <span class="rounded-md bg-tint-blue-icon px-2 py-0.5 text-xs font-bold text-tint-blue-tx" data-fx-from-badge>USD</span>
            </div>

            <div class="grid gap-2.5 sm:grid-cols-[1.15fr_1fr]">
                <input
                    id="fx-amount"
                    data-fx-amount
                    inputmode="decimal"
                    value="100"
                    autocomplete="off"
                    placeholder="0"
                    class="block min-h-14 w-full rounded-xl border-2 border-tint-blue-line bg-card px-4 text-right text-2xl font-extrabold tabular-nums text-tx focus:border-tint-blue-tx sm:text-3xl"
                >
                <select
                    id="fx-from"
                    data-fx-from
                    aria-label="Kaynak döviz"
                    class="block min-h-14 w-full rounded-xl border-2 border-tint-blue-line bg-card px-3 text-base font-bold text-tint-blue-tx focus:border-tint-blue-tx sm:text-lg"
                >
                    @foreach ($converter as $c)
                        <option value="{{ $c['code'] }}" @selected($c['code'] === 'USD')>{{ $c['flag'] }} {{ $c['code'] }} · {{ $c['name'] }}</option>
                    @endforeach
                </select>
            </div>

            @if ($chipCodes !== [])
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Hızlı kaynak döviz seçimi">
                    @foreach ($chipCodes as $code)
                        <button
                            type="button"
                            data-fx-quick-from="{{ $code }}"
                            class="min-h-11 rounded-lg border border-tint-blue-line bg-card px-3 text-xs font-bold text-tint-blue-tx transition-colors hover:bg-tint-blue-icon"
                        >{{ $code }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Yön Değiştir (Altın buton) --}}
        <div class="flex items-center justify-center">
            <button
                type="button"
                data-fx-swap
                aria-label="Kaynak ve hedef dövizi değiştir"
                title="Kaynak ve hedefi değiştir"
                class="inline-flex min-h-12 min-w-12 items-center justify-center gap-1.5 rounded-xl border-2 border-acc-strong bg-acc px-4 text-base font-bold text-on-acc transition-colors hover:bg-acc-strong lg:h-14 lg:w-14 lg:px-0"
            >
                <span aria-hidden="true" class="text-xl leading-none">⇄</span>
                <span class="text-sm lg:sr-only">Değiştir</span>
            </button>
        </div>

        {{-- Hedef Döviz (Mor kutu) --}}
        <div class="flex flex-col justify-between gap-3 rounded-xl border-2 border-tint-purple-line bg-tint-purple-bg p-4">
            <div class="flex items-center justify-between gap-2">
                <label for="fx-to" class="text-xs font-bold uppercase tracking-wider text-tint-purple-tx">
                    Hedef Döviz
                </label>
                <span class="rounded-md bg-tint-purple-icon px-2 py-0.5 text-xs font-bold text-tint-purple-tx" data-fx-to-badge>TRY</span>
            </div>

            <select
                id="fx-to"
                data-fx-to
                class="block min-h-14 w-full rounded-xl border-2 border-tint-purple-line bg-card px-3 text-base font-bold text-tint-purple-tx focus:border-tint-purple-tx sm:text-lg"
            >
                @foreach ($converter as $c)
                    <option value="{{ $c['code'] }}" @selected($c['code'] === 'TRY')>{{ $c['flag'] }} {{ $c['code'] }} · {{ $c['name'] }}</option>
                @endforeach
            </select>

            @if ($chipCodes !== [])
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Hızlı hedef döviz seçimi">
                    @foreach ($chipCodes as $code)
                        <button
                            type="button"
                            data-fx-quick-to="{{ $code }}"
                            class="min-h-11 rounded-lg border border-tint-purple-line bg-card px-3 text-xs font-bold text-tint-purple-tx transition-colors hover:bg-tint-purple-icon"
                        >{{ $code }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- 2. Satır: Komisyon (Kehribar kutu) + Büyük Sonuç (Yeşil kutu) --}}
    <div class="mt-4 grid gap-3 lg:grid-cols-[1fr_1.15fr] lg:items-stretch">
        {{-- Komisyon Kutusu --}}
        <div class="flex flex-col justify-between gap-3 rounded-xl border-2 border-tint-amber-line bg-tint-amber-bg p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-tint-amber-tx">Komisyon</span>
                <span
                    data-fx-comm-status
                    aria-live="polite"
                    class="rounded-md bg-tint-amber-icon px-2.5 py-0.5 text-xs font-bold text-tint-amber-tx"
                >{{ $commSaved && $commType !== 'none' ? 'Kayıtlı' : 'Komisyonsuz' }}</span>
            </div>

            {{-- Komisyon tipi seçimi (Yok / Yüzde / Tutar) --}}
            <div class="flex flex-wrap gap-1.5" role="group" aria-label="Komisyon türü">
                <button type="button" data-fx-comm-type="none" class="min-h-11 flex-1 rounded-lg border-2 px-3 text-sm font-bold transition-colors">Yok</button>
                <button type="button" data-fx-comm-type="percent" class="min-h-11 flex-1 rounded-lg border-2 px-3 text-sm font-bold transition-colors">Yüzde (%)</button>
                <button type="button" data-fx-comm-type="fixed" class="min-h-11 flex-1 rounded-lg border-2 px-3 text-sm font-bold transition-colors">Tutar</button>
            </div>

            {{-- Komisyon yönü ve değer girişi --}}
            <div data-fx-comm-controls @class(['grid gap-2 sm:grid-cols-[auto_1fr]', 'hidden' => $commType === 'none']) @if ($commType === 'none') hidden @endif>
                <div class="flex gap-1.5" role="group" aria-label="Komisyon yönü">
                    <button type="button" data-fx-comm-dir="add" class="min-h-11 rounded-lg border-2 px-3 text-sm font-bold transition-colors">+ Ekle</button>
                    <button type="button" data-fx-comm-dir="subtract" class="min-h-11 rounded-lg border-2 px-3 text-sm font-bold transition-colors">- Düş</button>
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
                        class="block min-h-11 w-full rounded-l-xl border-2 border-r-0 border-tint-amber-line bg-card px-3 text-right text-lg font-extrabold tabular-nums text-tx focus:border-tint-amber-tx"
                    >
                    <span
                        data-fx-comm-unit
                        class="inline-flex min-h-11 min-w-14 items-center justify-center rounded-r-xl border-2 border-tint-amber-line bg-tint-amber-icon px-2.5 text-sm font-extrabold text-tint-amber-tx"
                    >%</span>
                </div>
            </div>

            {{-- Kaydet / Sıfırla --}}
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <p data-fx-comm-msg class="text-xs font-semibold text-tint-amber-tx" aria-live="polite"></p>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        data-fx-comm-reset
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-tint-amber-line bg-card px-3 text-xs font-bold text-tx transition-colors hover:bg-tint-amber-icon"
                    >Sıfırla</button>
                    <button
                        type="button"
                        data-fx-comm-save
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border-2 border-acc-strong bg-acc px-4 text-sm font-bold text-on-acc transition-colors hover:bg-acc-strong"
                    >Komisyonu Kaydet</button>
                </div>
            </div>
        </div>

        {{-- Büyük Sonuç Kutusu (Yeşil kutu) --}}
        <div class="flex flex-col justify-between gap-3 rounded-xl border-2 border-tint-green-line bg-tint-green-bg p-4 sm:p-5">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-tint-green-tx">Çeviri Sonucu</span>
                <button
                    type="button"
                    data-fx-copy
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-tint-green-line bg-card px-3 text-xs font-bold text-tint-green-tx transition-colors hover:bg-tint-green-icon"
                >Sonucu Kopyala</button>
            </div>

            <div class="py-1">
                <div
                    data-fx-result
                    aria-live="polite"
                    class="break-words text-3xl font-extrabold tracking-tight tabular-nums text-tint-green-tx sm:text-4xl"
                >—</div>
                <p data-fx-formula class="mt-1.5 text-sm font-semibold tabular-nums text-tx"></p>
            </div>

            <div data-fx-breakdown hidden class="hidden flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-tint-green-line bg-card px-3 py-2 text-xs font-semibold tabular-nums text-tx">
                <span data-fx-base-result></span>
                <span data-fx-comm-result class="text-tint-amber-tx"></span>
            </div>
        </div>
    </div>
</section>
