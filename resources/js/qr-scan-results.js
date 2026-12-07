const isAnchor = (element) => element?.tagName?.toUpperCase() === 'A';

const isButton = (element) => element?.tagName?.toUpperCase() === 'BUTTON';

const toText = (value) => value === null || value === undefined ? '' : String(value);

export const renderQrScanResult = (
    scanResult,
    data,
    {
        codeValue = '',
        withWorkspaceContext = (url) => url,
    } = {},
) => {
    const missingSelectors = [];

    if (!scanResult) {
        return { missingSelectors: ['[data-scan-result]'] };
    }

    if (!data || typeof data !== 'object') {
        return { missingSelectors: ['scan response data'] };
    }

    const getElement = (selector, isExpectedElement = () => true) => {
        const element = scanResult.querySelector(selector);

        if (!element || !isExpectedElement(element)) {
            missingSelectors.push(selector);
            return null;
        }

        return element;
    };

    const setText = (selector, value) => {
        const element = getElement(selector);

        if (element) {
            element.textContent = toText(value);
        }
    };

    scanResult.hidden = false;

    const weighingLink = getElement('[data-weighing-link]', isAnchor);
    if (weighingLink) {
        const weighingUrl = typeof data.weighing_url === 'string' && data.weighing_url.trim() !== ''
            ? data.weighing_url
            : null;

        weighingLink.hidden = weighingUrl === null;
        weighingLink.href = weighingUrl === null ? '#' : withWorkspaceContext(weighingUrl);
        weighingLink.textContent = data.status === 'Menunggu timbang bruto'
            ? 'Buka penimbangan Bruto'
            : 'Buka penimbangan Tara';
    }

    const detailLink = getElement('[data-detail-link]', isAnchor);
    if (detailLink) {
        const detailUrl = typeof data.detail_url === 'string' && data.detail_url.trim() !== ''
            ? data.detail_url
            : null;

        detailLink.hidden = detailUrl === null;
        detailLink.href = detailUrl === null ? '#' : withWorkspaceContext(detailUrl);
    }

    setText('[data-result-transaction]', data.transaction_number);
    setText('[data-result-iml]', data.iml_number || '—');
    setText('[data-result-vendor]', data.vendor);
    setText('[data-result-vehicle]', [data.vehicle, data.vehicle_type].filter(Boolean).join(' · '));
    setText('[data-result-waste]', data.waste_type);
    setText('[data-result-schedule]', data.scheduled_at);
    setText('[data-result-status]', data.status);

    const dateWarning = getElement('[data-date-warning]');
    if (dateWarning) {
        dateWarning.hidden = !data.schedule_date_mismatch;
    }

    const completedWarning = getElement('[data-completed-warning]');
    if (completedWarning) {
        completedWarning.hidden = !['Selesai', 'Disetujui'].includes(data.status);
    }

    const stageMessage = getElement('[data-stage-message]');
    if (stageMessage) {
        stageMessage.textContent = toText(data.stage_message);
        stageMessage.hidden = !data.stage_message;
    }

    const arrivalButton = getElement('[data-arrival-button]', isButton);
    if (arrivalButton) {
        arrivalButton.hidden = !data.arrival_available;
        arrivalButton.dataset.scanCode = codeValue;
    }

    const arrivalStatus = getElement('[data-arrival-status]');
    if (arrivalStatus) {
        arrivalStatus.hidden = true;
        arrivalStatus.textContent = '';
    }

    return { missingSelectors };
};
