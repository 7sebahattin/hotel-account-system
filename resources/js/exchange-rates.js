/*
 * Döviz çevirici (Günlük Kurlar sayfası hızlı çeviri + Döviz Çevirici sayfası).
 * Yalnızca bilgi amaçlıdır; cari hesaba yazmaz. TRY ana para birimidir.
 * Etkin kur = seçilen kur tipi / birim; seçilen tip boşsa diğer tiplere düşer.
 */
const fmt = (n, d = 2) =>
    new Intl.NumberFormat('tr-TR', { minimumFractionDigits: d, maximumFractionDigits: d }).format(n);

const FALLBACK = {
    forex_selling: ['forex_selling', 'forex_buying', 'banknote_selling', 'banknote_buying'],
    forex_buying: ['forex_buying', 'forex_selling', 'banknote_buying', 'banknote_selling'],
    banknote_selling: ['banknote_selling', 'banknote_buying', 'forex_selling', 'forex_buying'],
    banknote_buying: ['banknote_buying', 'banknote_selling', 'forex_buying', 'forex_selling'],
};

export function effectiveRate(item, type) {
    if (!item) return null;
    if (item.code === 'TRY') return 1;
    for (const key of FALLBACK[type] || FALLBACK.forex_selling) {
        const v = item[key];
        if (typeof v === 'number' && v > 0) return v / (item.unit || 1);
    }
    return null;
}

// Türkçe biçimdeki ("3.500", "1.234,56", "0,5") tutarı sayıya çevirir; geçersizse null.
// liveFormat binlik ayracı olarak nokta, ondalık olarak virgül kullandığından noktalar her zaman silinir.
export function parseInput(raw) {
    const t = String(raw ?? '')
        .trim()
        .replace(/\s/g, '')
        .replace(/\./g, '')
        .replace(',', '.');
    if (t === '' || t === '.') return null;
    const n = Number(t);
    return Number.isFinite(n) && n >= 0 ? n : null;
}

// Yazarken binlik ayracı ekler (virgül ondalıktır).
export function formatLiveValue(rawValue) {
    const raw = String(rawValue ?? '').replace(/[^\d,]/g, '');
    const [int, ...rest] = raw.split(',');
    const grouped = int.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return rest.length ? `${grouped},${rest.join('').slice(0, 6)}` : grouped;
}

function liveFormat(input) {
    input.value = formatLiveValue(input.value);
}

function readItems(root) {
    const el = root.querySelector('script[data-fx-data]');
    try {
        return JSON.parse(el ? el.textContent : '[]');
    } catch {
        return [];
    }
}

function initQuick(root) {
    const items = readItems(root);
    const byCode = Object.fromEntries(items.map((i) => [i.code, i]));
    const amount = root.querySelector('[data-fx-amount]');
    const from = root.querySelector('[data-fx-from]');
    const to = root.querySelector('[data-fx-to]');
    const type = root.querySelector('[data-fx-type]');
    const out = root.querySelector('[data-fx-result]');
    const swap = root.querySelector('[data-fx-swap]');

    const calc = () => {
        const amt = parseInput(amount.value);
        const a = effectiveRate(byCode[from.value], type.value);
        const b = effectiveRate(byCode[to.value], type.value);
        if (amt === null || a === null || b === null) {
            out.textContent = '—';
            return;
        }
        out.textContent = `${fmt((amt * a) / b)} ${to.value}`;
    };

    amount.addEventListener('input', () => {
        liveFormat(amount);
        calc();
    });
    [from, to, type].forEach((el) => el.addEventListener('change', calc));
    swap?.addEventListener('click', () => {
        [from.value, to.value] = [to.value, from.value];
        calc();
    });
    calc();
}

function initMulti(root) {
    const items = readItems(root);
    const byCode = Object.fromEntries(items.map((i) => [i.code, i]));
    const type = root.querySelector('[data-fx-type]');
    const search = root.querySelector('[data-fx-search]');
    const rows = [...root.querySelectorAll('[data-fx-row]')];
    let baseCode = 'TRY';
    let baseAmount = 1;

    const render = (skip) => {
        const baseRate = effectiveRate(byCode[baseCode], type.value);
        rows.forEach((row) => {
            const code = row.dataset.fxRow;
            const input = row.querySelector('[data-fx-input]');
            if (code === skip) return;
            const r = effectiveRate(byCode[code], type.value);
            input.value = baseRate && r ? fmt((baseAmount * baseRate) / r) : '';
        });
    };

    rows.forEach((row) => {
        const input = row.querySelector('[data-fx-input]');
        input.addEventListener('input', () => {
            liveFormat(input);
            baseCode = row.dataset.fxRow;
            baseAmount = parseInput(input.value) ?? 0;
            render(baseCode);
        });
        input.addEventListener('focus', () => input.select());
    });
    type.addEventListener('change', () => render(null));

    search?.addEventListener('input', () => {
        const q = search.value.trim().toLocaleLowerCase('tr-TR');
        rows.forEach((row) => {
            row.hidden = q !== '' && !row.dataset.fxSearch.includes(q);
        });
    });
    render(null);
}

function initTableFilter(root) {
    const search = root.querySelector('[data-fx-filter]');
    if (!search) return;
    const targets = [...root.querySelectorAll('[data-fx-filter-row]')];
    search.addEventListener('input', () => {
        const q = search.value.trim().toLocaleLowerCase('tr-TR');
        targets.forEach((row) => {
            row.hidden = q !== '' && !row.dataset.fxFilterRow.includes(q);
        });
    });
}

if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-fx-quick]').forEach(initQuick);
    document.querySelectorAll('[data-fx-multi]').forEach(initMulti);
    document.querySelectorAll('[data-fx-page]').forEach(initTableFilter);
}
