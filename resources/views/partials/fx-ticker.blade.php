@auth
    @can(\App\Modules\Authorization\Enums\Permission::ExchangeRatesView->value)
        @php
            $fxTickerRates = app(\App\Modules\ExchangeRates\Services\ExchangeRateService::class)->headerTickerRates();
            $fxTickerDate = $fxTickerRates[0]['rate_date'] ?? null;
        @endphp

        <div class="pointer-events-none absolute inset-x-0 top-5 z-20 hidden lg:flex justify-center px-6">
            <a href="{{ route('exchange-rates.index') }}"
               class="fx-ticker-card pointer-events-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-acc-tx"
               data-fx-ticker
               data-fx-ticker-interval="3000"
               title="{{ $fxTickerDate ? 'Günlük döviz kurları (' . $fxTickerDate . ')' : 'Günlük döviz kurları' }}"
               aria-label="Günlük döviz kurlarına git">
                <span class="fx-ticker-stage">
                    @foreach ($fxTickerRates as $index => $item)
                        <span class="fx-ticker-slide {{ $index === 0 ? 'is-active' : '' }}"
                              data-fx-ticker-slide
                              data-currency-code="{{ $item['code'] }}"
                              aria-hidden="{{ $index === 0 ? 'false' : 'true' }}">
                            <span class="fx-ticker-badge fx-ticker-badge--{{ $item['tone'] }}" aria-hidden="true">
                                {{ $item['symbol'] }}
                            </span>
                            <span class="fx-ticker-code">{{ $item['code'] }}</span>
                            <span class="fx-ticker-rate tabular-nums">{{ $item['rate_formatted'] }}</span>
                        </span>
                    @endforeach
                </span>

                <span class="fx-ticker-dots" aria-hidden="true">
                    @foreach ($fxTickerRates as $index => $item)
                        <span class="fx-ticker-dot {{ $index === 0 ? 'is-active' : '' }}"
                              data-fx-ticker-dot
                              @if ($index === 0) aria-current="true" @endif></span>
                    @endforeach
                </span>
            </a>
        </div>
    @endcan
@endauth
