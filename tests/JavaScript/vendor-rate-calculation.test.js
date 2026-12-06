import assert from 'node:assert/strict';
import { test } from 'node:test';
import { calculateVendorRateCents } from '../../resources/js/vendor-rate-calculation.js';

test('calculates the reference amount for 5,000 kg at Rp150,000 per ton', () => {
    assert.equal(calculateVendorRateCents(5000000, 15000000), 75000000);
});

test('updates the reference amount when the selected rate changes', () => {
    const netWeightMilliKg = 5000000;

    assert.equal(calculateVendorRateCents(netWeightMilliKg, 15000000), 75000000);
    assert.equal(calculateVendorRateCents(netWeightMilliKg, 17500000), 87500000);
});

test('keeps millikilogram precision and rejects unsafe amounts', () => {
    assert.equal(calculateVendorRateCents(5000125, 15000000), 75001875);
    assert.equal(calculateVendorRateCents(Number.MAX_SAFE_INTEGER, 15000000), null);
});
