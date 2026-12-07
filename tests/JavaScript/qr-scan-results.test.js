import assert from 'node:assert/strict';
import { test } from 'node:test';
import { renderQrScanResult } from '../../resources/js/qr-scan-results.js';

class FakeElement {
    constructor(tagName = 'DIV') {
        this.tagName = tagName;
        this.dataset = {};
        this.hidden = true;
        this.href = '';
        this.textContent = '';
    }
}

class FakeScanResult {
    constructor(missingSelectors = []) {
        this.hidden = true;
        this.elements = new Map();

        const selectorTags = {
            '[data-weighing-link]': 'A',
            '[data-detail-link]': 'A',
            '[data-arrival-button]': 'BUTTON',
        };
        const selectors = [
            '[data-weighing-link]',
            '[data-detail-link]',
            '[data-result-transaction]',
            '[data-result-iml]',
            '[data-result-vendor]',
            '[data-result-vehicle]',
            '[data-result-waste]',
            '[data-result-schedule]',
            '[data-result-status]',
            '[data-date-warning]',
            '[data-completed-warning]',
            '[data-stage-message]',
            '[data-arrival-button]',
            '[data-arrival-status]',
        ];

        selectors
            .filter((selector) => !missingSelectors.includes(selector))
            .forEach((selector) => this.elements.set(selector, new FakeElement(selectorTags[selector])));
    }

    querySelector(selector) {
        return this.elements.get(selector) ?? null;
    }
}

const scanData = (overrides = {}) => ({
    transaction_number: 'TRX-QR-TEST',
    iml_number: '44189790',
    vendor: 'Vendor Test',
    vehicle: 'B 1234 TEST',
    vehicle_type: 'Dump Truck',
    waste_type: 'Sludge',
    scheduled_at: '07 Des 2026, 10:00 WIB',
    stage_message: 'Tahap penimbangan tersedia.',
    status: 'Menunggu penimbangan',
    schedule_date_mismatch: false,
    detail_url: '/internal/transactions/27',
    weighing_url: '/internal/transactions/27/weighing/create',
    arrival_available: false,
    ...overrides,
});

test('Tara scan displays the matching weighing link and preserves tab context', () => {
    const scanResult = new FakeScanResult();
    const result = renderQrScanResult(scanResult, scanData(), {
        codeValue: 'WASTERA:1:test-token',
        withWorkspaceContext: (url) => `${url}?context=tab-token`,
    });

    assert.deepEqual(result.missingSelectors, []);
    assert.equal(scanResult.hidden, false);
    assert.equal(scanResult.querySelector('[data-weighing-link]').hidden, false);
    assert.equal(
        scanResult.querySelector('[data-weighing-link]').href,
        '/internal/transactions/27/weighing/create?context=tab-token',
    );
    assert.equal(scanResult.querySelector('[data-weighing-link]').textContent, 'Buka penimbangan Tara');
    assert.equal(scanResult.querySelector('[data-result-transaction]').textContent, 'TRX-QR-TEST');
});

test('verified Bruto scan displays the Bruto action for the backend transaction URL', () => {
    const scanResult = new FakeScanResult();
    renderQrScanResult(scanResult, scanData({
        status: 'Menunggu timbang bruto',
        weighing_url: '/internal/transactions/31/weighing/create',
    }));

    assert.equal(scanResult.querySelector('[data-weighing-link]').hidden, false);
    assert.equal(scanResult.querySelector('[data-weighing-link]').href, '/internal/transactions/31/weighing/create');
    assert.equal(scanResult.querySelector('[data-weighing-link]').textContent, 'Buka penimbangan Bruto');
});

test('a missing detail field is reported without preventing the valid weighing action', () => {
    const scanResult = new FakeScanResult(['[data-result-vendor]']);

    const result = renderQrScanResult(scanResult, scanData());

    assert.deepEqual(result.missingSelectors, ['[data-result-vendor]']);
    assert.equal(scanResult.querySelector('[data-weighing-link]').hidden, false);
    assert.equal(scanResult.querySelector('[data-result-transaction]').textContent, 'TRX-QR-TEST');
});

test('ineligible scan keeps the weighing action hidden and missing action markup is reported', () => {
    const ineligibleScan = new FakeScanResult();
    renderQrScanResult(ineligibleScan, scanData({ weighing_url: null }));
    assert.equal(ineligibleScan.querySelector('[data-weighing-link]').hidden, true);

    const malformedScan = new FakeScanResult(['[data-weighing-link]']);
    const result = renderQrScanResult(malformedScan, scanData());
    assert.ok(result.missingSelectors.includes('[data-weighing-link]'));
});
