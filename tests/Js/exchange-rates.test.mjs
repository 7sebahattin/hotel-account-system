import test from 'node:test';
import assert from 'node:assert/strict';
import { computeQuickConversion, effectiveRate, formatLiveValue, parseInput } from '../../resources/js/exchange-rates.js';

test('parseInput Türkçe binlik ayraçlı tam sayıları doğru okur', () => {
    assert.equal(parseInput('3.500'), 3500);
    assert.equal(parseInput('1.000.000'), 1000000);
    assert.equal(parseInput('12.345,67'), 12345.67);
    assert.equal(parseInput('0,07'), 0.07);
    assert.equal(parseInput(',5'), 0.5);
    assert.equal(parseInput('3.500,'), 3500);
    assert.equal(parseInput('0'), 0);
    assert.equal(parseInput(''), null);
    assert.equal(parseInput(','), null);
    assert.equal(parseInput('abc'), null);
});

test('formatLiveValue + parseInput döngüsü 3500 TL için tutarlı çalışır', () => {
    const formatted = formatLiveValue('3500');
    assert.equal(formatted, '3.500');
    assert.equal(parseInput(formatted), 3500);

    const tryItem = { code: 'TRY', unit: 1, forex_selling: 1 };
    const usdItem = { code: 'USD', unit: 1, forex_selling: 50 };
    const jpyItem = { code: 'JPY', unit: 100, forex_selling: 25 };

    const amount = parseInput(formatted);
    const usd = (amount * effectiveRate(tryItem, 'forex_selling')) / effectiveRate(usdItem, 'forex_selling');
    const jpy = (amount * effectiveRate(tryItem, 'forex_selling')) / effectiveRate(jpyItem, 'forex_selling');

    assert.equal(usd, 70);
    assert.equal(jpy, 14000);
});

test('computeQuickConversion komisyonsuz, yüzde ve sabit tutar ekleme/düşme işlemlerini doğru hesaplar', () => {
    const usd = { code: 'USD', unit: 1, forex_selling: 50 };
    const trl = { code: 'TRY', unit: 1, forex_selling: 1 };

    const plain = computeQuickConversion({
        amount: 100,
        fromItem: usd,
        toItem: trl,
        commissionType: 'none',
    });
    assert.equal(plain.baseAmount, 5000);
    assert.equal(plain.commissionAmount, 0);
    assert.equal(plain.finalAmount, 5000);

    const pctAdd = computeQuickConversion({
        amount: 100,
        fromItem: usd,
        toItem: trl,
        commissionType: 'percent',
        commissionDirection: 'add',
        commissionValue: 2,
    });
    assert.equal(pctAdd.commissionAmount, 100);
    assert.equal(pctAdd.finalAmount, 5100);

    const pctSub = computeQuickConversion({
        amount: 100,
        fromItem: usd,
        toItem: trl,
        commissionType: 'percent',
        commissionDirection: 'subtract',
        commissionValue: 2.5,
    });
    assert.equal(pctSub.commissionAmount, 125);
    assert.equal(pctSub.finalAmount, 4875);

    const fixedAdd = computeQuickConversion({
        amount: 100,
        fromItem: usd,
        toItem: trl,
        commissionType: 'fixed',
        commissionDirection: 'add',
        commissionValue: 75,
    });
    assert.equal(fixedAdd.commissionAmount, 75);
    assert.equal(fixedAdd.finalAmount, 5075);

    const fixedSubClamp = computeQuickConversion({
        amount: 1,
        fromItem: usd,
        toItem: trl,
        commissionType: 'fixed',
        commissionDirection: 'subtract',
        commissionValue: 200,
    });
    assert.equal(fixedSubClamp.finalAmount, 0);
});
