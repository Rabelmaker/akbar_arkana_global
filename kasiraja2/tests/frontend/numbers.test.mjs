import { test } from 'node:test';
import assert from 'node:assert/strict';
import { localNumber, canonicalNumber } from '../../resources/js/kasiraja/numberFormat.ts';
for (const [locale, localized] of [['id', '1.234.567,89'], ['en', '1,234,567.89']]) test('locale preserves exact monetary values: ' + locale, () => {
    assert.equal(localNumber('1234567.89', 2, locale), localized);
    assert.equal(canonicalNumber(localized, locale), '1234567.89');
    assert.equal(localNumber('9999999999.99', 2, locale).replaceAll(locale === 'id' ? '.' : ',', ''), locale === 'id' ? '9999999999,99' : '9999999999.99');
    assert.equal(canonicalNumber('', locale), '');
    assert.equal(localNumber('0', 2, locale), '0');
    assert.equal(localNumber(null, 2, locale), '');
    assert.equal(localNumber('1200.1234', 4, locale), locale === 'id' ? '1.200,1234' : '1,200.1234');
});
test('editing retains decimal separator and rejects invalid pasted strings', () => {
    assert.equal(localNumber('1200.', 2, 'id', true), '1.200,');
    assert.equal(localNumber('1200.00', 2, 'id', true), '1.200,00');
    assert.equal(localNumber('1200.00', 2, 'id'), '1.200');
    assert.equal(canonicalNumber('Rp 1.234,50', 'id'), '1234.50');
    assert.equal(canonicalNumber('1,2,3', 'id'), null);
    assert.equal(canonicalNumber('NaN', 'en'), null);
    assert.equal(localNumber('-1234.50', 2, 'id'), '-1.234,50');
});
