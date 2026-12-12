<div data-fx-quick class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto_1fr_1fr]">
    <script type="application/json" data-fx-data>@json($converter)</script>
    <div>
        <label for="fx-amount" class="block text-sm text-mut">Tutar</label>
        <input id="fx-amount" data-fx-amount inputmode="decimal" value="1" class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
    </div>
    <div>
        <label for="fx-from" class="block text-sm text-mut">Kaynak</label>
        <select id="fx-from" data-fx-from class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
            @foreach ($converter as $c)<option value="{{ $c['code'] }}" @selected($c['code'] === 'USD')>{{ $c['code'] }} · {{ $c['name'] }}</option>@endforeach
        </select>
    </div>
    <div class="flex items-end">
        <button type="button" data-fx-swap aria-label="Kaynak ve hedefi değiştir" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-field bg-card text-tx hover:bg-well">⇄</button>
    </div>
    <div>
        <label for="fx-to" class="block text-sm text-mut">Hedef</label>
        <select id="fx-to" data-fx-to class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
            @foreach ($converter as $c)<option value="{{ $c['code'] }}" @selected($c['code'] === 'TRY')>{{ $c['code'] }} · {{ $c['name'] }}</option>@endforeach
        </select>
    </div>
    <div>
        <label for="fx-type" class="block text-sm text-mut">Kur Tipi</label>
        <select id="fx-type" data-fx-type class="mt-1 block min-h-11 w-full rounded-lg border border-field bg-card px-3 text-tx">
            @foreach ($rateTypes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
        </select>
    </div>
    <p class="sm:col-span-2 lg:col-span-5 text-sm text-mut">Sonuç: <strong data-fx-result class="text-lg tabular-nums text-tx" aria-live="polite">—</strong></p>
</div>
