@props(['surface' => 'nav'])

{{--
    Açık / koyu tema düğmesi. İkon MEVCUT temayı gösterir (güneş = açık, ay =
    koyu); `aria-pressed` koyu temanın açık olup olmadığını söyler, durumu
    resources/js/theme.js günceller. `surface`: 'nav' koyu kenar çubuğu
    yüzeyinde, 'page' açık/koyu sayfa zemininde kullanılır.
--}}
<button type="button" data-theme-toggle aria-pressed="false" aria-label="Koyu tema" title="Açık / koyu tema"
        {{ $attributes->class([
            'flex size-11 shrink-0 items-center justify-center rounded-full border-2 transition-colors',
            'border-acc text-acc hover:bg-nav-well dark:border-tint-blue-tx dark:text-tint-blue-tx' => $surface === 'nav',
            'border-acc-tx text-acc-tx hover:bg-well dark:border-tint-blue-tx dark:text-tint-blue-tx' => $surface === 'page',
        ]) }}>
    {{-- Güneş (açık tema) --}}
    <svg viewBox="0 0 20 20" fill="currentColor" class="size-5 dark:hidden" aria-hidden="true">
        <circle cx="10" cy="10" r="3.6"/>
        <path d="M10 2.2v2M10 15.8v2M2.2 10h2M15.8 10h2M4.5 4.5l1.4 1.4M14.1 14.1l1.4 1.4M4.5 15.5l1.4-1.4M14.1 5.9l1.4-1.4"
              stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none"/>
    </svg>
    {{-- Ay (koyu tema) --}}
    <svg viewBox="0 0 20 20" fill="currentColor" class="hidden size-5 dark:block" aria-hidden="true">
        <path d="M16.5 12.3A7 7 0 017.7 3.5a7 7 0 108.8 8.8z"/>
    </svg>
</button>
