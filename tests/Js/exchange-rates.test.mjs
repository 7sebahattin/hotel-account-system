import test from 'node:test';
import assert from 'node:assert/strict';
import { effectiveRate, formatLiveValue, parseInput } from '../../resources/js/exchange-rates.js';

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
