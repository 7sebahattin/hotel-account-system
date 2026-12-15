import './monthly-account.js';
import './statements.js';
import './stays.js';
import './popover.js';
import './payments.js';
import './personnel.js';
import './offers.js';
import './date-paste.js';
import './theme.js';
import './session-timeout.js';
import { initFxTickers } from './fx-ticker.js';

document.addEventListener('DOMContentLoaded', () => initFxTickers());

/*
 * Mobil kenar çubuğu çekmecesi.
 *
 * Harici bir JS paketi eklenmedi: bu davranış için birkaç satır yeterli.
 * Masaüstünde kenar çubuğu zaten sabit; bu kod yalnızca mobil çekmeceyi açar/kapatır.
 *
 * Gün 9.6: çekmece artık BİRİNCİL gezinme değil — alt gezinme çubuğundaki
 * "Daha Fazla" sekmesiyle açılan ikincil menüdür. Mobil PWA/temizlik turunda
 * üst çubuktaki hamburger KALDIRILDI (kullanıcı talimatı §2) — artık onu açan
 * tek tetikleyici alt çubuktaki "Daha Fazla"dır. Kod yine de `[data-sidebar-
 * toggle]` ile işaretlenmiş HER öğeyi genel olarak yönetir (sabit bir sayıya
 * bağlı değildir), böylece tetikleyici sayısı değişse de bozulmaz.
 */
const drawer = {
    panel: null,
    overlay: null,
    bottomNav: null,
    toggles: [],
    lastToggle: null,
    mobileQuery: null,

    isOpen() {
        return !this.panel?.classList.contains('-translate-x-full');
    },

    /**
     * Kapalıyken (ekran dışındayken) panel `inert` olur: içindeki linkler ve
     * "Menüyü kapat" düğmesi Tab sırasından ve ekran okuyucudan çıkar.
     *
     * Bu olmadan klavye kullanıcısı "İçeriğe atla"dan sonra görünmeyen, ekran
     * dışındaki çekmece içeriğine atlıyordu — gerçek bir klavye tuzağıydı.
     *
     * Masaüstünde (md ve üzeri) panel CSS ile her zaman görünür ve sabittir;
     * orada `inert` hiçbir zaman uygulanmaz. Sınır, Tailwind'in `md:` kırılım
     * noktasıyla (768px) birebir eşleşir — `md:translate-x-0` da aynı sınırı kullanır.
     */
    syncInert() {
        if (!this.panel) return;

        const shouldBeInert = this.mobileQuery !== null && !this.mobileQuery.matches && !this.isOpen();
        this.panel.toggleAttribute('inert', shouldBeInert);
    },

    open(trigger) {
        this.lastToggle = trigger ?? this.lastToggle;
        this.panel?.classList.remove('-translate-x-full');
        this.overlay?.classList.remove('hidden');
        this.toggles.forEach((toggle) => toggle.setAttribute('aria-expanded', 'true'));
        document.body.classList.add('overflow-hidden', 'md:overflow-auto');
        // Çekmece açıkken alt gezinme çubuğu görsel olarak overlay'in ALTINDA kalır
        // (bkz. z-index); `inert` bunu klavye/ekran okuyucu için de doğru yapar —
        // aksi hâlde çekmecedeki son bağlantıdan sonra Tab, örtülü alt çubuğa düşerdi.
        this.bottomNav?.setAttribute('inert', '');
        this.syncInert();
    },

    close({ restoreFocus = false } = {}) {
        if (!this.isOpen()) {
            this.syncInert();

            return;
        }

        this.panel?.classList.add('-translate-x-full');
        this.overlay?.classList.add('hidden');
        this.toggles.forEach((toggle) => toggle.setAttribute('aria-expanded', 'false'));
        document.body.classList.remove('overflow-hidden', 'md:overflow-auto');
        this.bottomNav?.removeAttribute('inert');
        this.syncInert();

        // Klavye kullanıcısı çekmeceyi kapattığında odak boşlukta kalmamalı;
        // hangi tetikleyici açtıysa odak ona döner.
        if (restoreFocus) this.lastToggle?.focus();
    },
};

document.addEventListener('DOMContentLoaded', () => {
    drawer.panel = document.querySelector('[data-sidebar]');
    drawer.overlay = document.querySelector('[data-sidebar-overlay]');
    drawer.bottomNav = document.querySelector('[data-bottom-nav]');
    drawer.toggles = Array.from(document.querySelectorAll('[data-sidebar-toggle]'));

    if (!drawer.panel || drawer.toggles.length === 0) {
        return;
    }

    drawer.mobileQuery = window.matchMedia('(min-width: 768px)');
    drawer.mobileQuery.addEventListener('change', () => drawer.syncInert());
    drawer.syncInert();

    drawer.toggles.forEach((toggle) => {
        toggle.addEventListener('click', (event) => {
            drawer.isOpen() ? drawer.close() : drawer.open(event.currentTarget);
        });
    });

    drawer.overlay?.addEventListener('click', () => drawer.close());

    document
        .querySelector('[data-sidebar-close]')
        ?.addEventListener('click', () => drawer.close({ restoreFocus: true }));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            drawer.close({ restoreFocus: true });
        }
    });
});

/**
 * Global "+ Hızlı İşlem" menüsü (Gün 11).
 *
 * Mobil PWA/temizlik turunda mobil üst çubuktaki tetikleyici KALDIRILDI
 * (kullanıcı talimatı §2 — her kısayolun kendi index sayfasında zaten aynı
 * "oluştur" butonu var); kalan tek tetikleyici masaüstü Lemon Bar'dadır
 * (`hidden md:flex`). Kod genel kalır — `drawer` nesnesindeki desenin aynısı:
 * sıfır veya daha fazla tetikleyiciyle çalışır, her biri kendi panelini
 * açar/kapatır, aynı anda yalnızca bir panel açık kalır.
 */
function initQuickActions() {
    const roots = Array.from(document.querySelectorAll('[data-quick-action]'));
    if (roots.length === 0) return;

    const entries = roots.map((root) => ({
        root,
        toggle: root.querySelector('[data-quick-action-toggle]'),
        panel: root.querySelector('[data-quick-action-panel]'),
    })).filter((entry) => entry.toggle && entry.panel);

    const closeAll = ({ except = null, restoreFocus = false } = {}) => {
        entries.forEach((entry) => {
            if (entry === except) return;
            if (entry.panel.hidden) return;

            entry.panel.hidden = true;
            entry.toggle.setAttribute('aria-expanded', 'false');
            entry.toggle.setAttribute('aria-label', 'Hızlı işlemleri aç');
            entry.toggle.querySelector('svg')?.classList.remove('rotate-45');
            if (restoreFocus) entry.toggle.focus();
        });
    };

    entries.forEach((entry) => {
        entry.toggle.addEventListener('click', () => {
            const isOpen = !entry.panel.hidden;
            closeAll();

            if (!isOpen) {
                entry.panel.hidden = false;
                entry.toggle.setAttribute('aria-expanded', 'true');
                entry.toggle.setAttribute('aria-label', 'Hızlı işlemleri kapat');
                entry.toggle.querySelector('svg')?.classList.add('rotate-45');
                entry.panel.querySelector('a')?.focus();
            }
        });
    });

    document.addEventListener('click', (event) => {
        const target = event.target;
        const insideAny = entries.some((entry) => entry.root.contains(target));
        if (!insideAny) closeAll();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeAll({ restoreFocus: true });
    });
}

document.addEventListener('DOMContentLoaded', initQuickActions);

function initQuickMenuSettings() {
    const form = document.querySelector('[data-shortcut-form]');
    const template = document.querySelector('[data-shortcut-template]');
    if (!form || !template) return;

    const list = form.querySelector('[data-shortcut-list]');
    const empty = form.querySelector('[data-shortcut-empty]');
    const add = form.querySelector('[data-shortcut-add]');

    const renumber = () => {
        const rows = Array.from(list.querySelectorAll('[data-shortcut-row]'));
        rows.forEach((row, index) => {
            row.querySelector('[data-shortcut-position]').textContent = `Kısayol ${index + 1}`;
            row.querySelectorAll('[data-shortcut-field]').forEach((field) => {
                field.name = `shortcuts[${index}][${field.dataset.shortcutField}]`;
            });
            row.querySelector('[data-shortcut-up]').disabled = index === 0;
            row.querySelector('[data-shortcut-down]').disabled = index === rows.length - 1;
        });
        empty.classList.toggle('hidden', rows.length > 0);
        add.disabled = rows.length >= 12 || add.dataset.noTargets === 'true';
    };

    add.addEventListener('click', () => {
        if (list.children.length >= 12) return;
        list.insertAdjacentHTML('beforeend', template.innerHTML);
        renumber();
        list.lastElementChild?.querySelector('input[type="text"]')?.focus();
    });

    list.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        const row = button?.closest('[data-shortcut-row]');
        if (!row) return;
        if (button.matches('[data-shortcut-remove]')) {
            row.remove();
            renumber();
            add.focus();
        } else if (button.matches('[data-shortcut-up]') && row.previousElementSibling) {
            row.previousElementSibling.before(row);
            renumber();
            row.querySelector('[data-shortcut-up]').focus();
        } else if (button.matches('[data-shortcut-down]') && row.nextElementSibling) {
            row.nextElementSibling.after(row);
            renumber();
            row.querySelector('[data-shortcut-down]').focus();
        }
    });

    renumber();
}

document.addEventListener('DOMContentLoaded', initQuickMenuSettings);





/**
 * Çift gönderim koruması.
 *
 * Aynı formun iki kez gönderilmesi, bu uygulamada iki konaklama ya da iki
 * tahsilat kaydı demektir; cari defter append-only olduğu için sonucu elle
 * ters kayıtla düzeltmek gerekir. Bu yüzden ikinci gönderim engellenir.
 *
 * Buton `disabled` yapılırken iki tuzak vardır ve ikisi de burada çözülür:
 *
 *  1. Devre dışı bırakılan bir submit butonunun `name`/`value` çifti istek
 *     gövdesine GİRMEZ. Bu yüzden devre dışı bırakma `setTimeout(0)` ile
 *     tarayıcı gövdeyi topladıktan SONRA yapılır.
 *  2. Doğrulama hatası veya `formnovalidate` yüzünden gönderim iptal olursa
 *     form kilitli kalmamalıdır; `invalid` olayında kilit açılır.
 */
function initSubmitGuard() {
    document.addEventListener(
        'submit',
        (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-allow-resubmit')) return;

            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }

            form.dataset.submitting = '1';

            const buttons = form.querySelectorAll('button[type="submit"], button:not([type])');

            window.setTimeout(() => {
                buttons.forEach((button) => {
                    button.disabled = true;
                    button.setAttribute('aria-disabled', 'true');
                });
            }, 0);
        },
        true
    );

    // Tarayıcı doğrulaması gönderimi durdurduysa form yeniden denenebilmeli.
    document.addEventListener(
        'invalid',
        (event) => {
            const form = event.target instanceof HTMLElement ? event.target.closest('form') : null;
            if (!form) return;

            delete form.dataset.submitting;
            form.querySelectorAll('button[aria-disabled="true"]').forEach((button) => {
                button.disabled = false;
                button.removeAttribute('aria-disabled');
            });
        },
        true
    );

    // Geri tuşuyla bfcache'ten dönen sayfada butonlar kilitli kalmasın.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;

        document.querySelectorAll('form[data-submitting]').forEach((form) => {
            delete form.dataset.submitting;
            form.querySelectorAll('button[aria-disabled="true"]').forEach((button) => {
                button.disabled = false;
                button.removeAttribute('aria-disabled');
            });
        });
    });
}

document.addEventListener('DOMContentLoaded', initSubmitGuard);

/**
 * Konaklama formu — ücret giriş şekli.
 *
 * Yalnızca UX içindir: alanları gösterip gizler ve hesaplanan toplamı yazar.
 * Kaydedilen tutar HER ZAMAN sunucuda yeniden hesaplanır (StayService);
 * buradaki değer istek gövdesine hiç girmez.
 *
 * Hesap tamsayı kuruş üzerinden yapılır — kayan nokta kullanılmaz.
 */
function initStayPricing() {
    const root = document.querySelector('[data-stay-pricing]');
    if (!root) return;

    const modeSelect = root.querySelector('[data-pricing-mode]');
    const rateInput = root.querySelector('[data-daily-rate]');
    const currencySelect = root.querySelector('[data-currency]');
    const checkIn = root.querySelector('[data-check-in]');
    const checkOut = root.querySelector('[data-check-out]');
    const totalGroups = root.querySelectorAll('[data-pricing-total]');
    const dailyGroups = root.querySelectorAll('[data-pricing-daily]');
    const totalOutput = root.querySelector('[data-daily-total]');
    const amountInput = root.querySelector('[name="amount"]');
    const exchangeRateGroup = root.querySelector('[data-exchange-rate-group]');
    const exchangeRateInput = root.querySelector('[data-exchange-rate]');
    const exchangeRatePreview = root.querySelector('[data-exchange-rate-preview]');

    // Sembol JS'de sabit bir listeye bağlanmaz: her <option> kendi sembolünü
    // `data-symbol` ile taşır (bkz. Currency::symbol(), PHP tarafındaki tek kaynak).
    // Sembolü bilinmeyen/eşleşmeyen bir para birimi için ISO kodu gösterilir.
    const currencySymbol = () => {
        const option = currencySelect?.selectedOptions?.[0];
        return option?.dataset.symbol || currencySelect?.value || 'TRY';
    };

    // '2.500,50' / '2500.5' → 250050 kuruş. Geçersizse null.
    const toMinorUnits = (raw) => {
        const value = String(raw ?? '').trim().replace(/\s/g, '').replace(',', '.');
        const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(value);
        if (!match) return null;
        return parseInt(match[1], 10) * 100 + parseInt((match[2] ?? '').padEnd(2, '0'), 10);
    };

    const formatMinorUnits = (minor, symbol) => {
        const whole = String(Math.trunc(minor / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const fraction = String(minor % 100).padStart(2, '0');
        return `${whole},${fraction} ${symbol}`;
    };

    const nights = () => {
        if (!checkIn?.value || !checkOut?.value) return null;
        const from = Date.parse(`${checkIn.value}T00:00:00Z`);
        const to = Date.parse(`${checkOut.value}T00:00:00Z`);
        if (Number.isNaN(from) || Number.isNaN(to)) return null;
        const diff = Math.round((to - from) / 86400000);
        return diff >= 1 ? diff : null;
    };

    const renderTotal = () => {
        if (!totalOutput) return;
        const count = nights();
        const rate = toMinorUnits(rateInput?.value);
        if (count === null || rate === null || rate === 0) {
            totalOutput.textContent = '—';
            return;
        }
        const symbol = currencySymbol();
        totalOutput.textContent =
            `${count} gece × ${formatMinorUnits(rate, symbol)} = ${formatMinorUnits(rate * count, symbol)}`;
    };

    const applyMode = () => {
        const daily = modeSelect?.value === 'daily';
        totalGroups.forEach((group) => { group.hidden = daily; });
        dailyGroups.forEach((group) => { group.hidden = !daily; });
        // Gizli alan zorunlu kalırsa tarayıcı form gönderimini engeller.
        amountInput?.toggleAttribute('required', !daily);
        rateInput?.toggleAttribute('required', daily);
        renderTotal();
    };

    // Kur alanı yalnızca TRY DIŞI para biriminde görünür/zorunludur
    // (v2.1.1-C §2). TRY'ye dönülürse alan hem gizlenir hem TEMİZLENİR —
    // sunucu zaten TRY için gönderilse bile bu alanı reddeder, ama
    // formda görünmemesi kullanıcı için daha dürüsttür.
    const renderExchangeRatePreview = () => {
        if (!exchangeRatePreview) return;
        const amountMinor = toMinorUnits(amountInput?.value);
        const rateMinor = toMinorUnits(exchangeRateInput?.value);
        if (amountMinor === null || rateMinor === null) {
            exchangeRatePreview.textContent = '';
            return;
        }
        // rateMinor kuruş cinsinden 'kur × 100'dür (ör. 51,20 → 5120).
        // TL karşılığı = tutar(kuruş) × kur(yüzde) / 100 / 100 — tamsayı bölme.
        const equivalentMinor = Math.round((amountMinor * rateMinor) / 100 / 100);
        exchangeRatePreview.textContent = `≈ ${formatMinorUnits(equivalentMinor, '₺')} TL karşılığı (bilgi amaçlıdır; kesin tutar kayıtta hesaplanır)`;
    };

    const applyCurrency = () => {
        if (!exchangeRateGroup || !exchangeRateInput) return;
        const isTry = currencySelect?.value === 'TRY';
        exchangeRateGroup.hidden = isTry;
        exchangeRateInput.toggleAttribute('required', !isTry);
        if (isTry) {
            exchangeRateInput.value = '';
        }
        renderExchangeRatePreview();
    };

    modeSelect?.addEventListener('change', applyMode);
    currencySelect?.addEventListener('change', applyCurrency);
    [rateInput, currencySelect, checkIn, checkOut].forEach((el) =>
        el?.addEventListener('input', renderTotal)
    );
    [amountInput, exchangeRateInput].forEach((el) =>
        el?.addEventListener('input', renderExchangeRatePreview)
    );

    applyMode();
    applyCurrency();
}

document.addEventListener('DOMContentLoaded', initStayPricing);

/**
 * Tahsilat formu — kur alanının TL dışı para biriminde gösterilmesi
 * (v2.1.1-C §2). Yalnızca UX: sunucu tarafı `StorePaymentRequest`/
 * `PaymentService` doğrulamayı ve hesaplamayı BAĞIMSIZ olarak tekrar yapar.
 */
function initPaymentExchangeRate() {
    const root = document.querySelector('[data-payment-exchange-rate]');
    if (!root) return;

    const currencySelect = root.querySelector('[data-currency]');
    const amountInput = root.querySelector('[data-amount]');
    const group = root.querySelector('[data-exchange-rate-group]');
    const rateInput = root.querySelector('[data-exchange-rate]');
    const preview = root.querySelector('[data-exchange-rate-preview]');

    const toMinorUnits = (raw) => {
        const value = String(raw ?? '').trim().replace(/\s/g, '').replace(',', '.');
        const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(value);
        if (!match) return null;
        return parseInt(match[1], 10) * 100 + parseInt((match[2] ?? '').padEnd(2, '0'), 10);
    };

    const formatMinorUnits = (minor) => {
        const whole = String(Math.trunc(minor / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const fraction = String(minor % 100).padStart(2, '0');
        return `${whole},${fraction}`;
    };

    const renderPreview = () => {
        if (!preview) return;
        const amountMinor = toMinorUnits(amountInput?.value);
        const rateMinor = toMinorUnits(rateInput?.value);
        if (amountMinor === null || rateMinor === null) {
            preview.textContent = '';
            return;
        }
        const equivalentMinor = Math.round((amountMinor * rateMinor) / 100 / 100);
        preview.textContent = `≈ ${formatMinorUnits(equivalentMinor)} TL karşılığı (bilgi amaçlıdır; kesin tutar kayıtta hesaplanır)`;
    };

    const applyCurrency = () => {
        if (!group || !rateInput) return;
        const isTry = currencySelect?.value === 'TRY';
        group.hidden = isTry;
        rateInput.toggleAttribute('required', !isTry);
        if (isTry) {
            rateInput.value = '';
        }
        renderPreview();
    };

    currencySelect?.addEventListener('change', applyCurrency);
    [amountInput, rateInput].forEach((el) => el?.addEventListener('input', renderPreview));

    applyCurrency();
}

document.addEventListener('DOMContentLoaded', initPaymentExchangeRate);

/**
 * Tahsilat Makbuzu Defteri formu — kur alanı (v2.1.1-C §5). Payments'takiyle
 * AYNI mantık, ayrı bir kök seçici (`[data-receipt-book-form]`) üzerinden —
 * iki form birbirinden bağımsız DOM'da yaşayabilir (dialog + standalone sayfa
 * aynı anda mevcut olabilir).
 */
function initReceiptBookExchangeRate() {
    document.querySelectorAll('[data-receipt-book-form]').forEach((root) => {
        const currencySelect = root.querySelector('[data-currency]');
        const amountInput = root.querySelector('[data-amount]');
        const group = root.querySelector('[data-exchange-rate-group]');
        const rateInput = root.querySelector('[data-exchange-rate]');
        const preview = root.querySelector('[data-exchange-rate-preview]');
        if (!currencySelect || !group || !rateInput) return;

        const toMinorUnits = (raw) => {
            const value = String(raw ?? '').trim().replace(/\s/g, '').replace(',', '.');
            const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(value);
            if (!match) return null;
            return parseInt(match[1], 10) * 100 + parseInt((match[2] ?? '').padEnd(2, '0'), 10);
        };

        const formatMinorUnits = (minor) => {
            const whole = String(Math.trunc(minor / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            const fraction = String(minor % 100).padStart(2, '0');
            return `${whole},${fraction}`;
        };

        const renderPreview = () => {
            if (!preview) return;
            const amountMinor = toMinorUnits(amountInput?.value);
            const rateMinor = toMinorUnits(rateInput?.value);
            if (amountMinor === null || rateMinor === null) {
                preview.textContent = '';
                return;
            }
            const equivalentMinor = Math.round((amountMinor * rateMinor) / 100 / 100);
            preview.textContent = `≈ ${formatMinorUnits(equivalentMinor)} TL karşılığı`;
        };

        const applyCurrency = () => {
            const isTry = currencySelect.value === 'TRY';
            group.hidden = isTry;
            rateInput.toggleAttribute('required', !isTry);
            if (isTry) rateInput.value = '';
            renderPreview();
        };

        currencySelect.addEventListener('change', applyCurrency);
        [amountInput, rateInput].forEach((el) => el?.addEventListener('input', renderPreview));

        applyCurrency();
    });
}

document.addEventListener('DOMContentLoaded', initReceiptBookExchangeRate);

function initReceiptBookCustomerSearch() {
    document.querySelectorAll('[data-receipt-customer-search]').forEach((root) => {
        if (root.dataset.initialized) return;
        root.dataset.initialized = '1';

        const input = root.querySelector('[data-receipt-customer-input]');
        const selectedId = root.querySelector('[data-receipt-customer-id]');
        const list = root.querySelector('[data-receipt-customer-results]');
        const panel = root.querySelector('[data-receipt-customer-create-panel]');
        const createButton = root.querySelector('[data-receipt-customer-create]');
        const status = root.querySelector('[data-receipt-customer-status]');
        let timer;
        let controller;
        let active = -1;
        let options = [];

        const close = () => {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        };
        const select = (account) => {
            clearTimeout(timer);
            controller?.abort();
            input.value = account.name;
            selectedId.value = account.id;
            status.textContent = account.type === 'individual' ? 'Bireysel hesap seçildi.' : 'Firma cari hesabı seçildi.';
            panel && (panel.hidden = true);
            close();
        };
        const move = (direction) => {
            if (list.hidden || options.length === 0) return;
            active = (active + direction + options.length) % options.length;
            options.forEach((option, index) => option.setAttribute('aria-selected', index === active ? 'true' : 'false'));
            input.setAttribute('aria-activedescendant', options[active].id);
            options[active].scrollIntoView({ block: 'nearest' });
        };
        const search = async () => {
            const term = input.value.trim();
            if (term.length < 2) { close(); if (panel) panel.hidden = true; return; }
            controller?.abort();
            controller = new AbortController();
            try {
                const url = new URL(root.dataset.searchUrl, window.location.href);
                url.searchParams.set('q', term);
                const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('search failed');
                const { results } = await response.json();
                list.replaceChildren();
                options = results.map((account, index) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.id = `receipt-customer-option-${index}`;
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');
                    option.className = 'block w-full px-3 py-2 text-left text-sm text-tx hover:bg-well';
                    const name = document.createElement('span');
                    name.className = 'block';
                    name.textContent = account.name;
                    const type = document.createElement('span');
                    type.className = 'block text-xs text-mut';
                    type.textContent = account.type === 'individual' ? 'Bireysel hesap' : 'Firma cari hesabı';
                    option.append(name, type);
                    option.addEventListener('click', () => select(account));
                    list.append(option);
                    return option;
                });
                list.hidden = options.length === 0;
                input.setAttribute('aria-expanded', options.length ? 'true' : 'false');
                active = -1;
                if (panel) panel.hidden = options.length !== 0;
                if (createButton) createButton.textContent = `+ Yeni kayıt oluştur: ${term}`;
                status.textContent = options.length ? `${options.length} cari bulundu.` : 'Eşleşen cari bulunamadı.';
            } catch (error) {
                if (error.name !== 'AbortError') status.textContent = 'Cari araması yapılamadı.';
            }
        };

        input.addEventListener('input', () => {
            selectedId.value = '';
            status.textContent = '';
            clearTimeout(timer);
            controller?.abort();
            close();
            if (panel) panel.hidden = true;
            timer = setTimeout(search, 250);
        });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') { close(); if (panel) panel.hidden = true; }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (options.length) { event.preventDefault(); move(event.key === 'ArrowDown' ? 1 : -1); }
            }
            if (event.key === 'Enter' && active >= 0 && !list.hidden) {
                event.preventDefault(); options[active].click();
            }
        });
        input.addEventListener('blur', () => setTimeout(close, 150));

        createButton?.addEventListener('click', async () => {
            const name = input.value.trim();
            if (!name) return;
            createButton.disabled = true;
            status.textContent = 'Cari oluşturuluyor…';
            try {
                const response = await fetch(root.dataset.createUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.closest('form').querySelector('input[name="_token"]').value },
                    body: JSON.stringify({ name, account_type: root.querySelector('[data-receipt-customer-type]').value, is_active: true }),
                });
                if (!response.ok) throw new Error('create failed');
                select(await response.json());
                status.textContent = 'Yeni cari oluşturuldu ve seçildi.';
            } catch {
                status.textContent = 'Cari oluşturulamadı. Bilgileri kontrol edin.';
            } finally {
                createButton.disabled = false;
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', initReceiptBookCustomerSearch);

/**
 * "Yeni Makbuz" dialog/sheet'i (v2.1.1-C §5) — ortak pencere
 * (v2.1.1-B.1) SADELEŞTİRİLMİŞ AYNI deseni: bu modülde Hızlı İşlem paneli
 * YOKTUR, tetikleyici doğrudan "Tahsilat Makbuzu Defteri" sayfasındadır.
 *
 * Form GERÇEK bir <form> POST'udur; başarılı gönderim tam sayfa
 * yönlendirmesiyle makbuz detayına döner (modal kendiliğinden ekrandan
 * gider). Doğrulama hatası HER ZAMAN standalone "Yeni Makbuz" sayfasına
 * yönlendirilir (bkz. `StoreReceiptBookEntryRequest::failedValidation()`).
 */
function initReceiptBookDialog() {
    const dialog = document.querySelector('#makbuz-dialog');
    const content = dialog?.querySelector('[data-receipt-dialog-content]');
    const triggers = Array.from(document.querySelectorAll('[data-receipt-dialog-trigger]'));
    if (!dialog || !content || triggers.length === 0) return;

    let focusOnClose = null;

    const open = async (trigger) => {
        focusOnClose = trigger;

        content.innerHTML = '<p class="p-6 text-sm text-mut">Yükleniyor…</p>';
        dialog.showModal();

        let response;
        try {
            response = await fetch(trigger.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        } catch {
            dialog.close();
            window.location.href = trigger.href;
            return;
        }

        if (response.redirected || !response.ok) {
            dialog.close();
            window.location.href = response.url || trigger.href;
            return;
        }

        content.innerHTML = await response.text();
        initReceiptBookExchangeRate();
        initReceiptBookCustomerSearch();
        content.querySelector('input, select, textarea')?.focus();
    };

    triggers.forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            open(event.currentTarget);
        });
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
        if (event.target instanceof Element && event.target.closest('[data-receipt-dialog-close]')) {
            dialog.close();
        }
    });

    dialog.addEventListener('close', () => {
        content.innerHTML = '';
        focusOnClose?.focus();
    });
}

document.addEventListener('DOMContentLoaded', initReceiptBookDialog);

/**
 * Service worker kaydı (mobil PWA turu).
 *
 * Kayıt başarısız olursa (tarayıcı desteklemiyor, HTTPS dışı bağlam vb.)
 * uygulama service worker OLMADAN normal çalışmaya devam eder — bu yüzden
 * hata sessizce yutulur, kullanıcıya hiçbir şey gösterilmez.
 */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

/**
 * PWA kurulum eylemi ("Daha Fazla" çekmecesi, kullanıcı talimatı §4).
 *
 * Kalıcı bir buton DEĞİLDİR: `beforeinstallprompt` desteklenmiyorsa veya
 * uygulama ZATEN standalone modda kuruluysa hiçbir şey gösterilmez. iOS/
 * iPadOS Safari bu olayı HİÇ ateşlemez (platform sınırlaması) — bunun
 * yerine, henüz kurulu değilse, bağlamsal bir "Paylaş → Ana Ekrana Ekle"
 * ipucu gösterilir.
 */
function initPwaInstall() {
    const installSection = document.querySelector('[data-pwa-install]');
    const installButton = document.querySelector('[data-pwa-install-button]');
    const iosHint = document.querySelector('[data-pwa-ios-hint]');

    const isStandalone = window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;

    if (isStandalone) {
        return;
    }

    let deferredPrompt = null;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        if (installSection) installSection.hidden = false;
    });

    installButton?.addEventListener('click', async () => {
        if (!deferredPrompt) return;

        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        if (installSection) installSection.hidden = true;
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        if (installSection) installSection.hidden = true;
    });

    // iOS/iPadOS Safari tespiti — `beforeinstallprompt` orada hiç ateşlenmez.
    // iPadOS masaüstü modunda Mac UA'sını taklit eder; dokunma noktası sayısı
    // gerçek Mac'ten ayırt eder (Mac'te 0, iPad'de > 1).
    const ua = window.navigator.userAgent;
    const isIos = /iphone|ipad|ipod/i.test(ua)
        || (ua.includes('Macintosh') && navigator.maxTouchPoints > 1);
    const isSafari = /safari/i.test(ua) && !/crios|fxios|edgios/i.test(ua);

    if (isIos && isSafari && iosHint) {
        iosHint.hidden = false;
    }
}

document.addEventListener('DOMContentLoaded', initPwaInstall);

document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-payment-allocation]');
    if (!form) return;
    const account = form.elements.company_id;
    const currency = form.elements.currency;
    const mode = form.elements.allocation_mode;
    const payer = form.elements.payer_type;
    const payerGroup = form.querySelector('[data-payer-name]');
    const selection = form.querySelector('[data-allocation-selection]');
    const list = form.querySelector('[data-allocation-options]');
    const message = form.querySelector('[data-allocation-message]');
    let previous = new Set(JSON.parse(form.dataset.selectedStays || '[]').map(String));
    let pending;
    const syncPayer = () => {
        payerGroup.hidden = payer.value !== 'individual';
        form.elements.payer_name.disabled = payerGroup.hidden;
        form.elements.payer_name.required = !payerGroup.hidden;
    };
    const refresh = async () => {
        pending?.abort();
        selection.hidden = mode.value !== 'selected';
        selection.disabled = selection.hidden;
        if (selection.hidden) return;
        list.replaceChildren();
        if (!account.value) {
            message.textContent = 'Önce cari hesap seçin.';
            return;
        }
        const controller = new AbortController();
        pending = controller;
        message.textContent = 'Konaklamalar yükleniyor…';
        const url = new URL(form.dataset.optionsUrl, window.location.href);
        url.searchParams.set('company_id', account.value);
        url.searchParams.set('currency', currency.value);
        try {
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: controller.signal});
            if (!response.ok) throw new Error('Liste alınamadı');
            const data = await response.json();
            if (controller.signal.aborted) return;
            message.textContent = data.stays.length ? 'Seçilen konaklamalar arasında en eskiden başlanır.' : 'Bu hesap ve para biriminde açık konaklama bulunamadı.';
            for (const stay of data.stays) {
                const label = document.createElement('label');
                label.className = 'flex min-h-11 items-center gap-3 rounded-lg border border-line p-3 text-sm';
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.name = 'stay_ids[]';
                checkbox.value = String(stay.id);
                checkbox.checked = previous.has(checkbox.value);
                checkbox.addEventListener('change', () => checkbox.checked ? previous.add(checkbox.value) : previous.delete(checkbox.value));
                const text = document.createElement('span');
                text.textContent = `#${stay.id} · ${stay.guest_name} · ${stay.check_in_date.split('-').reverse().join('.')} · Kalan ${stay.remaining_formatted} · ${stay.label}`;
                label.append(checkbox, text);
                list.append(label);
            }
        } catch (error) {
            if (error.name !== 'AbortError') message.textContent = 'Liste yüklenemedi. Bağlantınızı kontrol edip listeyi yenileyin.';
        }
    };
    account.addEventListener('change', () => { previous.clear(); refresh(); });
    currency.addEventListener('change', () => { previous.clear(); refresh(); });
    mode.addEventListener('change', refresh);
    payer.addEventListener('change', syncPayer);
    form.querySelector('[data-allocation-retry]').addEventListener('click', refresh);
    syncPayer();
    refresh();
});

document.addEventListener('DOMContentLoaded', () => {
    const company = document.querySelector('[data-stay-company]');
    const individual = document.querySelector('[data-stay-individual]');
    if (!company || !individual) return;
    const sync = () => {
        individual.hidden = company.value !== '';
        individual.querySelector('select').disabled = individual.hidden;
    };
    company.addEventListener('change', sync);
    window.addEventListener('pageshow', sync);
    sync();
});

/**
 * Aranabilir seçim kutusu — "lem" yazınca "Lemon" gibi eşleşenleri listeler.
 *
 * Alpine.js kurulu DEĞİLDİR (§11.7); bu davranış için ayrı bir paket
 * eklenmedi, mevcut deseni izleyen bağımsız bir fonksiyon yeterli.
 *
 * Native <select> asla DOM'dan kaldırılmaz — yalnızca `hidden` yapılır ve
 * form değeri HER ZAMAN ondan okunur/yazılır: kullanıcı yazdığı serbest
 * metinle GERÇEKTE var olmayan bir kayda "bağlanamaz", çünkü seçim yalnızca
 * listeden bir <option>'a tıklanarak/Enter ile onaylanabilir. JS çalışmazsa
 * select normal açılır liste olarak görünmeye devam eder (progresif geliştirme).
 */
function initSearchableSelects() {
    document.querySelectorAll('select[data-searchable-select]').forEach((select) => {
        if (select.dataset.enhanced === '1') return;
        select.dataset.enhanced = '1';

        const label = select.parentElement?.querySelector('label');
        const options = () => Array.from(select.options);
        const fold = (value) => value.toLocaleLowerCase('tr-TR');

        const input = document.createElement('input');
        input.type = 'text';
        input.autocomplete = 'off';
        input.id = `${select.id}_search`;
        input.className = select.className;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', `${select.id}_listbox`);
        input.placeholder = 'Yazarak arayın…';

        const listbox = document.createElement('ul');
        listbox.id = `${select.id}_listbox`;
        listbox.setAttribute('role', 'listbox');
        listbox.hidden = true;
        listbox.className = 'absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-lg border border-line bg-card py-1 text-sm';

        const wrap = document.createElement('div');
        wrap.className = 'relative';
        wrap.append(input, listbox);

        select.hidden = true;
        select.insertAdjacentElement('afterend', wrap);
        if (label) label.htmlFor = input.id;

        let activeIndex = -1;
        let matches = [];

        // Boş değerli seçenek ("firma yok") kutuda METİN olarak gösterilmez:
        // kutu boş başlar, yer tutucu görünür. Aksi hâlde odaklanınca bu metin
        // arama terimi sayılır ve firma listesi süzülüp kaybolurdu.
        const currentLabel = () => (select.value === ''
            ? ''
            : select.options[select.selectedIndex]?.text.trim() ?? '');

        const close = () => {
            listbox.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        };

        const commit = (option) => {
            select.value = option.value;
            input.value = option.text.trim();
            // 'change' olayı GERÇEK bir kullanıcı seçimini taklit eder — formdaki
            // diğer dinleyiciler (ör. bireysel hesap alanının gizlenmesi) tetiklenir.
            select.dispatchEvent(new Event('change', { bubbles: true }));
            close();
        };

        const highlight = (index) => {
            activeIndex = index;
            const items = Array.from(listbox.querySelectorAll('[role="option"]'));
            items.forEach((item, i) => {
                item.classList.toggle('bg-well', i === index);
                item.setAttribute('aria-selected', i === index ? 'true' : 'false');
            });
            if (index >= 0 && items[index]) {
                input.setAttribute('aria-activedescendant', items[index].id);
                items[index].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };

        const render = (showAll = false) => {
            const term = showAll ? '' : fold(input.value.trim());
            matches = options().filter((option) => fold(option.text).includes(term));
            listbox.replaceChildren();

            if (matches.length === 0) {
                const empty = document.createElement('li');
                empty.className = 'px-3 py-2 text-mut';
                empty.textContent = 'Eşleşme yok';
                listbox.append(empty);
            } else {
                matches.forEach((option, index) => {
                    const item = document.createElement('li');
                    item.id = `${select.id}_opt_${index}`;
                    item.setAttribute('role', 'option');
                    item.setAttribute('aria-selected', 'false');
                    item.textContent = option.text.trim();
                    item.className = 'flex min-h-11 cursor-pointer items-center px-3 py-2 hover:bg-well';
                    // 'mousedown' (click DEĞİL) kullanılır: click, input'un blur
                    // olayından SONRA ateşlenir ve o an liste zaten kapanmış olur.
                    item.addEventListener('mousedown', (event) => {
                        event.preventDefault();
                        commit(option);
                    });
                    listbox.append(item);
                });
            }

            listbox.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            highlight(-1);
        };

        input.addEventListener('input', () => render());
        // Odaklanınca TÜM seçenekler listelenir (seçili firmanın adı süzgeç
        // sayılmaz); metin seçili gelir, yazmaya başlamak onu değiştirir.
        input.addEventListener('focus', () => {
            render(true);
            input.select();
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (listbox.hidden) { render(true); return; }
                highlight(Math.min(activeIndex + 1, matches.length - 1));
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                highlight(Math.max(activeIndex - 1, 0));
            } else if (event.key === 'Enter') {
                if (!listbox.hidden && activeIndex >= 0 && matches[activeIndex]) {
                    event.preventDefault();
                    commit(matches[activeIndex]);
                }
            } else if (event.key === 'Escape') {
                close();
            }
        });

        input.addEventListener('blur', () => {
            // Yazılan metin bir seçime dönüşmediyse görünen metin GERÇEK
            // seçili değere (select.value) geri döner — kullanıcı yanlışlıkla
            // yazdığı bir metinle var olmayan bir kayda "bağlanmış" GÖRÜNEMEZ.
            // Kutu tamamen silindiyse seçim de kaldırılır (boş değerli seçenek).
            window.setTimeout(() => {
                if (input.value.trim() === '' && select.value !== '') {
                    const empty = options().find((option) => option.value === '');
                    if (empty) {
                        select.value = '';
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }
                input.value = currentLabel();
                close();
            }, 0);
        });

        input.value = currentLabel();
    });
}

document.addEventListener('DOMContentLoaded', initSearchableSelects);
import './exchange-rates.js';
