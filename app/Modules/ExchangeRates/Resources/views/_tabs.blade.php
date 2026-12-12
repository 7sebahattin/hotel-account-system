<x-ui.tabs label="Döviz kurları" :items="[
    ['href' => route('exchange-rates.index', ['tarih' => $date]), 'label' => 'Günlük Kurlar', 'active' => $view === 'gunluk'],
    ['href' => route('exchange-rates.index', ['gorunum' => 'gecmis', 'tarih' => $date]), 'label' => 'Tarihçe (Gün Gün)', 'active' => $view === 'gecmis'],
]"/>
