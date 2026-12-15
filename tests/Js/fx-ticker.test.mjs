import test from 'node:test';
import assert from 'node:assert/strict';
import { nextTickerIndex } from '../../resources/js/fx-ticker.js';

test('nextTickerIndex 0 -> 1 -> 2 -> 3 -> 0 döngüsünü tam sırada ilerletir', () => {
    assert.equal(nextTickerIndex(0, 4), 1);
    assert.equal(nextTickerIndex(1, 4), 2);
    assert.equal(nextTickerIndex(2, 4), 3);
    assert.equal(nextTickerIndex(3, 4), 0);
});

test('nextTickerIndex sınır ve geçersiz durumları güvenle işler', () => {
    assert.equal(nextTickerIndex(0, 0), 0);
    assert.equal(nextTickerIndex(2, -3), 0);
    assert.equal(nextTickerIndex(0, 1), 0);
    assert.equal(nextTickerIndex(-1, 4), 0);
    assert.equal(nextTickerIndex(Number.NaN, 4), 0);
    assert.equal(nextTickerIndex(4, 4), 1);
});
