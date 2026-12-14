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

/**
 * Hızlı Çeviri hesaplaması (komisyon dahil).
 * Komisyon türü: 'none' | 'percent' | 'fixed' (hedef para biriminde sabit tutar).
 * Komisyon yönü: 'add' (+ ekle) | 'subtract' (- düş).
 */
export function computeQuickConversion({
    amount,
    fromItem,
    toItem,
    rateType = 'forex_selling',
    commissionType = 'none',
    commissionDirection = 'add',
    commissionValue = 0,
}) {
    if (typeof amount !== 'number' || !Number.isFinite(amount) || amount < 0) return null;
    const fromRate = effectiveRate(fromItem, rateType);
    const toRate = effectiveRate(toItem, rateType);
    if (fromRate === null || toRate === null) return null;

    const unitRate = fromRate / toRate;
    const baseAmount = amount * unitRate;
    const rawComm = typeof commissionValue === 'number' && Number.isFinite(commissionValue) && commissionValue > 0
        ? commissionValue
        : 0;

    let commissionAmount = 0;
    if (commissionType === 'percent' && rawComm > 0) {
        commissionAmount = baseAmount * (rawComm / 100);
    } else if (commissionType === 'fixed' && rawComm > 0) {
        commissionAmount = rawComm;
    }

    const signedCommission = commissionDirection === 'subtract' ? -commissionAmount : commissionAmount;
    const finalAmount = Math.max(0, baseAmount + signedCommission);

    return {
        unitRate,
        baseAmount,
        commissionAmount,
        signedCommission,
        finalAmount,
    };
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

function applyToggleStyle(button, active, activeClasses, inactiveClasses) {
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
    activeClasses.forEach((cls) => button.classList.toggle(cls, active));
    inactiveClasses.forEach((cls) => button.classList.toggle(cls, !active));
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
    const unitRateEl = root.querySelector('[data-fx-unit-rate]');
    const formulaEl = root.querySelector('[data-fx-formula]');
    const breakdownEl = root.querySelector('[data-fx-breakdown]');
    const baseResultEl = root.querySelector('[data-fx-base-result]');
    const commResultEl = root.querySelector('[data-fx-comm-result]');
    const fromBadge = root.querySelector('[data-fx-from-badge]');
    const toBadge = root.querySelector('[data-fx-to-badge]');
    const copyBtn = root.querySelector('[data-fx-copy]');

    const fromChips = [...root.querySelectorAll('[data-fx-quick-from]')];
    const toChips = [...root.querySelectorAll('[data-fx-quick-to]')];
    const commTypeBtns = [...root.querySelectorAll('[data-fx-comm-type]')];
    const commDirBtns = [...root.querySelectorAll('[data-fx-comm-dir]')];
    const commControls = root.querySelector('[data-fx-comm-controls]');
    const commValInput = root.querySelector('[data-fx-comm-val]');
    const commUnitEl = root.querySelector('[data-fx-comm-unit]');
    const commStatusEl = root.querySelector('[data-fx-comm-status]');
    const commMsgEl = root.querySelector('[data-fx-comm-msg]');
    const commSaveBtn = root.querySelector('[data-fx-comm-save]');
    const commResetBtn = root.querySelector('[data-fx-comm-reset]');

    let commType = root.dataset.fxCommInitType || 'none';
    let commDir = root.dataset.fxCommInitDir || 'add';
    let lastFinalFormatted = '';

    const syncChips = () => {
        fromChips.forEach((btn) => {
            applyToggleStyle(
                btn,
                btn.dataset.fxQuickFrom === from.value,
                ['bg-tint-blue-icon', 'border-tint-blue-tx'],
                ['bg-card', 'border-tint-blue-line'],
            );
        });
        toChips.forEach((btn) => {
            applyToggleStyle(
                btn,
                btn.dataset.fxQuickTo === to.value,
                ['bg-tint-purple-icon', 'border-tint-purple-tx'],
                ['bg-card', 'border-tint-purple-line'],
            );
        });
        if (fromBadge) fromBadge.textContent = from.value;
        if (toBadge) toBadge.textContent = to.value;
    };

    const syncCommissionUi = () => {
        commTypeBtns.forEach((btn) => {
            applyToggleStyle(
                btn,
                btn.dataset.fxCommType === commType,
                ['border-acc-strong', 'bg-acc', 'text-on-acc'],
                ['border-tint-amber-line', 'bg-card', 'text-tint-amber-tx'],
            );
        });
        commDirBtns.forEach((btn) => {
            applyToggleStyle(
                btn,
                btn.dataset.fxCommDir === commDir,
                ['border-tint-amber-tx', 'bg-tint-amber-icon', 'text-tint-amber-tx'],
                ['border-tint-amber-line', 'bg-card', 'text-tx'],
            );
        });
        if (commControls) {
            const hide = commType === 'none';
            commControls.hidden = hide;
            commControls.classList.toggle('hidden', hide);
        }
        if (commUnitEl) {
            commUnitEl.textContent = commType === 'percent' ? '%' : to.value;
        }
    };

    const calc = () => {
        syncChips();
        syncCommissionUi();

        const amt = parseInput(amount.value);
        const commVal = commValInput ? (parseInput(commValInput.value) ?? 0) : 0;
        const res = amt === null
            ? null
            : computeQuickConversion({
                amount: amt,
                fromItem: byCode[from.value],
                toItem: byCode[to.value],
                rateType: type.value,
                commissionType: commType,
                commissionDirection: commDir,
                commissionValue: commVal,
            });

        if (res === null) {
            out.textContent = '—';
            lastFinalFormatted = '';
            if (formulaEl) formulaEl.textContent = '';
            if (unitRateEl) unitRateEl.textContent = 'Kur verisi bulunamadı';
            if (breakdownEl) {
                breakdownEl.hidden = true;
                breakdownEl.classList.add('hidden');
                breakdownEl.classList.remove('flex');
            }
            return;
        }

        const typeLabel = type.options[type.selectedIndex]?.text ?? '';
        lastFinalFormatted = fmt(res.finalAmount);
        out.textContent = `${lastFinalFormatted} ${to.value}`;

        if (unitRateEl) {
            unitRateEl.textContent = `1 ${from.value} = ${fmt(res.unitRate, 4)} ${to.value}${typeLabel ? ` · ${typeLabel}` : ''}`;
        }

        if (formulaEl) {
            formulaEl.textContent = `${fmt(amt)} ${from.value} → ${lastFinalFormatted} ${to.value}`;
        }

        const hasComm = commType !== 'none' && res.commissionAmount > 0;
        if (breakdownEl && baseResultEl && commResultEl) {
            breakdownEl.hidden = !hasComm;
            breakdownEl.classList.toggle('hidden', !hasComm);
            breakdownEl.classList.toggle('flex', hasComm);
            if (hasComm) {
                const sign = commDir === 'subtract' ? '-' : '+';
                const commLabel = commType === 'percent'
                    ? `${sign}%${fmt(commVal, commVal % 1 === 0 ? 0 : 2)}`
                    : `${sign}${fmt(commVal)} ${to.value}`;
                baseResultEl.textContent = `Ham tutar: ${fmt(res.baseAmount)} ${to.value}`;
                commResultEl.textContent = `Komisyon (${commLabel}): ${sign}${fmt(res.commissionAmount)} ${to.value}`;
            }
        }
    };

    const markUnsaved = () => {
        if (commStatusEl) {
            commStatusEl.textContent = commType === 'none' ? 'Komisyonsuz (kaydedilmedi)' : 'Değiştirildi';
        }
        if (commMsgEl) commMsgEl.textContent = '';
    };

    const saveCommission = async () => {
        const saveUrl = root.dataset.fxSaveUrl;
        const csrf = root.dataset.fxCsrf;
        if (!saveUrl || !commSaveBtn) return;

        commSaveBtn.disabled = true;
        if (commMsgEl) commMsgEl.textContent = 'Kaydediliyor…';

        try {
            const response = await fetch(saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf || '',
                },
                body: JSON.stringify({
                    commission_type: commType,
                    commission_direction: commDir,
                    commission_value: commType === 'none' ? '0' : (commValInput?.value || '0'),
                }),
            });

            const payload = await response.json().catch(() => ({}));
            if (!response.ok || !payload.ok) {
                if (commMsgEl) commMsgEl.textContent = payload.error || 'Kaydedilemedi.';
                return;
            }

            if (commStatusEl) {
                commStatusEl.textContent = commType === 'none' ? 'Komisyonsuz (kayıtlı)' : 'Kayıtlı ✓';
            }
            if (commMsgEl) commMsgEl.textContent = 'Komisyon tercihi kaydedildi.';
        } catch {
            if (commMsgEl) commMsgEl.textContent = 'Bağlantı hatası; tekrar deneyin.';
        } finally {
            commSaveBtn.disabled = false;
        }
    };

    amount.addEventListener('input', () => {
        liveFormat(amount);
        calc();
    });
    amount.addEventListener('focus', () => amount.select());
    [from, to, type].forEach((el) => el.addEventListener('change', calc));

    swap?.addEventListener('click', () => {
        [from.value, to.value] = [to.value, from.value];
        calc();
    });

    fromChips.forEach((btn) => {
        btn.addEventListener('click', () => {
            from.value = btn.dataset.fxQuickFrom;
            calc();
        });
    });

    toChips.forEach((btn) => {
        btn.addEventListener('click', () => {
            to.value = btn.dataset.fxQuickTo;
            calc();
        });
    });

    commTypeBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            commType = btn.dataset.fxCommType || 'none';
            markUnsaved();
            calc();
            if (commType !== 'none') commValInput?.focus();
        });
    });

    commDirBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            commDir = btn.dataset.fxCommDir || 'add';
            markUnsaved();
            calc();
        });
    });

    commValInput?.addEventListener('input', () => {
        liveFormat(commValInput);
        markUnsaved();
        calc();
    });

    commSaveBtn?.addEventListener('click', saveCommission);

    commResetBtn?.addEventListener('click', () => {
        commType = 'none';
        commDir = 'add';
        if (commValInput) commValInput.value = '';
        markUnsaved();
        calc();
        saveCommission();
    });

    copyBtn?.addEventListener('click', async () => {
        if (!lastFinalFormatted || !navigator.clipboard) return;
        try {
            await navigator.clipboard.writeText(`${lastFinalFormatted} ${to.value}`);
            const original = copyBtn.textContent;
            copyBtn.textContent = 'Kopyalandı ✓';
            setTimeout(() => {
                copyBtn.textContent = original;
            }, 1500);
        } catch {
            // Tarayıcı pano izni yoksa sessizce geç.
        }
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
