@props([
    // [['href' => ..., 'label' => ..., 'active' => bool], ...]
    'items',
    'label',
    'variant' => 'underline',
])

{{--
    Bağlantı tabanlı sekmeler: her sekme ayrı bir adrestir (yer imi ve geri
    tuşu doğal çalışır), JS yoktur. Etkin sekme `aria-current="page"` taşır.
    Kaydırma çubuğu üretmemesi için `flex-wrap` kullanılır; tüm başlıklar
    buton görünümündedir (14 Aralık 2026 kullanıcı talebi).
--}}
<nav aria-label="{{ $label }}" {{ $attributes->class('min-w-0') }}>
    <ul @class([
        'flex flex-wrap items-center gap-2' => $variant === 'underline',
        'flex flex-wrap items-center gap-1.5 rounded-xl border border-line bg-well p-1' => $variant === 'pill',
    ])>
        @foreach ($items as $item)
            <li>
                <a href="{{ $item['href'] }}"
                   @if ($item['active']) aria-current="page" @endif
                   @class([
                       'inline-flex min-h-11 items-center justify-center rounded-lg border text-sm transition-colors',
                       'px-4' => $variant === 'underline',
                       'px-3.5' => $variant === 'pill',
                       'border-acc-strong bg-acc font-semibold text-on-acc hover:bg-acc-strong' => $item['active'],
                       'border-field bg-card font-medium text-tx hover:bg-well' => $variant === 'underline' && ! $item['active'],
                       'border-line bg-card font-medium text-tx hover:bg-bg' => $variant === 'pill' && ! $item['active'],
                   ])>{{ $item['label'] }}</a>
            </li>
        @endforeach
    </ul>
</nav>
