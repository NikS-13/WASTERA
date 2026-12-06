import { initializeInternalNotifications } from './internal-notifications.js';
import { calculateVendorRateCents } from './vendor-rate-calculation.js';

const workspaceTabAuthContext = document.querySelector('meta[name="tab-auth-context"]')?.content;

if (workspaceTabAuthContext) {
    const protectedPathPrefix = workspaceTabAuthContext.startsWith('a') ? '/admin' : '/internal';
    const addTabAuthContext = (value) => {
        const url = new URL(value, window.location.href);

        if (url.origin !== window.location.origin
            || !(url.pathname === protectedPathPrefix || url.pathname.startsWith(`${protectedPathPrefix}/`))) {
            return null;
        }

        url.searchParams.set('context', workspaceTabAuthContext);

        return url.toString();
    };

    document.querySelectorAll('a[href]').forEach((link) => {
        const href = addTabAuthContext(link.href);

        if (href) {
            link.href = href;
        }
    });

    document.querySelectorAll('form[action]').forEach((form) => {
        const action = addTabAuthContext(form.action);

        if (action) {
            form.action = action;
        }
    });
}

const masterDataProposalForm = document.querySelector('[data-master-data-proposal-form]');

if (masterDataProposalForm instanceof HTMLFormElement) {
    const categorySelect = masterDataProposalForm.querySelector('[data-proposal-category]');
    const typeSelect = masterDataProposalForm.querySelector('[data-proposal-type]');
    const fieldsets = [...masterDataProposalForm.querySelectorAll('[data-proposal-fields]')];
    const targets = [...masterDataProposalForm.querySelectorAll('[data-proposal-target]')];

    const updateProposalFields = () => {
        if (!(categorySelect instanceof HTMLSelectElement) || !(typeSelect instanceof HTMLSelectElement)) {
            return;
        }

        const category = categorySelect.value;
        const isAddition = typeSelect.value === 'add';

        fieldsets.forEach((fieldset) => {
            const isVisible = fieldset.dataset.proposalFields === category;
            fieldset.hidden = !isVisible;
            const requiredFields = (fieldset.dataset.requiredFields || '').split(',');

            fieldset.querySelectorAll('input, select, textarea').forEach((input) => {
                if (!(input instanceof HTMLInputElement
                    || input instanceof HTMLSelectElement
                    || input instanceof HTMLTextAreaElement)) {
                    return;
                }

                input.disabled = !isVisible;
                const field = input.name.match(/^proposed_data\[(.+)]$/)?.[1];
                input.required = isVisible && isAddition && requiredFields.includes(field || '');
            });
        });

        targets.forEach((fieldset) => {
            const select = fieldset.querySelector('[data-proposal-target-select]');
            const isVisible = fieldset.dataset.proposalTarget === category && !isAddition;
            fieldset.hidden = !isVisible;

            if (select instanceof HTMLSelectElement) {
                select.disabled = !isVisible;
                select.required = isVisible;
            }
        });
    };

    categorySelect?.addEventListener('change', updateProposalFields);
    typeSelect?.addEventListener('change', updateProposalFields);
    masterDataProposalForm.addEventListener('submit', () => {
        if (!(typeSelect instanceof HTMLSelectElement) || typeSelect.value !== 'update') {
            return;
        }

        fieldsets.forEach((fieldset) => {
            if (fieldset.hidden) {
                return;
            }

            fieldset.querySelectorAll('input, select, textarea').forEach((input) => {
                if ((input instanceof HTMLInputElement
                    || input instanceof HTMLSelectElement
                    || input instanceof HTMLTextAreaElement)
                    && input.value === '') {
                    input.disabled = true;
                }
            });
        });
    });
    updateProposalFields();
}

const menuToggle = document.querySelector('.internal-menu-toggle');
const sidebar = document.querySelector('.internal-sidebar');
const menuClose = document.querySelector('.internal-sidebar-close');

document.querySelectorAll('[data-sidebar-section-toggle]').forEach((toggle) => {
    if (!(toggle instanceof HTMLButtonElement)) {
        return;
    }

    const section = document.getElementById(toggle.getAttribute('aria-controls') || '');

    if (!(section instanceof HTMLElement)) {
        return;
    }

    toggle.addEventListener('click', () => {
        const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
        toggle.setAttribute('aria-expanded', String(!isExpanded));
        section.hidden = isExpanded;
    });
});

if (menuToggle instanceof HTMLButtonElement && sidebar instanceof HTMLElement) {
    const mobileNavigation = window.matchMedia('(max-width: 1020px)');
    const setMenuOpen = (isOpen) => {
        menuToggle.setAttribute('aria-expanded', String(isOpen));
        menuToggle.setAttribute('aria-label', isOpen ? 'Tutup menu' : 'Buka menu');
        sidebar.classList.toggle('is-open', isOpen);
    };

    menuToggle.addEventListener('click', () => {
        const isExpanded = menuToggle.getAttribute('aria-expanded') === 'true';
        setMenuOpen(!isExpanded);
    });

    menuClose?.addEventListener('click', () => setMenuOpen(false));

    sidebar.querySelectorAll('a[href]').forEach((link) => {
        link.addEventListener('click', () => {
            if (mobileNavigation.matches) {
                setMenuOpen(false);
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!mobileNavigation.matches
            || menuToggle.getAttribute('aria-expanded') !== 'true'
            || !(event.target instanceof Node)
            || sidebar.contains(event.target)
            || menuToggle.contains(event.target)) {
            return;
        }

        setMenuOpen(false);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape'
            || menuToggle.getAttribute('aria-expanded') !== 'true') {
            return;
        }

        setMenuOpen(false);
        menuToggle.focus();
    });

    window.addEventListener('resize', () => {
        if (!mobileNavigation.matches) {
            setMenuOpen(false);
        }
    });
}

const normalizeWeightValue = (value) => {
    const trimmed = value.trim().replace(/\s/g, '');

    if (trimmed.includes(',')) {
        return trimmed.replace(/\./g, '').replace(',', '.');
    }

    if (/^[+-]?\d{1,3}(?:\.\d{3})+$/.test(trimmed)) {
        return trimmed.replace(/\./g, '');
    }

    return trimmed;
};

const parseWeightValue = (value) => {
    const normalized = normalizeWeightValue(value);

    return /^[+-]?\d+(?:\.\d{0,3})?$/.test(normalized) ? Number(normalized) : Number.NaN;
};

const formatWeightValue = (value) => {
    const normalized = normalizeWeightValue(value);

    if (!/^[+-]?\d+(?:\.\d{0,3})?$/.test(normalized)) {
        return value;
    }

    const [whole, fraction = ''] = normalized.split('.');
    const sign = whole.startsWith('-') || whole.startsWith('+') ? whole[0] : '';
    const digits = sign ? whole.slice(1) : whole;
    const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmedFraction = fraction.replace(/0+$/, '');

    return `${sign}${grouped}${trimmedFraction ? `,${trimmedFraction}` : ''}`;
};

document.querySelectorAll('[data-weight-input]').forEach((input) => {
    if (!(input instanceof HTMLInputElement)) {
        return;
    }

    input.value = formatWeightValue(input.value);
    input.addEventListener('focus', () => {
        input.value = normalizeWeightValue(input.value);
    });
    input.addEventListener('blur', () => {
        input.value = formatWeightValue(input.value);
    });
    input.form?.addEventListener('submit', () => {
        input.value = normalizeWeightValue(input.value);
    });
});

const normalizeIntegerRupiah = (value) => {
    const trimmed = value.trim().replace(/^Rp\s*/i, '').replace(/\s/g, '');

    if (/^\d+$/.test(trimmed)) {
        return trimmed;
    }

    return /^\d{1,3}(?:\.\d{3})+$/.test(trimmed)
        ? trimmed.replace(/\./g, '')
        : null;
};

const formatIntegerRupiah = (value) => {
    const normalized = normalizeIntegerRupiah(value);

    return normalized === null
        ? value
        : normalized.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
};

document.querySelectorAll('[data-rupiah-integer]').forEach((input) => {
    if (input instanceof HTMLInputElement) {
        input.value = formatIntegerRupiah(input.value);
    }
});

document.addEventListener('focusin', (event) => {
    const input = event.target;

    if (input instanceof HTMLInputElement && input.matches('[data-rupiah-integer]')) {
        input.value = normalizeIntegerRupiah(input.value) ?? input.value;
    }
});

document.addEventListener('focusout', (event) => {
    const input = event.target;

    if (input instanceof HTMLInputElement && input.matches('[data-rupiah-integer]')) {
        input.value = formatIntegerRupiah(input.value);
    }
});

document.addEventListener('submit', (event) => {
    if (!(event.target instanceof HTMLFormElement)) {
        return;
    }

    event.target.querySelectorAll('[data-rupiah-integer]').forEach((input) => {
        if (input instanceof HTMLInputElement) {
            input.value = normalizeIntegerRupiah(input.value) ?? input.value;
        }
    });
}, true);

const parseRupiahCents = (value) => {
    const amount = value.trim().replace(/^Rp\s*/i, '').replace(/\s/g, '');
    let normalized;

    if (/^\d+(?:,\d{1,2})?$/.test(amount)) {
        normalized = amount.replace(',', '.');
    } else if (/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(amount)) {
        normalized = amount.replace(/\./g, '').replace(',', '.');
    } else if (/^\d+\.\d{1,2}$/.test(amount)) {
        normalized = amount;
    } else {
        return null;
    }

    const [whole, fraction = ''] = normalized.split('.');
    const cents = (Number(whole) * 100) + Number((fraction + '00').slice(0, 2));

    return Number.isSafeInteger(cents) ? cents : null;
};

const parseWeightMilliKg = (value) => {
    const normalized = value.trim().replace(',', '.');

    if (!/^\d+(?:\.\d{1,3})?$/.test(normalized)) {
        return null;
    }

    const [whole, fraction = ''] = normalized.split('.');
    const milliKg = (Number(whole) * 1000) + Number((fraction + '000').slice(0, 3));

    return Number.isSafeInteger(milliKg) ? milliKg : null;
};

const formatRupiahCents = (cents) => {
    const wholeRupiah = Math.floor(cents / 100);
    const fraction = cents % 100;
    const formattedWhole = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(wholeRupiah);

    return `Rp${formattedWhole}${fraction ? `,${String(fraction).padStart(2, '0')}` : ''}`;
};

const invoiceRateForm = document.querySelector('[data-vendor-invoice-calculator]');

if (invoiceRateForm instanceof HTMLFormElement) {
    const rateSelect = invoiceRateForm.querySelector('#vendor-rate-id');
    const summary = invoiceRateForm.querySelector('[data-vendor-invoice-calculation-summary]');
    const officialInvoiceAmount = invoiceRateForm.querySelector('[data-official-invoice-amount]');
    const rows = [...invoiceRateForm.querySelectorAll('[data-invoice-transaction]')];
    const selectedRows = () => rows.filter((row) => row.querySelector('[data-invoice-transaction-toggle]')?.checked);

    const updateInvoiceRateCalculation = () => {
        if (!(rateSelect instanceof HTMLSelectElement) || !(summary instanceof HTMLElement)) {
            return;
        }

        const selected = selectedRows();
        const rateOption = rateSelect.selectedOptions[0];
        const rateSelected = rateSelect.value !== '' && rateOption instanceof HTMLOptionElement;

        const setSummary = (name, value) => {
            const element = summary.querySelector(`[data-${name}]`);

            if (element instanceof HTMLElement) {
                element.textContent = value;
            }
        };
        const setTransactionCalculations = (rateText, calculationText) => {
            rows.forEach((row) => {
                const rateElement = row.querySelector('[data-transaction-rate]');
                const calculationElement = row.querySelector('[data-transaction-calculation]');

                if (rateElement instanceof HTMLElement) {
                    rateElement.textContent = rateText;
                }

                if (calculationElement instanceof HTMLElement) {
                    calculationElement.textContent = calculationText;
                }
            });
        };
        const officialInvoiceCents = officialInvoiceAmount instanceof HTMLInputElement
            ? parseRupiahCents(officialInvoiceAmount.value)
            : null;

        setSummary(
            'official-invoice-total',
            officialInvoiceAmount instanceof HTMLInputElement && officialInvoiceAmount.value.trim() !== ''
                ? (officialInvoiceCents === null ? 'Format nominal belum valid' : formatRupiahCents(officialInvoiceCents))
                : 'Belum diisi',
        );

        if (!rateSelected) {
            setSummary('rate-calculation-status', selected.length === 0
                ? 'Pilih setidaknya satu transaksi. Tarif belum dipilih.'
                : 'Tarif belum dipilih. Perhitungan tarif tidak tersedia.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations('Tarif belum dipilih', 'Belum dihitung');

            return;
        }

        if (selected.length === 0) {
            setSummary('rate-calculation-status', 'Pilih setidaknya satu transaksi untuk menghitung tarif.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations(`${formatRupiahCents(parseRupiahCents(rateOption.dataset.rateValue || '') || 0)}/ton`, 'Pilih transaksi');

            return;
        }

        const wasteTypeId = rateOption.dataset.wasteTypeId;
        const effectiveFrom = rateOption.dataset.effectiveFrom || '';
        const effectiveTo = rateOption.dataset.effectiveTo || '';
        const hasValidRateForAll = selected.every((row) => row.dataset.wasteTypeId === wasteTypeId
            && row.dataset.scheduledDate >= effectiveFrom
            && (effectiveTo === '' || row.dataset.scheduledDate <= effectiveTo));

        if (!hasValidRateForAll) {
            setSummary('rate-calculation-status', 'Tarif ini tidak berlaku untuk material, klasifikasi, atau periode salah satu transaksi yang dipilih.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations('Tarif tidak berlaku', 'Tidak dihitung');

            return;
        }

        const weightValues = selected.map((row) => ({
            tare: parseWeightMilliKg(row.dataset.tareWeight || ''),
            gross: parseWeightMilliKg(row.dataset.grossWeight || ''),
            net: parseWeightMilliKg(row.dataset.netWeight || ''),
        }));

        if (weightValues.some((weight) => weight.tare === null || weight.gross === null || weight.net === null)) {
            setSummary('rate-calculation-status', 'Data timbang terverifikasi belum lengkap; perhitungan tarif tidak tersedia.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations(`${formatRupiahCents(parseRupiahCents(rateOption.dataset.rateValue || '') || 0)}/ton`, 'Data timbang belum lengkap');

            return;
        }

        const rateCents = parseRupiahCents(rateOption.dataset.rateValue || '');
        if (rateCents === null) {
            setSummary('rate-calculation-status', 'Nilai tarif atau berat terlalu besar untuk dihitung.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations('Tarif tidak valid', 'Tidak dihitung');

            return;
        }

        const totalTareMilliKg = weightValues.reduce((total, weight) => total + weight.tare, 0);
        const totalGrossMilliKg = weightValues.reduce((total, weight) => total + weight.gross, 0);
        const totalNetMilliKg = weightValues.reduce((total, weight) => total + weight.net, 0);
        const transactionCents = weightValues.map((weight) => calculateVendorRateCents(weight.net, rateCents));
        if (transactionCents.some((cents) => cents === null)) {
            setSummary('rate-calculation-status', 'Nilai tarif atau berat terlalu besar untuk dihitung.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations('Tarif tidak valid', 'Tidak dihitung');

            return;
        }
        const calculatedCents = transactionCents.reduce((total, cents) => total + cents, 0);
        const formatKg = (milliKg) => `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(milliKg / 1000)} kg`;
        const formatTon = (milliKg) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 6 }).format(milliKg / 1000000);

        if (!Number.isSafeInteger(totalTareMilliKg)
            || !Number.isSafeInteger(totalGrossMilliKg)
            || !Number.isSafeInteger(totalNetMilliKg)
            || !Number.isSafeInteger(calculatedCents)
            || transactionCents.some((cents) => !Number.isSafeInteger(cents))) {
            setSummary('rate-calculation-status', 'Nilai tarif atau berat terlalu besar untuk dihitung.');
            setSummary('rate-tare', '—');
            setSummary('rate-gross', '—');
            setSummary('rate-net', '—');
            setSummary('rate-conversion', '—');
            setSummary('rate-per-ton', '—');
            setSummary('rate-formula', '—');
            setSummary('rate-total', '—');
            setTransactionCalculations('Tarif tidak valid', 'Tidak dihitung');

            return;
        }

        setSummary('rate-calculation-status', 'Hasil ini hanya pembanding; nominal invoice resmi mengikuti dokumen vendor.');
        setSummary('rate-tare', formatKg(totalTareMilliKg));
        setSummary('rate-gross', formatKg(totalGrossMilliKg));
        setSummary('rate-net', formatKg(totalNetMilliKg));
        setSummary('rate-conversion', `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(totalNetMilliKg / 1000)} ÷ 1.000 = ${formatTon(totalNetMilliKg)} ton`);
        setSummary('rate-per-ton', `${formatRupiahCents(rateCents)}/ton`);
        setSummary('rate-formula', `${formatTon(totalNetMilliKg)} ton × ${formatRupiahCents(rateCents)}/ton`);
        setSummary('rate-total', formatRupiahCents(calculatedCents));
        selected.forEach((row, index) => {
            const rateElement = row.querySelector('[data-transaction-rate]');
            const calculationElement = row.querySelector('[data-transaction-calculation]');
            const netWeight = weightValues[index].net;

            if (rateElement instanceof HTMLElement) {
                rateElement.textContent = `${formatRupiahCents(rateCents)}/ton`;
            }

            if (calculationElement instanceof HTMLElement) {
                calculationElement.textContent = `${formatTon(netWeight)} ton × ${formatRupiahCents(rateCents)} = ${formatRupiahCents(transactionCents[index])}`;
            }
        });
        rows.filter((row) => !selected.includes(row)).forEach((row) => {
            const rateElement = row.querySelector('[data-transaction-rate]');
            const calculationElement = row.querySelector('[data-transaction-calculation]');

            if (rateElement instanceof HTMLElement) {
                rateElement.textContent = `${formatRupiahCents(rateCents)}/ton`;
            }

            if (calculationElement instanceof HTMLElement) {
                calculationElement.textContent = 'Tidak dipilih';
            }
        });
    };

    rateSelect?.addEventListener('change', updateInvoiceRateCalculation);
    officialInvoiceAmount?.addEventListener('input', updateInvoiceRateCalculation);
    rows.forEach((row) => {
        row.querySelector('[data-invoice-transaction-toggle]')?.addEventListener('change', updateInvoiceRateCalculation);
    });
    updateInvoiceRateCalculation();
}

const nettoForm = document.querySelector('[data-netto-form]');

if (nettoForm instanceof HTMLFormElement) {
    const grossInput = nettoForm.querySelector('#gross-weight');
    const netPreview = nettoForm.querySelector('#net-weight-preview');

    const updateNetPreview = () => {
        if (!(grossInput instanceof HTMLInputElement)
            || !(netPreview instanceof HTMLElement)) {
            return;
        }

        const gross = parseWeightValue(grossInput.value);
        const tare = parseWeightValue(nettoForm.dataset.tareWeight || '');

        netPreview.textContent = grossInput.value !== '' && Number.isFinite(tare) && gross >= tare
            ? new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(gross - tare)
            : '—';
    };

    grossInput?.addEventListener('input', updateNetPreview);
    updateNetPreview();
}

const initializeImlNumberField = (form) => {
    const imlInput = form.querySelector('#iml-number');
    const status = form.querySelector('[data-iml-status]');
    const serverError = form.querySelector('[data-iml-server-error]');
    const suggestionButton = form.querySelector('[data-use-iml-suggestion]');
    const suggestion = form.querySelector('[data-iml-suggestion]');

    if (!(imlInput instanceof HTMLInputElement) || !(status instanceof HTMLElement)) {
        return;
    }

    if (imlInput.value === ''
        && serverError instanceof HTMLElement
        && serverError.textContent.trim() === 'Nomor IML sudah digunakan.') {
        serverError.remove();
    }

    let debounceTimer = null;
    let requestId = 0;
    let activeRequest = null;

    const formatError = () => {
        if (imlInput.value === '') {
            return 'Nomor IML wajib diisi.';
        }

        if (!/^[0-9]*$/.test(imlInput.value)) {
            return 'Nomor IML hanya boleh berisi angka 0-9.';
        }

        if (imlInput.value.length !== 8) {
            return 'Nomor IML harus tepat 8 digit.';
        }

        return '';
    };

    const setStatus = (message, isError = false) => {
        status.textContent = message;
        status.classList.toggle('internal-field-error', isError);
        status.classList.toggle('internal-field-help', !isError);
    };

    const checkAvailability = async () => {
        const number = imlInput.value;
        const invalidFormatMessage = formatError();

        if (invalidFormatMessage) {
            imlInput.setCustomValidity(invalidFormatMessage);
            setStatus(invalidFormatMessage, true);
            return;
        }

        if (number === imlInput.dataset.originalIml && imlInput.dataset.originalIml !== '') {
            imlInput.setCustomValidity('');
            setStatus('Nomor IML ini tetap digunakan oleh jadwal yang sedang diedit.');
            return;
        }

        const currentRequestId = ++requestId;
        activeRequest?.abort();
        activeRequest = new AbortController();
        imlInput.setCustomValidity('');
        setStatus('Memeriksa ketersediaan nomor IML…');

        const availabilityUrl = new URL(imlInput.dataset.availabilityUrl, window.location.href);
        availabilityUrl.searchParams.set('number', number);

        if (workspaceTabAuthContext) {
            availabilityUrl.searchParams.set('context', workspaceTabAuthContext);
        }

        try {
            const response = await fetch(availabilityUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: activeRequest.signal,
            });
            const result = await response.json();

            if (currentRequestId !== requestId || number !== imlInput.value) {
                return;
            }

            if (!response.ok) {
                throw new Error(result.message || `Pemeriksaan nomor IML gagal (HTTP ${response.status}).`);
            }

            imlInput.setCustomValidity(result.available ? '' : result.message);
            setStatus(result.message, !result.available);
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') {
                return;
            }

            console.error('Unable to check IML number availability.', error);
            if (currentRequestId === requestId) {
                imlInput.setCustomValidity('');
                setStatus('Ketersediaan nomor belum dapat diperiksa. Sistem akan memvalidasi kembali saat disimpan.', true);
            }
        }
    };

    imlInput.addEventListener('input', () => {
        window.clearTimeout(debounceTimer);
        requestId += 1;
        activeRequest?.abort();
        serverError?.remove();

        const invalidFormatMessage = formatError();
        if (invalidFormatMessage) {
            imlInput.setCustomValidity(invalidFormatMessage);
            setStatus(invalidFormatMessage, true);
            return;
        }

        imlInput.setCustomValidity('');
        if (imlInput.value === imlInput.dataset.originalIml && imlInput.dataset.originalIml !== '') {
            setStatus('Nomor IML ini tetap digunakan oleh jadwal yang sedang diedit.');
            return;
        }

        setStatus('');
        debounceTimer = window.setTimeout(() => {
            void checkAvailability();
        }, 300);
    });

    imlInput.addEventListener('blur', () => {
        window.clearTimeout(debounceTimer);
        void checkAvailability();
    });

    suggestionButton?.addEventListener('click', async () => {
        if (!(suggestion instanceof HTMLElement) || !(suggestionButton instanceof HTMLButtonElement)) {
            return;
        }

        const suggestionUrl = new URL(suggestionButton.dataset.suggestionUrl || '', window.location.href);
        const tabAuthContext = document.querySelector('meta[name="tab-auth-context"]')?.content;
        if (tabAuthContext) {
            suggestionUrl.searchParams.set('context', tabAuthContext);
        }

        suggestionButton.disabled = true;

        try {
            const response = await fetch(suggestionUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const result = await response.json();

            if (!response.ok) {
                throw new Error(result.message || `Saran nomor IML gagal dimuat (HTTP ${response.status}).`);
            }

            if (typeof result.suggestion !== 'string') {
                suggestion.textContent = 'Tidak tersedia';
                setStatus('Tidak ada nomor IML berikutnya yang tersedia.', true);
                return;
            }

            suggestion.textContent = result.suggestion;
            imlInput.value = result.suggestion;
            imlInput.dispatchEvent(new Event('input', { bubbles: true }));
            imlInput.focus();
        } catch (error) {
            console.error('Unable to load the latest IML suggestion.', error);
            setStatus('Saran nomor IML belum dapat dimuat. Coba lagi.', true);
        } finally {
            suggestionButton.disabled = false;
        }
    });

    if (imlInput.value !== '') {
        void checkAvailability();
    }
};

const initializeVendorScopedOptions = (form) => {
    const vendorSelect = form.querySelector('#vendor-id');

    if (!(vendorSelect instanceof HTMLSelectElement)
        || form.dataset.vendorSearchableOptionsInitialized === '1') {
        return;
    }
    form.dataset.vendorSearchableOptionsInitialized = '1';

    const controls = [...form.querySelectorAll('[data-searchable-select-value]')]
        .map((select) => {
            if (!(select instanceof HTMLSelectElement)) {
                return null;
            }

            const name = select.dataset.searchableSelectValue;
            const searchInput = form.querySelector(`[data-searchable-select-input="${name}"]`);
            const optionsContainer = form.querySelector(`[data-searchable-select-options="${name}"]`);

            if (!(searchInput instanceof HTMLInputElement)
                || !(optionsContainer instanceof HTMLElement)) {
                return null;
            }

            return { name, select, searchInput, optionsContainer };
        })
        .filter((control) => control !== null);
    const controlsByName = new Map(controls.map((control) => [control.name, control]));

    const closeOptions = (control) => {
        control.optionsContainer.replaceChildren();
        control.searchInput.setAttribute('aria-expanded', 'false');
    };

    const matchesOption = (control, option, query, includeSelectedArchivedVendor = false) => {
        const { name } = control;
        const isVendorScoped = name === 'vehicle' || name === 'driver';
        const currentVendorId = vendorSelect.value;
        const isVendorMatch = !isVendorScoped
            || (currentVendorId !== '' && option.dataset.vendor === currentVendorId);
        const isActiveVendor = name !== 'vendor'
            || option.dataset.active !== '0'
            || (includeSelectedArchivedVendor && option.selected);
        const isSearchMatch = (option.dataset.searchText || option.textContent)
            .toLocaleLowerCase()
            .includes(query);

        return isVendorMatch && isActiveVendor && isSearchMatch;
    };

    const updateSelectOptions = (control) => {
        const { name, select, searchInput } = control;
        const query = searchInput.value.trim().toLocaleLowerCase();
        const isVendorScoped = name === 'vehicle' || name === 'driver';

        select.disabled = isVendorScoped && vendorSelect.value === '';

        [...select.options].forEach((option) => {
            if (option.value === '') {
                option.hidden = false;
                option.disabled = true;

                return;
            }

            const isVisible = matchesOption(control, option, query, true);
            option.hidden = !isVisible;
            option.disabled = !isVisible;
        });

        const selectedOption = select.selectedOptions.item(0);

        if (selectedOption?.value && (selectedOption.hidden || selectedOption.disabled)) {
            select.value = '';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    const renderOptions = (control) => {
        const { name, select, searchInput, optionsContainer } = control;
        const query = searchInput.value.trim().toLocaleLowerCase();
        const isVendorScoped = name === 'vehicle' || name === 'driver';
        const options = [...select.options]
            .filter((option) => option.value !== '')
            .filter((option) => matchesOption(control, option, query));

        optionsContainer.replaceChildren();

        if (isVendorScoped && vendorSelect.value === '') {
            optionsContainer.append(createSearchableSelectMessage('Pilih vendor terlebih dahulu.'));
        } else if (options.length === 0) {
            optionsContainer.append(createSearchableSelectMessage('Data tidak ditemukan'));
        } else {
            options.forEach((option) => {
                const button = document.createElement('button');
                button.className = 'transaction-location-option';
                button.type = 'button';
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', String(select.value === option.value));
                button.textContent = option.textContent.trim();
                button.addEventListener('click', () => {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                });
                optionsContainer.append(button);
            });
        }

        searchInput.setAttribute('aria-expanded', 'true');
    };

    const updateSelection = (control) => {
        control.searchInput.value = '';
        closeOptions(control);
    };

    controls.forEach((control) => {
        control.searchInput.addEventListener('input', () => {
            const query = control.searchInput.value;

            updateSelectOptions(control);

            if (control.searchInput.value !== query) {
                control.searchInput.value = query;
                updateSelectOptions(control);
            }

            if (control.searchInput.value.trim() === '') {
                closeOptions(control);
            } else {
                renderOptions(control);
            }
        });
        control.searchInput.addEventListener('keydown', (event) => {
            const resultOptions = [...control.optionsContainer.querySelectorAll('[role="option"]:not([aria-disabled="true"])')];

            if (event.key === 'ArrowDown' && resultOptions.length > 0) {
                event.preventDefault();
                resultOptions[0].focus();
            } else if (event.key === 'ArrowUp' && resultOptions.length > 0) {
                event.preventDefault();
                resultOptions[resultOptions.length - 1].focus();
            } else if (event.key === 'Enter' && resultOptions.length > 0) {
                event.preventDefault();
                resultOptions[0].click();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeOptions(control);
            }
        });
        control.select.addEventListener('change', () => {
            updateSelection(control);
            updateSelectOptions(control);
        });
        control.optionsContainer.addEventListener('keydown', (event) => {
            const resultOptions = [...control.optionsContainer.querySelectorAll('[role="option"]:not([aria-disabled="true"])')];
            const activeIndex = resultOptions.indexOf(document.activeElement);

            if (event.key === 'ArrowDown' && activeIndex < resultOptions.length - 1) {
                event.preventDefault();
                resultOptions[activeIndex + 1].focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (activeIndex > 0) {
                    resultOptions[activeIndex - 1].focus();
                } else {
                    control.searchInput.focus();
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeOptions(control);
                control.searchInput.focus();
            }
        });
        document.addEventListener('click', (event) => {
            if (!control.searchInput.parentElement?.contains(event.target)) {
                closeOptions(control);
            }
        });
    });

    let selectedVendorId = vendorSelect.value;
    vendorSelect.addEventListener('change', () => {
        const currentVendorId = vendorSelect.value;

        if (currentVendorId !== selectedVendorId) {
            selectedVendorId = currentVendorId;

            ['vehicle', 'driver'].forEach((name) => {
                const control = controlsByName.get(name);

                if (!control) {
                    return;
                }

                control.searchInput.value = '';
                closeOptions(control);

                if (control.select.value !== '') {
                    control.select.value = '';
                    control.select.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        }

        controls.forEach(updateSelectOptions);
    });

    controls.forEach((control) => {
        updateSelection(control);
        updateSelectOptions(control);
    });
};

const createSearchableSelectMessage = (message) => {
    const item = document.createElement('div');
    item.className = 'transaction-location-empty';
    item.setAttribute('role', 'option');
    item.setAttribute('aria-disabled', 'true');
    item.textContent = message;

    return item;
};

const initializeLocationWarehouseOptions = (container) => {
    container.querySelectorAll('[data-location-warehouse-field]').forEach((field) => {
        const form = field.closest('form');
        const companySelect = form?.querySelector('[data-location-company-select]');
        const roleSelect = form?.querySelector('[data-location-role-select]');
        const warehouseSelect = field.querySelector('[data-location-warehouse-select]');
        const emptyMessage = field.querySelector('[data-location-warehouse-empty]');

        if (!(companySelect instanceof HTMLSelectElement)
            || !(roleSelect instanceof HTMLSelectElement)
            || !(warehouseSelect instanceof HTMLSelectElement)) {
            return;
        }

        const updateOptions = () => {
            const isOrigin = roleSelect.value === 'asal';
            field.hidden = !isOrigin;
            warehouseSelect.disabled = !isOrigin;
            let availableCount = 0;

            [...warehouseSelect.options].forEach((option) => {
                if (option.value === '') {
                    option.hidden = false;
                    option.disabled = !isOrigin;
                    return;
                }

                const matchesCompany = option.dataset.companyId === companySelect.value;
                option.hidden = !matchesCompany;
                option.disabled = !matchesCompany;
                if (matchesCompany) {
                    availableCount += 1;
                }
            });

            if (warehouseSelect.selectedOptions.item(0)?.disabled) {
                warehouseSelect.value = '';
            }

            if (emptyMessage instanceof HTMLElement) {
                emptyMessage.hidden = !isOrigin || availableCount > 0;
            }
        };

        companySelect.addEventListener('change', updateOptions);
        roleSelect.addEventListener('change', updateOptions);
        updateOptions();
    });
};

const initializeOriginWarehouseInfo = (form) => {
    const originSelect = form.querySelector('[data-location-select="origin"]');
    const warehouseInfo = form.querySelector('[data-origin-warehouse-info]');

    if (!(originSelect instanceof HTMLSelectElement) || !(warehouseInfo instanceof HTMLElement)) {
        return;
    }

    const updateWarehouseInfo = () => {
        const selected = originSelect.selectedOptions.item(0);
        warehouseInfo.textContent = !selected?.value
            ? ''
            : selected.dataset.locationWarehouse
                ? `Gudang terkait: ${selected.dataset.locationWarehouse}.`
                : 'Lokasi ini tidak terhubung ke gudang; pemuatan langsung dari lokasi.';
    };

    originSelect.addEventListener('change', updateWarehouseInfo);
    updateWarehouseInfo();
};

const transactionForm = document.querySelector('[data-transaction-form]');

if (transactionForm instanceof HTMLFormElement) {
    initializeImlNumberField(transactionForm);
    initializeVendorScopedOptions(transactionForm);
    initializeOriginWarehouseInfo(transactionForm);
    const locationFilters = [...transactionForm.querySelectorAll('[data-location-filter]')];

    locationFilters.forEach((filter) => {
        const locationType = filter.dataset.locationFilter;
        const locationSelect = transactionForm.querySelector(`[data-location-select="${locationType}"]`);
        const optionsContainer = transactionForm.querySelector(`[data-location-options="${locationType}"]`);

        if (!(filter instanceof HTMLInputElement)
            || !(locationSelect instanceof HTMLSelectElement)
            || !(optionsContainer instanceof HTMLElement)) {
            return;
        }

        const clearLocationOptions = () => {
            optionsContainer.replaceChildren();
            filter.setAttribute('aria-expanded', 'false');
        };

        const renderLocationOptions = () => {
            const query = filter.value.trim().toLocaleLowerCase();
            optionsContainer.replaceChildren();

            if (query.length < 2) {
                clearLocationOptions();
                return;
            }

            const matches = [...locationSelect.options]
                .filter((option) => option.value !== '' && !option.disabled && !option.hidden)
                .filter((option) => [
                    option.dataset.locationLabel,
                    option.dataset.locationType,
                ].some((value) => value?.toLocaleLowerCase().includes(query)));

            matches.slice(0, 6).forEach((option) => {
                const button = document.createElement('button');
                button.className = 'transaction-location-option';
                button.type = 'button';
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', String(locationSelect.value === option.value));

                const name = document.createElement('strong');
                name.textContent = option.dataset.locationLabel || option.textContent.trim();
                button.append(name);
                button.addEventListener('click', () => {
                    locationSelect.value = option.value;
                    locationSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    filter.value = option.dataset.locationLabel || '';
                    clearLocationOptions();
                });
                optionsContainer.append(button);
            });

            if (matches.length === 0) {
                const emptyMessage = document.createElement('p');
                emptyMessage.className = 'transaction-location-empty';
                emptyMessage.textContent = 'Lokasi tidak ditemukan di Master Data.';
                optionsContainer.append(emptyMessage);
            }

            filter.setAttribute('aria-expanded', 'true');
        };

        filter.addEventListener('input', renderLocationOptions);
        filter.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                clearLocationOptions();
            }
        });
        locationSelect.addEventListener('change', () => {
            if (locationSelect.value === '') {
                filter.value = '';
            }

            clearLocationOptions();
        });
        document.addEventListener('click', (event) => {
            if (!filter.parentElement?.contains(event.target)) {
                clearLocationOptions();
            }
        });

        const selectedOption = locationSelect.selectedOptions.item(0);

        if (selectedOption?.value) {
            filter.value = selectedOption.dataset.locationLabel || '';
        }
    });
}

document.querySelectorAll('[data-user-access-form]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const roleSelect = form.querySelector('[data-user-role-select]');
    const accessGroups = [...form.querySelectorAll('[data-user-access-group]')];

    if (!(roleSelect instanceof HTMLSelectElement) || accessGroups.length === 0) {
        return;
    }

    const updateAccessGroups = (resetSelection) => {
        accessGroups.forEach((group) => {
            const isSelectedRole = group.dataset.role === roleSelect.value;

            group.querySelectorAll('[data-user-access-module]').forEach((toggle) => {
                if (!(toggle instanceof HTMLInputElement)) {
                    return;
                }

                toggle.disabled = !isSelectedRole;

                if (resetSelection) {
                    toggle.checked = isSelectedRole && toggle.dataset.defaultChecked === 'true';
                }
            });
        });
    };

    roleSelect.addEventListener('change', () => updateAccessGroups(true));
    updateAccessGroups(false);
});

const userCreateDialog = document.querySelector('[data-user-create-dialog]');

if (userCreateDialog instanceof HTMLDialogElement) {
    document.querySelectorAll('[data-open-user-create-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();

            if (!userCreateDialog.open) {
                userCreateDialog.showModal();
            }
        });
    });

    document.querySelectorAll('[data-close-user-create-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', () => userCreateDialog.close());
    });

    if (userCreateDialog.hasAttribute('data-open-user-create-on-load')) {
        userCreateDialog.showModal();
    }
}

const userEditDialog = document.querySelector('[data-user-edit-dialog]');

if (userEditDialog instanceof HTMLDialogElement) {
    document.querySelectorAll('[data-close-user-edit-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', () => userEditDialog.close());
    });

    if (userEditDialog.hasAttribute('data-open-user-edit-on-load')) {
        userEditDialog.showModal();
    }
}

const qrScannerPanel = document.querySelector('[data-qr-scanner]');

if (qrScannerPanel instanceof HTMLElement) {
    const lookupForm = qrScannerPanel.querySelector('[data-qr-lookup]');
    const cameraToggle = qrScannerPanel.querySelector('[data-camera-toggle]');
    const cameraStatus = qrScannerPanel.querySelector('[data-camera-status]');
    const cameraGuide = qrScannerPanel.querySelector('.internal-qr-camera-guide');
    const scanError = qrScannerPanel.querySelector('[data-scan-error]');
    const scanResult = qrScannerPanel.querySelector('[data-scan-result]');
    const arrivalButton = qrScannerPanel.querySelector('[data-arrival-button]');
    const arrivalStatus = qrScannerPanel.querySelector('[data-arrival-status]');
    const codeInput = lookupForm?.querySelector('[name="code"]');
    const scanUrl = new URL(window.location.href);
    const withWorkspaceContext = (value) => {
        const url = new URL(value, window.location.href);
        if (workspaceTabAuthContext) {
            url.searchParams.set('context', workspaceTabAuthContext);
        }

        return url.toString();
    };
    let scanner = null;
    let cameraIsRunning = false;
    let lookupIsRunning = false;
    let lastDecodeHintAt = 0;

    const showScanError = (message) => {
        if (scanError instanceof HTMLElement) {
            scanError.textContent = message;
            scanError.hidden = false;
        }
    };

    const hideScanError = () => {
        if (scanError instanceof HTMLElement) {
            scanError.textContent = '';
            scanError.hidden = true;
        }
    };

    const stopCamera = async (statusMessage = 'Kamera dimatikan.') => {
        if (!cameraIsRunning || !scanner) {
            return;
        }

        try {
            await scanner.stop();
            cameraIsRunning = false;
            if (cameraToggle instanceof HTMLButtonElement) {
                cameraToggle.textContent = 'Nyalakan kamera';
                cameraToggle.setAttribute('aria-pressed', 'false');
            }
            if (cameraStatus instanceof HTMLElement) {
                cameraStatus.textContent = statusMessage;
            }
        } catch (error) {
            console.error('Unable to stop the QR scanner camera.', error);
            showScanError('Kamera belum dapat dihentikan dengan benar. Tutup tab ini untuk melepas akses kamera.');
        }
    };

    const showScanResult = (data) => {
        if (!(scanResult instanceof HTMLElement)) {
            return;
        }

        scanResult.hidden = false;
        scanResult.querySelector('[data-result-transaction]').textContent = data.transaction_number;
        scanResult.querySelector('[data-result-iml]').textContent = data.iml_number || '—';
        scanResult.querySelector('[data-result-vendor]').textContent = data.vendor;
        scanResult.querySelector('[data-result-vehicle]').textContent = [data.vehicle, data.vehicle_type].filter(Boolean).join(' · ');
        scanResult.querySelector('[data-result-waste]').textContent = data.waste_type;
        scanResult.querySelector('[data-result-schedule]').textContent = data.scheduled_at;
        scanResult.querySelector('[data-result-status]').textContent = data.status;
        scanResult.querySelector('[data-date-warning]').hidden = !data.schedule_date_mismatch;
        scanResult.querySelector('[data-completed-warning]').hidden = !['Selesai', 'Disetujui'].includes(data.status);
        const stageMessage = scanResult.querySelector('[data-stage-message]');
        stageMessage.textContent = data.stage_message || '';
        stageMessage.hidden = !data.stage_message;

        const detailLink = scanResult.querySelector('[data-detail-link]');
        if (detailLink instanceof HTMLAnchorElement) {
            detailLink.hidden = !data.detail_url;
            detailLink.href = data.detail_url || '#';
        }

        const weighingLink = scanResult.querySelector('[data-weighing-link]');
        if (weighingLink instanceof HTMLAnchorElement) {
            weighingLink.hidden = !data.weighing_url;
            weighingLink.href = data.weighing_url || '#';
            weighingLink.textContent = data.status === 'Menunggu timbang bruto'
                ? 'Buka penimbangan Bruto'
                : 'Buka penimbangan Tara';
        }

        if (arrivalButton instanceof HTMLButtonElement) {
            arrivalButton.hidden = !data.arrival_available;
            arrivalButton.dataset.scanCode = codeInput instanceof HTMLInputElement ? codeInput.value.trim() : '';
        }

        if (arrivalStatus instanceof HTMLElement) {
            arrivalStatus.hidden = true;
            arrivalStatus.textContent = '';
        }
    };

    const resolveCode = async (code) => {
        if (!(lookupForm instanceof HTMLFormElement) || lookupIsRunning) {
            return;
        }

        try {
            const scannedUrl = new URL(code);
            const publicVerificationMatch = scannedUrl.protocol === 'https:'
                && scannedUrl.hostname === 'wastera.web.id'
                ? scannedUrl.pathname.match(/^\/verifikasi\/dokumen\/([a-f0-9]{64})\/(?:iml|surat-jalan)\/?$/i)
                : null;

            if (publicVerificationMatch) {
                code = `WASTERA:1:${publicVerificationMatch[1]}`;
            } else if (scannedUrl.origin === window.location.origin
                && scannedUrl.pathname === scanUrl.pathname
                && scannedUrl.searchParams.has('code')) {
                code = scannedUrl.searchParams.get('code') || code;
            }
        } catch {
            // The input can contain a plain IML number or the legacy WASTERA token format.
        }

        if (codeInput instanceof HTMLInputElement) {
            codeInput.value = code;
        }

        lookupIsRunning = true;
        hideScanError();
        if (scanResult instanceof HTMLElement) {
            scanResult.hidden = true;
        }

        const button = lookupForm.querySelector('[data-lookup-button]');
        if (button instanceof HTMLButtonElement) {
            button.disabled = true;
            button.textContent = 'Memeriksa…';
        }

        try {
            const csrf = lookupForm.querySelector('input[name="_token"]');
            const response = await fetch(withWorkspaceContext(qrScannerPanel.dataset.resolveUrl), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf instanceof HTMLInputElement ? csrf.value : '',
                },
                body: JSON.stringify({ code }),
            });
            const result = await response.json();

            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0] || result.message;
                throw new Error(message || `Transaksi tidak dapat diperiksa (HTTP ${response.status}).`);
            }

            showScanResult(result.data);
        } catch (error) {
            console.error('Unable to resolve the scanned transport QR.', error);
            showScanError(error instanceof Error ? error.message : 'QR Code atau nomor IML tidak dapat diperiksa.');
        } finally {
            lookupIsRunning = false;
            if (button instanceof HTMLButtonElement) {
                button.disabled = false;
                button.textContent = 'Periksa transaksi';
            }
        }
    };

    if (lookupForm instanceof HTMLFormElement && codeInput instanceof HTMLInputElement) {
        lookupForm.addEventListener('submit', (event) => {
            event.preventDefault();
            void resolveCode(codeInput.value.trim());
        });

        const linkedCode = scanUrl.searchParams.get('code');
        if (linkedCode) {
            codeInput.value = linkedCode;
            void resolveCode(linkedCode);
        }
    }

    if (cameraToggle instanceof HTMLButtonElement && cameraStatus instanceof HTMLElement) {
        cameraToggle.addEventListener('click', async () => {
            if (cameraIsRunning) {
                await stopCamera();
                return;
            }

            hideScanError();
            cameraToggle.disabled = true;
            cameraStatus.textContent = 'Menyiapkan kamera…';
            try {
                if (!scanner) {
                    const { Html5Qrcode, Html5QrcodeSupportedFormats } = await import('html5-qrcode');
                    scanner = new Html5Qrcode('qr-reader', {
                        formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
                        verbose: false,
                        experimentalFeatures: {
                            useBarCodeDetectorIfSupported: false,
                        },
                    });
                }
                await scanner.start(
                    { facingMode: 'environment' },
                    {
                        fps: 10,
                        qrbox: (viewfinderWidth, viewfinderHeight) => {
                            const size = Math.floor(Math.min(viewfinderWidth, viewfinderHeight, 320));
                            if (cameraGuide instanceof HTMLElement) {
                                cameraGuide.style.width = `${size}px`;
                            }

                            return { width: size, height: size };
                        },
                        videoConstraints: {
                            facingMode: 'environment',
                            width: { ideal: 1280 },
                            height: { ideal: 720 },
                        },
                    },
                    (decodedText) => {
                        if (lookupIsRunning || !(codeInput instanceof HTMLInputElement)) {
                            return;
                        }

                        codeInput.value = decodedText;
                        void stopCamera('QR berhasil terbaca. Memeriksa transaksi…');
                        void resolveCode(decodedText);
                    },
                    () => {
                        const now = Date.now();
                        if (now - lastDecodeHintAt < 5000 || lookupIsRunning) {
                            return;
                        }

                        lastDecodeHintAt = now;
                        cameraStatus.textContent = 'QR belum terbaca. Pastikan seluruh kode terlihat, tidak silau, dan dekatkan kamera.';
                    },
                );
                cameraIsRunning = true;
                cameraToggle.textContent = 'Matikan kamera';
                cameraToggle.setAttribute('aria-pressed', 'true');
                cameraStatus.textContent = 'Kamera aktif. Posisikan QR di dalam bingkai.';
            } catch (error) {
                console.error('Unable to start the QR scanner camera.', error);
                const detail = error instanceof Error ? error.message.toLocaleLowerCase() : '';
                const message = detail.includes('permission') || detail.includes('denied')
                    ? 'Izin kamera ditolak. Izinkan kamera di browser atau masukkan nomor IML secara manual.'
                    : detail.includes('not found') || detail.includes('no camera')
                        ? 'Kamera tidak ditemukan. Gunakan input nomor IML secara manual.'
                        : 'Kamera tidak dapat dibuka. Pastikan izin kamera aktif dan halaman dibuka melalui HTTPS.';
                cameraStatus.textContent = message;
                showScanError(message);
            } finally {
                cameraToggle.disabled = false;
            }
        });
    }

    if (arrivalButton instanceof HTMLButtonElement && arrivalStatus instanceof HTMLElement) {
        arrivalButton.addEventListener('click', async () => {
            const csrf = lookupForm?.querySelector('input[name="_token"]');
            arrivalButton.disabled = true;
            arrivalButton.textContent = 'Mencatat kedatangan…';
            arrivalStatus.hidden = true;

            try {
                const response = await fetch(withWorkspaceContext(qrScannerPanel.dataset.arrivalUrl), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf instanceof HTMLInputElement ? csrf.value : '',
                    },
                    body: JSON.stringify({ code: arrivalButton.dataset.scanCode }),
                });
                const result = await response.json();

                if (!response.ok) {
                    const message = Object.values(result.errors || {}).flat()[0] || result.message;
                    throw new Error(message || `Kedatangan tidak dapat dicatat (HTTP ${response.status}).`);
                }

                arrivalStatus.textContent = result.message;
                arrivalStatus.hidden = false;
                scanResult?.querySelector('[data-date-warning]')
                    ?.toggleAttribute('hidden', !result.data.schedule_date_mismatch);
                const status = scanResult?.querySelector('[data-result-status]');
                if (status instanceof HTMLElement) {
                    status.textContent = result.data.status;
                }
                arrivalButton.hidden = true;
                const weighingLink = scanResult?.querySelector('[data-weighing-link]');
                if (weighingLink instanceof HTMLAnchorElement && result.data.weighing_url) {
                    weighingLink.href = result.data.weighing_url;
                    weighingLink.textContent = 'Buka penimbangan Tara';
                    weighingLink.hidden = false;
                }
                const stageMessage = scanResult?.querySelector('[data-stage-message]');
                if (stageMessage instanceof HTMLElement) {
                    stageMessage.textContent = 'Tahap berikutnya adalah penimbangan Tara. Petugas mencatat berat dan waktu; PDF Bukti Penimbangan dibuat otomatis.';
                    stageMessage.hidden = false;
                }
            } catch (error) {
                console.error('Unable to record transport arrival from QR scan.', error);
                showScanError(error instanceof Error ? error.message : 'Kedatangan belum dapat dicatat.');
            } finally {
                arrivalButton.disabled = false;
                arrivalButton.textContent = 'Catat kedatangan melalui scan';
            }
        });
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            void stopCamera();
        }
    });
    window.addEventListener('pagehide', () => {
        void stopCamera();
    });
}

const confirmDialog = document.querySelector('[data-internal-confirm-modal]');
let pendingConfirmForm = null;
let pendingConfirmSubmitter = null;

const { showInternalSuccessToast } = initializeInternalNotifications();

const refreshInternalContent = async (status) => {
    const currentContent = document.querySelector('.internal-content');

    if (!(currentContent instanceof HTMLElement)) {
        console.error('Internal content could not be refreshed because its container was not found.');
        return;
    }

    try {
        const response = await fetch(window.location.href, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error(`Internal content refresh failed with status ${response.status}.`);
        }

        const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
        const nextContent = responseDocument.querySelector('.internal-content');

        if (!(nextContent instanceof HTMLElement)) {
            throw new Error('Internal content refresh returned an unexpected page.');
        }

        const currentTables = [...currentContent.querySelectorAll('.internal-table-wrap')];
        const nextTables = [...nextContent.querySelectorAll('.internal-table-wrap')];

        if (currentTables.length > 0 && currentTables.length === nextTables.length) {
            currentTables.forEach((table, index) => {
                table.replaceWith(document.importNode(nextTables[index], true));
            });

            const currentPagination = [...currentContent.querySelectorAll('.internal-pagination')];
            const nextPagination = [...nextContent.querySelectorAll('.internal-pagination')];

            if (currentPagination.length === nextPagination.length) {
                currentPagination.forEach((pagination, index) => {
                    pagination.replaceWith(document.importNode(nextPagination[index], true));
                });
            }
        } else {
            currentContent.replaceWith(document.importNode(nextContent, true));
        }

        const refreshedContent = document.querySelector('.internal-content');
        const alert = document.createElement('div');
        alert.className = 'internal-alert is-success';
        alert.setAttribute('role', 'status');
        alert.textContent = status;
        refreshedContent?.prepend(alert);
    } catch (error) {
        console.error('Unable to refresh the internal page after saving the form.', error);

        const alert = document.createElement('div');
        alert.className = 'internal-alert is-warning';
        alert.setAttribute('role', 'status');
        alert.textContent = `${status} Halaman belum dapat diperbarui; muat ulang halaman untuk melihat data terbaru.`;
        currentContent.prepend(alert);
        window.location.reload();
    }
};

const clearAsyncValidationErrors = (form) => {
    form.querySelectorAll('[data-async-validation-error]').forEach((error) => {
        const fieldName = error.dataset.field;
        if (fieldName) {
            form.querySelectorAll('input[name], select[name], textarea[name]').forEach((field) => {
                if (field.name === fieldName) {
                    field.removeAttribute('aria-invalid');
                }
            });
        }
        error.remove();
    });
    form.querySelectorAll('[data-async-validation-summary]').forEach((summary) => summary.remove());
    form.querySelectorAll('[data-async-action-error]').forEach((error) => error.remove());
};

const showAsyncValidationErrors = (form, errors) => {
    clearAsyncValidationErrors(form);
    let firstInvalidField = null;
    const unassignedMessages = [];
    const validationMessages = [];

    Object.entries(errors).forEach(([fieldName, messages]) => {
        const message = Array.isArray(messages) ? messages[0] : String(messages);
        validationMessages.push(message);
        const field = [...form.querySelectorAll('input[name], select[name], textarea[name]')]
            .find((candidate) => candidate.name === fieldName);
        const fieldContainer = field?.closest('.internal-field');

        if (!(field instanceof HTMLElement) || !(fieldContainer instanceof HTMLElement)) {
            unassignedMessages.push(message);
            return;
        }

        field.setAttribute('aria-invalid', 'true');
        const error = document.createElement('small');
        error.className = 'internal-field-error';
        error.setAttribute('role', 'alert');
        error.dataset.asyncValidationError = 'true';
        error.dataset.field = fieldName;
        error.textContent = message;
        fieldContainer.append(error);
        firstInvalidField ||= field;
    });

    if (unassignedMessages.length > 0 || form.matches('[data-master-data-form]')) {
        const summary = document.createElement('div');
        summary.className = 'internal-alert is-error';
        summary.setAttribute('role', 'alert');
        summary.dataset.asyncValidationSummary = 'true';
        summary.dataset.persistentNotification = 'true';
        summary.textContent = form.matches('[data-master-data-form]')
            ? [...new Set(validationMessages)].join(' ')
            : unassignedMessages.join(' ');
        (form.closest('.internal-modal-shell') || form).prepend(summary);
    }

    firstInvalidField?.focus();
};

const submitAsyncInternalAction = async (form, submitter) => {
    if (form.dataset.asyncSubmitting === '1') {
        return;
    }

    form.dataset.asyncSubmitting = '1';
    const isTransportScheduleForm = form.matches('[data-transaction-form]');
    const isMasterDataForm = form.matches('[data-master-data-form]');
    const expectsJsonResponse = isTransportScheduleForm || isMasterDataForm;
    if (expectsJsonResponse) {
        clearAsyncValidationErrors(form);
    }

    const formData = new FormData(form);

    if (workspaceTabAuthContext && !formData.has('context')) {
        formData.append('context', workspaceTabAuthContext);
    }

    if ((submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement)
        && submitter.name
        && !formData.has(submitter.name)) {
        formData.append(submitter.name, submitter.value);
    }

    const confirmButton = confirmDialog?.querySelector('[data-confirm-internal-action]');
    if (confirmButton instanceof HTMLButtonElement) {
        confirmButton.disabled = true;
        confirmButton.textContent = 'Memproses…';
    }

    const confirmMessage = confirmDialog?.querySelector('[data-internal-confirm-message]');
    if (confirmMessage instanceof HTMLElement) {
        confirmMessage.textContent = 'Tindakan sedang diproses…';
    }

    form.setAttribute('aria-busy', 'true');

    const actionButtons = [...form.querySelectorAll('button[type="submit"], input[type="submit"]')];
    actionButtons.forEach((button) => {
        button.disabled = true;
    });

    try {
        const response = await fetch(form.action || window.location.href, {
            method: form.method.toUpperCase(),
            body: formData,
            credentials: 'same-origin',
            headers: {
                Accept: expectsJsonResponse ? 'application/json' : 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const responseText = await response.text();
        const redirectedToLogin = response.url.includes('/masuk');
        const notFoundMessage = response.status === 404 ? 'Data tidak ditemukan atau sudah dihapus.' : null;
        let jsonResponse = null;

        if (expectsJsonResponse && response.headers.get('content-type')?.includes('application/json')) {
            jsonResponse = JSON.parse(responseText);
        }

        if (expectsJsonResponse && jsonResponse?.errors && typeof jsonResponse.errors === 'object') {
            showAsyncValidationErrors(form, jsonResponse.errors);

            if (response.ok && response.status !== 422) {
                throw new Error(jsonResponse.message || 'Penyimpanan tidak berhasil.');
            }

            return;
        }

        if (isMasterDataForm) {
            if (!response.ok || redirectedToLogin) {
                throw new Error(jsonResponse?.message || notFoundMessage || `Penyimpanan tidak berhasil (HTTP ${response.status}).`);
            }

            if (typeof jsonResponse?.message !== 'string') {
                throw new Error('Respons penyimpanan tidak dikenali. Data belum dapat dipastikan tersimpan.');
            }

            if (form.dataset.modalFormUrl) {
                window.dispatchEvent(new CustomEvent('internal:master-data-saved', {
                    detail: { url: form.dataset.modalFormUrl },
                }));
            }

            form.closest('dialog')?.close();
            showInternalSuccessToast(jsonResponse.message);
            void refreshInternalContent(jsonResponse.message);

            return;
        }

        const responseDocument = new DOMParser().parseFromString(responseText, 'text/html');
        const successMessage = responseDocument.querySelector('.internal-alert.is-success')?.textContent?.trim();
        const errorMessage = responseDocument.querySelector('.internal-alert.is-error, .internal-field-error')?.textContent?.trim();

        if (!response.ok || redirectedToLogin || (!successMessage && (!response.redirected || errorMessage))) {
            throw new Error(errorMessage || notFoundMessage || `Tindakan tidak dapat diselesaikan (HTTP ${response.status}).`);
        }

        const notificationMessage = successMessage || 'Perubahan berhasil disimpan.';

        form.closest('dialog')?.close();
        if (confirmDialog?.open) {
            const confirmButton = confirmDialog.querySelector('[data-confirm-internal-action]');
            if (confirmButton instanceof HTMLButtonElement) {
                confirmButton.disabled = false;
                confirmButton.textContent = 'Lanjutkan';
            }
            confirmDialog.close();
        }
        pendingConfirmForm = null;
        pendingConfirmSubmitter = null;
        showInternalSuccessToast(notificationMessage);
        void refreshInternalContent(notificationMessage);
    } catch (error) {
        console.error('Unable to complete the asynchronous internal action.', error);

        const message = error instanceof Error ? error.message : 'Tindakan tidak dapat diselesaikan.';
        if (confirmDialog?.open && confirmMessage instanceof HTMLElement) {
            confirmMessage.textContent = message;
        } else {
            const alert = document.createElement('div');
            alert.className = 'internal-alert is-error';
            alert.setAttribute('role', 'alert');
            alert.dataset.asyncActionError = 'true';
            alert.textContent = message;
            const errorContainer = form.closest('.internal-modal-shell') || form;
            errorContainer.prepend(alert);
        }

        if (confirmButton instanceof HTMLButtonElement) {
            confirmButton.disabled = false;
            confirmButton.textContent = 'Coba lagi';
        }
    } finally {
        delete form.dataset.asyncSubmitting;
        form.removeAttribute('aria-busy');
        actionButtons.forEach((button) => {
            button.disabled = false;
        });
    }
};

document.addEventListener('submit', (event) => {
    if (!(event.target instanceof HTMLFormElement)) {
        return;
    }

    const form = event.target;

    if (form.dataset.confirm && form.dataset.confirmBypass !== '1' && confirmDialog instanceof HTMLDialogElement) {
        event.preventDefault();
        pendingConfirmForm = form;
        pendingConfirmSubmitter = event.submitter;
        const message = confirmDialog.querySelector('[data-internal-confirm-message]');

        if (message instanceof HTMLElement) {
            message.textContent = form.dataset.confirm;
        }

        const confirmButton = confirmDialog.querySelector('[data-confirm-internal-action]');
        if (confirmButton instanceof HTMLButtonElement) {
            confirmButton.disabled = false;
            confirmButton.textContent = 'Lanjutkan';
        }
        confirmDialog.showModal();

        return;
    }

    delete form.dataset.confirmBypass;

    const submitter = event.submitter;

    if (form.dataset.asyncInternalAction === '1') {
        event.preventDefault();
        void submitAsyncInternalAction(form, submitter);

        return;
    }

    if (submitter instanceof HTMLButtonElement && submitter.name === 'decision') {
        const note = form.querySelector('textarea[name="note"], input[name="note"]');
        const noteRequired = ['rejected', 'revision_required', 'needs_revision'].includes(submitter.value);

        if (note instanceof HTMLInputElement || note instanceof HTMLTextAreaElement) {
            note.required = noteRequired;
        }
    }
});

const pageFormDialog = document.querySelector('[data-internal-form-modal]');
const pageFormContent = pageFormDialog?.querySelector('[data-internal-form-content]');
const pageFormTitle = pageFormDialog?.querySelector('[data-internal-form-modal-title]');

const initializeInternalModalForm = (container) => {
    initializeLocationWarehouseOptions(container);

    container.querySelectorAll('form').forEach((form) => {
        if (form instanceof HTMLFormElement) {
            form.dataset.asyncInternalAction = '1';
        }
    });

    const masterDataProposalForm = container.querySelector('[data-master-data-proposal-form]');

    if (masterDataProposalForm instanceof HTMLFormElement) {
        const categorySelect = masterDataProposalForm.querySelector('[data-proposal-category]');
        const typeSelect = masterDataProposalForm.querySelector('[data-proposal-type]');
        const fieldsets = [...masterDataProposalForm.querySelectorAll('[data-proposal-fields]')];
        const targets = [...masterDataProposalForm.querySelectorAll('[data-proposal-target]')];

        const updateProposalFields = () => {
            if (!(categorySelect instanceof HTMLSelectElement) || !(typeSelect instanceof HTMLSelectElement)) {
                return;
            }

            const isAddition = typeSelect.value === 'add';

            fieldsets.forEach((fieldset) => {
                const isVisible = fieldset.dataset.proposalFields === categorySelect.value;
                fieldset.hidden = !isVisible;
                const requiredFields = (fieldset.dataset.requiredFields || '').split(',');

                fieldset.querySelectorAll('input, select, textarea').forEach((input) => {
                    if (!(input instanceof HTMLInputElement
                        || input instanceof HTMLSelectElement
                        || input instanceof HTMLTextAreaElement)) {
                        return;
                    }

                    input.disabled = !isVisible;
                    const field = input.name.match(/^proposed_data\[(.+)]$/)?.[1];
                    input.required = isVisible && isAddition && requiredFields.includes(field || '');
                });
            });

            targets.forEach((target) => {
                const select = target.querySelector('[data-proposal-target-select]');
                const isVisible = target.dataset.proposalTarget === categorySelect.value && !isAddition;
                target.hidden = !isVisible;

                if (select instanceof HTMLSelectElement) {
                    select.disabled = !isVisible;
                    select.required = isVisible;
                }
            });
        };

        categorySelect?.addEventListener('change', updateProposalFields);
        typeSelect?.addEventListener('change', updateProposalFields);
        updateProposalFields();
    }

    const scheduledInput = container.querySelector('#scheduled-at');

    if (scheduledInput instanceof HTMLInputElement) {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(new Date());
        const dateParts = Object.fromEntries(parts.map((part) => [part.type, part.value]));
        scheduledInput.min = `${dateParts.year}-${dateParts.month}-${dateParts.day}T00:00`;
    }

    const transactionForm = container.querySelector('[data-transaction-form]');

    if (transactionForm instanceof HTMLFormElement) {
        initializeImlNumberField(transactionForm);
        initializeVendorScopedOptions(transactionForm);
        initializeOriginWarehouseInfo(transactionForm);

        transactionForm.querySelectorAll('[data-location-filter]').forEach((filter) => {
            if (!(filter instanceof HTMLInputElement)) {
                return;
            }

            const locationType = filter.dataset.locationFilter;
            const locationSelect = transactionForm.querySelector(`[data-location-select="${locationType}"]`);
            const optionsContainer = transactionForm.querySelector(`[data-location-options="${locationType}"]`);

            if (!(locationSelect instanceof HTMLSelectElement) || !(optionsContainer instanceof HTMLElement)) {
                return;
            }

            const clearOptions = () => {
                optionsContainer.replaceChildren();
                filter.setAttribute('aria-expanded', 'false');
            };

            initializeLocationWarehouseOptions(document);

            const renderOptions = () => {
                const query = filter.value.trim().toLocaleLowerCase();
                optionsContainer.replaceChildren();

                if (query.length < 2) {
                    clearOptions();
                    return;
                }

                const matches = [...locationSelect.options]
                    .filter((option) => option.value !== '' && !option.disabled && !option.hidden)
                    .filter((option) => [
                        option.dataset.locationLabel,
                        option.dataset.locationType,
                    ].some((value) => value?.toLocaleLowerCase().includes(query)));

                matches.slice(0, 6).forEach((option) => {
                    const button = document.createElement('button');
                    button.className = 'transaction-location-option';
                    button.type = 'button';
                    button.setAttribute('role', 'option');
                    button.setAttribute('aria-selected', String(locationSelect.value === option.value));
                    const name = document.createElement('strong');
                    name.textContent = option.dataset.locationLabel || option.textContent.trim();
                    button.append(name);
                    button.addEventListener('click', () => {
                        locationSelect.value = option.value;
                        locationSelect.dispatchEvent(new Event('change', { bubbles: true }));
                        filter.value = option.dataset.locationLabel || '';
                        clearOptions();
                    });
                    optionsContainer.append(button);
                });

                filter.setAttribute('aria-expanded', 'true');
            };

            filter.addEventListener('input', renderOptions);
            filter.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    clearOptions();
                }
            });

            const selectedOption = locationSelect.selectedOptions.item(0);
            if (selectedOption?.value) {
                filter.value = selectedOption.dataset.locationLabel || '';
            }
        });
    }
};

if (pageFormDialog instanceof HTMLDialogElement
    && pageFormContent instanceof HTMLElement
    && pageFormTitle instanceof HTMLElement) {
    let activeTrigger = null;
    let activeFormRequest = 0;
    const preloadedPageForms = new Map();

    const loadPageForm = (url) => {
        const cacheKey = url.toString();

        if (preloadedPageForms.has(cacheKey)) {
            return preloadedPageForms.get(cacheKey);
        }

        const loadPromise = fetch(cacheKey, {
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        }).then(async (response) => {
            if (!response.ok) {
                throw new Error(`Formulir tidak dapat dibuka (HTTP ${response.status}).`);
            }

            const responseDocument = new DOMParser().parseFromString(await response.text(), 'text/html');
            const modalContent = responseDocument.querySelector('.internal-content');

            if (!(modalContent instanceof HTMLElement)) {
                throw new Error('Respons formulir tidak dikenali.');
            }

            return document.importNode(modalContent, true);
        }).catch((error) => {
            preloadedPageForms.delete(cacheKey);
            throw error;
        });

        preloadedPageForms.set(cacheKey, loadPromise);
        return loadPromise;
    };

    const openPageForm = async (trigger, url, requestId) => {
        activeTrigger = trigger;
        const cacheKey = url.toString();
        pageFormTitle.textContent = trigger.dataset.modalTitle || trigger.textContent?.trim() || 'Kelola data';

        try {
            const modalContent = await loadPageForm(url);
            if (requestId !== activeFormRequest || !pageFormDialog.open) {
                return;
            }

            modalContent.querySelectorAll('.internal-sidebar, .internal-topbar, .internal-page-heading').forEach((element) => element.remove());
            pageFormContent.replaceChildren(...[...modalContent.childNodes].map((node) => document.importNode(node, true)));
            pageFormContent.setAttribute('aria-busy', 'false');
            initializeInternalModalForm(pageFormContent);
            const masterDataForm = pageFormContent.querySelector('form[data-master-data-form]');
            if (masterDataForm instanceof HTMLFormElement) {
                masterDataForm.dataset.modalFormUrl = cacheKey;
            }

            if (!pageFormDialog.open) {
                pageFormDialog.showModal();
            }
        } catch (error) {
            if (requestId !== activeFormRequest || !pageFormDialog.open) {
                return;
            }

            console.error('Unable to open the internal modal content.', error);
            pageFormContent.replaceChildren();
            pageFormContent.innerHTML = '<div class="internal-alert is-error" role="alert">Formulir tidak dapat dibuka. Tutup modal lalu coba kembali.</div>';
            pageFormContent.setAttribute('aria-busy', 'false');

            if (!pageFormDialog.open) {
                pageFormDialog.showModal();
            }
        }
    };

    window.addEventListener('internal:master-data-saved', (event) => {
        const url = event.detail?.url;
        if (typeof url === 'string') {
            preloadedPageForms.delete(url);
        }
    });

    document.querySelectorAll('[data-open-internal-form]').forEach((trigger) => {
        if (!(trigger instanceof HTMLAnchorElement || trigger instanceof HTMLButtonElement)) {
            return;
        }

        const preloadTrigger = () => {
            const url = new URL(trigger.dataset.modalUrl || (trigger instanceof HTMLAnchorElement ? trigger.href : ''), window.location.href);

            if (url.origin === window.location.origin) {
                const tabAuthContext = document.querySelector('meta[name="tab-auth-context"]')?.content;
                if (tabAuthContext) {
                    url.searchParams.set('context', tabAuthContext);
                }
                void loadPageForm(url).catch(() => undefined);
            }
        };

        trigger.addEventListener('pointerenter', preloadTrigger, { once: true });
        trigger.addEventListener('focus', preloadTrigger, { once: true });
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const trigger = event.target.closest('[data-open-internal-form]');
        if (!(trigger instanceof HTMLAnchorElement || trigger instanceof HTMLButtonElement)) {
            return;
        }

        if (event instanceof MouseEvent && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0)) {
            return;
        }

        const url = new URL(trigger.dataset.modalUrl || (trigger instanceof HTMLAnchorElement ? trigger.href : ''), window.location.href);
        if (url.origin !== window.location.origin) {
            return;
        }

        const inlineFormDialogId = trigger.dataset.inlineFormDialog;

        if (inlineFormDialogId) {
            const inlineFormDialog = document.getElementById(inlineFormDialogId);

            if (!(inlineFormDialog instanceof HTMLDialogElement)) {
                console.error(`Inline form dialog "${inlineFormDialogId}" was not found.`);

                return;
            }

            event.preventDefault();

            if (!inlineFormDialog.open) {
                inlineFormDialog.showModal();
            }

            return;
        }

        const tabAuthContext = document.querySelector('meta[name="tab-auth-context"]')?.content;
        if (tabAuthContext) {
            url.searchParams.set('context', tabAuthContext);
        }

        url.hash = '';
        event.preventDefault();
        const requestId = ++activeFormRequest;
        const loadingMessage = document.createElement('p');
        loadingMessage.className = 'internal-modal-loading';
        loadingMessage.setAttribute('role', 'status');
        loadingMessage.textContent = 'Memuat formulir…';
        pageFormContent.replaceChildren(loadingMessage);
        pageFormContent.setAttribute('aria-busy', 'true');
        pageFormTitle.textContent = trigger.dataset.modalTitle || trigger.textContent?.trim() || 'Kelola data';
        if (!pageFormDialog.open) {
            pageFormDialog.showModal();
        }
        void openPageForm(trigger, url, requestId);
    });

    const closePageFormDialog = () => {
        if (pageFormDialog.open) {
            pageFormDialog.close();
        }
    };

    pageFormDialog.querySelectorAll('[data-close-internal-form-modal]').forEach((button) => {
        button.addEventListener('click', closePageFormDialog);
    });

    pageFormDialog.addEventListener('close', () => {
        activeFormRequest += 1;
        if (activeTrigger instanceof HTMLAnchorElement || activeTrigger instanceof HTMLButtonElement) {
            const url = new URL(activeTrigger.dataset.modalUrl || (activeTrigger instanceof HTMLAnchorElement ? activeTrigger.href : ''), window.location.href);
            const tabAuthContext = document.querySelector('meta[name="tab-auth-context"]')?.content;
            if (tabAuthContext) {
                url.searchParams.set('context', tabAuthContext);
            }
        }
        pageFormContent.replaceChildren();
        pageFormContent.setAttribute('aria-busy', 'false');
        activeTrigger?.focus();
    });

    pageFormDialog.addEventListener('click', (event) => {
        if (event.target === pageFormDialog) {
            closePageFormDialog();
        }
    });

}

document.querySelectorAll('[data-open-vendor-form-on-load]').forEach((dialog) => {
    if (dialog instanceof HTMLDialogElement && !dialog.open) {
        dialog.showModal();
    }
});

if (confirmDialog instanceof HTMLDialogElement) {
    confirmDialog.querySelectorAll('[data-close-internal-confirm]').forEach((button) => {
        button.addEventListener('click', () => {
            pendingConfirmForm = null;
            pendingConfirmSubmitter = null;
            confirmDialog.close();
        });
    });

    confirmDialog.querySelector('[data-confirm-internal-action]')?.addEventListener('click', () => {
        if (!(pendingConfirmForm instanceof HTMLFormElement)) {
            confirmDialog.close();
            return;
        }

        const form = pendingConfirmForm;
        const submitter = pendingConfirmSubmitter;
        const isAsyncAction = form.dataset.asyncInternalAction === '1';

        if (!isAsyncAction) {
            pendingConfirmForm = null;
            pendingConfirmSubmitter = null;
            confirmDialog.close();
        }

        form.dataset.confirmBypass = '1';

        if (submitter instanceof HTMLElement) {
            form.requestSubmit(submitter);
        } else {
            form.requestSubmit();
        }
    });

    confirmDialog.addEventListener('click', (event) => {
        if (event.target === confirmDialog) {
            pendingConfirmForm = null;
            pendingConfirmSubmitter = null;
            confirmDialog.close();
        }
    });
}

function loadPublicPagePreview(dialog, reload = false) {
    const previewFrame = dialog.querySelector('[data-live-page-preview]');

    if (!(previewFrame instanceof HTMLIFrameElement)) {
        return;
    }

    const previewSource = previewFrame.dataset.previewSrc;

    if (previewSource && (reload || !previewFrame.hasAttribute('src'))) {
        previewFrame.src = previewSource;
    }
}

function isolatePublicPagePreview(previewFrame, target) {
    const previewDocument = previewFrame.contentDocument;
    const previewWindow = previewFrame.contentWindow;

    if (!previewDocument || !previewWindow || !previewDocument.body) {
        return;
    }

    let visibleTarget = target;

    while (visibleTarget && visibleTarget !== previewDocument.body) {
        visibleTarget.hidden = false;
        visibleTarget = visibleTarget.parentElement;
    }

    let current = target;

    while (current.parentElement && current !== previewDocument.body) {
        const parent = current.parentElement;

        [...parent.children].forEach((sibling) => {
            if (sibling !== current) {
                sibling.hidden = true;
            }
        });

        current = parent;
    }

    const targetParent = target.parentElement;

    if (targetParent && previewWindow.getComputedStyle(targetParent).display === 'grid') {
        targetParent.style.gridTemplateColumns = target.classList.contains('reading-card')
            ? 'minmax(0, 300px)'
            : 'minmax(0, min(100%, 760px))';
        targetParent.style.justifyContent = 'start';
    }

    previewDocument.body.style.margin = '0';
    previewWindow.scrollTo(0, 0);

    const targetBounds = target.getBoundingClientRect();
    let retainedAncestorPadding = 0;
    let ancestor = target.parentElement;

    while (ancestor && ancestor !== previewDocument.body) {
        retainedAncestorPadding += Number.parseFloat(previewWindow.getComputedStyle(ancestor).paddingBottom) || 0;
        ancestor = ancestor.parentElement;
    }

    const targetMarginBottom = Number.parseFloat(previewWindow.getComputedStyle(target).marginBottom) || 0;
    const previewHeight = Math.ceil(targetBounds.bottom + retainedAncestorPadding + targetMarginBottom + 24);

    previewFrame.style.height = `${Math.max(220, previewHeight)}px`;
}

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const openTrigger = event.target.closest('[data-open-dialog]');
    if (openTrigger instanceof HTMLButtonElement) {
        const dialog = document.getElementById(openTrigger.dataset.openDialog || '');

        if (dialog instanceof HTMLDialogElement && !dialog.open) {
            dialog.showModal();
            loadPublicPagePreview(dialog);
        }

        return;
    }

    const closeTrigger = event.target.closest('[data-close-dialog]');
    if (closeTrigger instanceof HTMLButtonElement) {
        const dialog = closeTrigger.closest('dialog');

        if (dialog instanceof HTMLDialogElement && dialog.open) {
            dialog.close();
        }

        return;
    }

    if (event.target instanceof HTMLDialogElement
        && event.target.classList.contains('internal-modal')) {
        event.target.close();
    }
});

document.querySelectorAll('[data-live-preview-form]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const previewFrame = form.querySelector('[data-live-page-preview]');
    const previewStatus = form.querySelector('[data-preview-status]');
    const previewTargets = new Map();
    let activePreviewSection = null;
    let previewIsReady = false;

    const updateStructuredPagePreview = () => {
        if (!(previewFrame instanceof HTMLIFrameElement) || !previewFrame.contentDocument) {
            return;
        }

        const previewDocument = previewFrame.contentDocument;
        const sectionKey = form.dataset.previewSection;
        const previewSection = [...previewDocument.querySelectorAll('[data-public-preview-section]')]
            .find((section) => section.dataset.publicPreviewSection.split(/\s+/u).includes(sectionKey));

        previewTargets.clear();
        activePreviewSection = previewSection || null;
        previewIsReady = false;

        if (!previewSection) {
            if (previewStatus instanceof HTMLElement) {
                previewStatus.textContent = 'Bagian frontend ini belum tersedia untuk pratinjau.';
            }

            return;
        }

        if (sectionKey === 'empty-state') {
            previewSection.hidden = false;
            const articleGrid = previewSection.parentElement?.querySelector('.education-article-grid');
            const articlePagination = previewSection.parentElement?.querySelector('.education-pagination');
            articleGrid?.style.setProperty('display', 'none');
            articlePagination?.style.setProperty('display', 'none');
        }

        let matchedFields = 0;
        const fields = [...form.querySelectorAll('[data-preview-input][data-preview-baseline]')];

        fields.forEach((input) => {
            const baseline = input.dataset.previewBaseline?.trim();
            const textTargets = [];

            if (baseline) {
                const walker = previewDocument.createTreeWalker(previewSection, NodeFilter.SHOW_TEXT);
                let textNode = walker.nextNode();

                while (textNode) {
                    if (textNode.nodeValue?.trim() === baseline) {
                        const originalText = textNode.nodeValue || '';
                        textTargets.push({
                            node: textNode,
                            prefix: originalText.match(/^\s*/u)?.[0] || '',
                            suffix: originalText.match(/\s*$/u)?.[0] || '',
                        });
                    }

                    textNode = walker.nextNode();
                }
            }

            previewTargets.set(input, textTargets);

            if (textTargets.length > 0) {
                matchedFields += 1;
            }

            updateStructuredFieldPreview(input);
        });

        isolatePublicPagePreview(previewFrame, previewSection);
        previewIsReady = true;

        if (previewStatus instanceof HTMLElement) {
            previewStatus.textContent = matchedFields === fields.length
                ? 'Pratinjau langsung · hanya bagian yang dipilih ditampilkan.'
                : `Pratinjau langsung · bagian ini menampilkan ${matchedFields} dari ${fields.length} teks yang dikelola.`;
        }
    };

    const updateStructuredFieldPreview = (input) => {
        const textTargets = previewTargets.get(input);

        textTargets?.forEach(({ node, prefix, suffix }) => {
            node.nodeValue = `${prefix}${input.value}${suffix}`;
        });

        if (input.dataset.previewAttribute && activePreviewSection) {
            activePreviewSection.setAttribute(input.dataset.previewAttribute, input.value);

            if (input.dataset.previewAttribute === 'data-draw-count') {
                const countLabel = activePreviewSection.querySelector('[data-draw-count-label]');

                if (countLabel) {
                    countLabel.textContent = input.value;
                }
            }

            if (input.dataset.previewAttribute === 'data-quiz-seconds-per-question') {
                activePreviewSection.querySelectorAll('[data-quiz-seconds-label], [data-quiz-timer]').forEach((label) => {
                    label.textContent = input.value;
                });
            }
        }

        if (previewIsReady
            && activePreviewSection
            && previewFrame instanceof HTMLIFrameElement) {
            isolatePublicPagePreview(previewFrame, activePreviewSection);
        }
    };

    form.querySelectorAll('[data-preview-input]').forEach((input) => {
        input.addEventListener('input', () => updateLivePagePreview(form, input));
        input.addEventListener('change', () => updateLivePagePreview(form, input));
    });

    if (previewFrame instanceof HTMLIFrameElement) {
        previewFrame.addEventListener('load', () => {
            if (form.hasAttribute('data-custom-content-form')) {
                updateCustomPagePreview(form);
            } else {
                updateStructuredPagePreview();
            }
        });
    }

    function updateLivePagePreview(previewForm, input) {
        if (!(previewFrame instanceof HTMLIFrameElement)) {
            return;
        }

        if (previewForm.hasAttribute('data-custom-content-form')) {
            updateCustomPagePreview(previewForm);
            return;
        }

        updateStructuredFieldPreview(input);
    }
});

const customContentDialog = document.querySelector('[data-custom-content-dialog]');
const customContentForm = customContentDialog?.querySelector('[data-custom-content-form]');

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)
        || !(customContentDialog instanceof HTMLDialogElement)
        || !(customContentForm instanceof HTMLFormElement)) {
        return;
    }

    const button = event.target.closest('[data-open-custom-dialog]');

    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

        const methodInput = customContentForm.querySelector('[data-custom-method]');
        const title = customContentDialog.querySelector('#custom-content-title');
        const isEditing = button.dataset.openCustomDialog === 'edit';

        customContentForm.reset();
        customContentForm.action = isEditing
            ? button.dataset.updateAction || customContentForm.action
            : button.dataset.storeAction || customContentForm.action;

        if (methodInput instanceof HTMLInputElement) {
            methodInput.disabled = !isEditing;
        }

        if (title instanceof HTMLElement) {
            title.textContent = isEditing ? 'Ubah blok' : 'Tambah blok';
        }

        customContentForm.dataset.previewSectionId = isEditing ? button.dataset.sectionId || '' : '';
        customContentForm.dataset.previewUpdateAction = isEditing ? button.dataset.updateAction || '' : '';

        const previewSectionIdInput = customContentForm.querySelector('[data-preview-section-id-input]');

        if (previewSectionIdInput instanceof HTMLInputElement) {
            previewSectionIdInput.value = customContentForm.dataset.previewSectionId;
        }

        if (isEditing) {
            const fields = {
                title: button.dataset.title || '',
                body: button.dataset.body || '',
                link_label: button.dataset.linkLabel || '',
                link_url: button.dataset.linkUrl || '',
                position: button.dataset.position || 'after',
                sort_order: button.dataset.sortOrder || '0',
            };

            Object.entries(fields).forEach(([name, value]) => {
                const field = customContentForm.elements.namedItem(name);

                if (field instanceof HTMLInputElement
                    || field instanceof HTMLSelectElement
                    || field instanceof HTMLTextAreaElement) {
                    field.value = value;
                }
            });

            const published = customContentForm.querySelector('input[name="is_published"]');

            if (published instanceof HTMLInputElement) {
                published.checked = button.dataset.isPublished === '1';
            }
        }

        if (!customContentDialog.open) {
            customContentDialog.showModal();
        }

        loadPublicPagePreview(customContentDialog, true);
});

function updateCustomPagePreview(form) {
    const previewFrame = form.querySelector('[data-live-page-preview]');

    if (!(previewFrame instanceof HTMLIFrameElement) || !previewFrame.contentDocument) {
        return;
    }

    const previewDocument = previewFrame.contentDocument;
    const position = form.querySelector('[name="position"]')?.value || 'after';
    let managedSection = [...previewDocument.querySelectorAll('[data-public-managed-position]')]
        .find((section) => section.dataset.publicManagedPosition === position);
    const previewStatus = form.querySelector('[data-preview-status]');

    if (!managedSection) {
        const main = previewDocument.querySelector('main');

        if (!main) {
            if (previewStatus instanceof HTMLElement) {
                previewStatus.textContent = 'Area blok tambahan belum tersedia untuk pratinjau.';
            }

            return;
        }

        managedSection = previewDocument.createElement('section');
        managedSection.className = 'public-managed-sections';
        managedSection.setAttribute('aria-label', 'Informasi tambahan');
        managedSection.dataset.publicManagedPosition = position;
        const gridContainer = previewDocument.createElement('div');
        gridContainer.className = 'container public-managed-sections-grid';
        managedSection.append(gridContainer);

        if (position === 'before' && main.firstElementChild) {
            main.insertBefore(managedSection, main.firstElementChild);
        } else {
            main.append(managedSection);
        }
    }

    const grid = managedSection.querySelector('.public-managed-sections-grid');

    if (!grid) {
        if (previewStatus instanceof HTMLElement) {
            previewStatus.textContent = 'Area blok tambahan belum tersedia untuk pratinjau.';
        }

        return;
    }

    const sectionId = form.dataset.previewSectionId;
    let previewCard = sectionId
        ? [...previewDocument.querySelectorAll('[data-public-managed-section]')]
            .find((section) => section.dataset.publicManagedSection === sectionId)
        : null;

    if (!previewCard) {
        previewCard = previewDocument.querySelector('[data-public-managed-preview-card]');
    }

    if (!previewCard) {
        previewCard = previewDocument.createElement('article');
        previewCard.className = 'public-managed-section';
        previewCard.dataset.publicManagedPreviewCard = 'true';
        const label = previewDocument.createElement('span');
        label.className = 'public-managed-section-label';
        const heading = previewDocument.createElement('h2');
        const body = previewDocument.createElement('p');
        const previewLink = previewDocument.createElement('a');
        previewLink.className = 'public-managed-section-link';
        previewCard.append(label, heading, body, previewLink);
    }

    if (sectionId) {
        previewCard.dataset.publicManagedSection = sectionId;
    }

    const label = previewCard.querySelector('.public-managed-section-label');
    const heading = previewCard.querySelector('h2');
    const body = previewCard.querySelector('p');
    let link = previewCard.querySelector('a');

    if (!label || !heading || !body) {
        return;
    }

    label.textContent = 'PRATINJAU INFORMASI';
    heading.textContent = form.querySelector('[name="title"]')?.value || '';
    body.textContent = form.querySelector('[name="body"]')?.value || '';

    if (!link || link.tagName !== 'A') {
        link = previewDocument.createElement('a');
        link.className = 'public-managed-section-link';
        previewCard.append(link);
    }

    const linkLabel = form.querySelector('[name="link_label"]')?.value.trim() || '';
    const linkUrl = form.querySelector('[name="link_url"]')?.value.trim() || '';
    let safeLinkUrl = null;

    if (linkLabel && linkUrl) {
        try {
            const parsedUrl = new URL(linkUrl, previewDocument.location.origin);

            if (parsedUrl.protocol === 'http:' || parsedUrl.protocol === 'https:') {
                safeLinkUrl = parsedUrl.href;
            }
        } catch (error) {
            if (!(error instanceof TypeError)) {
                throw error;
            }
        }
    }

    link.hidden = !safeLinkUrl;
    link.style.display = safeLinkUrl ? '' : 'none';

    if (safeLinkUrl) {
        link.href = safeLinkUrl;
        link.textContent = linkLabel;
    } else {
        link.removeAttribute('href');
        link.textContent = '';
    }

    managedSection.hidden = false;

    if (previewCard.parentElement !== grid) {
        const previousManagedSection = previewCard.parentElement?.closest('[data-public-managed-position]');
        grid.append(previewCard);

        const previousGrid = previousManagedSection?.querySelector('.public-managed-sections-grid');

        if (previousManagedSection && previousManagedSection !== managedSection && previousGrid?.childElementCount === 0) {
            previousManagedSection.remove();
        }
    }

    isolatePublicPagePreview(previewFrame, managedSection);

    if (previewStatus instanceof HTMLElement) {
        previewStatus.textContent = 'Pratinjau langsung · seluruh blok tambahan pada bagian ini ditampilkan.';
    }
}

function getEducationFormField(form, name) {
    const field = form.elements.namedItem(name);

    return field instanceof HTMLInputElement
        || field instanceof HTMLSelectElement
        || field instanceof HTMLTextAreaElement
        ? field
        : null;
}

function getEducationFormValue(form, name) {
    const field = getEducationFormField(form, name);

    return field instanceof HTMLInputElement
        || field instanceof HTMLSelectElement
        || field instanceof HTMLTextAreaElement
        ? field.value
        : '';
}

function setEducationPreviewText(root, selector, value, fallback = '') {
    const output = root.querySelector(selector);

    if (output instanceof HTMLElement) {
        output.textContent = value.trim() || fallback;
    }
}

function updatePublicContentEditor(form) {
    const typeField = getEducationFormField(form, 'type');
    const contentType = typeField?.value || 'article';
    const typeLabels = {
        article: 'Artikel dan informasi',
        digitalization: 'Kartu Digitalisasi & Edukasi',
        video: 'Video edukasi',
        education: 'Materi edukasi',
        classification: 'Klasifikasi limbah',
        glossary: 'Kamus istilah',
        guide: 'Panduan pengelolaan',
        regulation: 'Informasi regulasi',
    };
    const bodyOptionalTypes = ['video', 'education', 'classification', 'guide', 'glossary', 'regulation'];

    form.querySelectorAll('[data-content-field]').forEach((wrapper) => {
        const fieldName = wrapper.dataset.contentField || '';
        const availableFor = (wrapper.dataset.contentVisibleFor || '').split(/\s+/u).filter(Boolean);
        const isVisible = fieldName === 'body'
            ? contentType !== 'video'
            : availableFor.length === 0 || availableFor.includes(contentType);

        wrapper.hidden = !isVisible;
        wrapper.querySelectorAll('input, select, textarea').forEach((field) => {
            if (!(field instanceof HTMLInputElement
                || field instanceof HTMLSelectElement
                || field instanceof HTMLTextAreaElement)) {
                return;
            }

            field.disabled = !isVisible;
            field.required = isVisible && (
                (fieldName === 'body' && !bodyOptionalTypes.includes(contentType))
                || (fieldName === 'youtube_url' && ['video', 'regulation'].includes(contentType))
                || (fieldName === 'link_url' && contentType === 'digitalization')
            );
        });
    });

    const selectedTypeLabel = typeField instanceof HTMLSelectElement
        ? typeField.selectedOptions.item(0)?.textContent?.trim() || typeLabels[contentType]
        : typeLabels[contentType];
    const category = getEducationFormValue(form, 'category');
    const body = getEducationFormValue(form, 'body');
    const isPublished = form.querySelector('[data-content-preview-published]');
    const status = form.querySelector('[data-content-preview-status]');

    setEducationPreviewText(form, '[data-content-preview-type]', selectedTypeLabel || 'Konten publik');
    setEducationPreviewText(form, '[data-content-preview-category]', category, 'Kategori');
    setEducationPreviewText(form, '[data-content-preview-title]', getEducationFormValue(form, 'title'), 'Judul konten');
    setEducationPreviewText(form, '[data-content-preview-summary]', getEducationFormValue(form, 'summary'), 'Ringkasan konten akan tampil di sini.');

    const bodyOutput = form.querySelector('[data-content-preview-body]');

    if (bodyOutput instanceof HTMLElement) {
        bodyOutput.textContent = body;
        bodyOutput.hidden = contentType === 'video' || body.trim() === '';
    }

    const previewLink = form.querySelector('[data-content-preview-link]');
    const meta = form.querySelector('[data-content-preview-meta]');
    const linkValue = contentType === 'digitalization'
        ? getEducationFormValue(form, 'link_url')
        : contentType === 'regulation' || contentType === 'video'
            ? getEducationFormValue(form, 'youtube_url')
            : '';
    let safeUrl = '';

    if (linkValue.trim() !== '') {
        try {
            const parsedUrl = new URL(linkValue, window.location.origin);

            if (parsedUrl.protocol === 'http:' || parsedUrl.protocol === 'https:') {
                safeUrl = parsedUrl.href;
            }
        } catch (error) {
            if (!(error instanceof TypeError)) {
                throw error;
            }
        }
    }

    if (previewLink instanceof HTMLAnchorElement) {
        previewLink.hidden = safeUrl === '';

        if (safeUrl !== '') {
            previewLink.href = safeUrl;
            previewLink.textContent = contentType === 'video' ? 'Buka video' : 'Lihat tautan';
        } else {
            previewLink.removeAttribute('href');
        }
    }

    const duration = getEducationFormValue(form, 'duration').trim();

    if (meta instanceof HTMLElement) {
        meta.textContent = contentType === 'video' && duration !== '' ? `Durasi ${duration}` : '';
        meta.hidden = meta.textContent === '';
    }

    if (status instanceof HTMLElement && isPublished instanceof HTMLInputElement) {
        status.textContent = isPublished.checked ? 'Akan terbit' : 'Draft';
        status.classList.toggle('is-active', isPublished.checked);
        status.classList.toggle('is-inactive', !isPublished.checked);
    }

    updatePublicContentFrontendPreview(form, contentType);
}

function getPublicContentPreviewShape(contentType, category) {
    if (contentType === 'education') {
        return category === 'PRINSIP'
            ? 'education-principle'
            : category === '' || ['B3', 'NON-B3'].includes(category)
                ? 'education-basic'
                : 'education-extra';
    }

    if (contentType === 'classification') {
        return category === '' || category === 'KARAKTERISTIK'
            ? 'classification-hazard'
            : category === 'CONTOH INDUSTRI'
                ? 'classification-industry'
                : 'classification-extra';
    }

    return contentType;
}

function getPublicContentPreviewTarget(previewDocument, contentId) {
    if (contentId && contentId !== 'create') {
        const matchingContent = [...previewDocument.querySelectorAll('[data-public-content-id]')]
            .find((element) => element.dataset.publicContentId === contentId);

        if (matchingContent) {
            return matchingContent;
        }
    }

    return [...previewDocument.querySelectorAll('[data-preview-content-id]')]
        .find((element) => element.dataset.previewContentId === (contentId || 'create')) || null;
}

function createPublicContentPreviewCard(previewDocument, contentType, category) {
    let target;
    const shape = getPublicContentPreviewShape(contentType, category);

    if (contentType === 'digitalization') {
        target = previewDocument.createElement('article');
        target.className = 'reading-card is-revealed';
        const inner = previewDocument.createElement('div');
        inner.className = 'reading-card-inner';
        const front = previewDocument.createElement('a');
        front.className = 'reading-card-front';
        const category = previewDocument.createElement('span');
        category.className = 'reading-card-level';
        const title = previewDocument.createElement('strong');
        title.setAttribute('data-reading-title', '');
        const summary = previewDocument.createElement('span');
        summary.className = 'reading-card-description';
        const action = previewDocument.createElement('span');
        action.className = 'reading-card-action';
        front.append(category, title, summary, action);
        inner.append(front);
        target.append(inner);
    } else if (contentType === 'video') {
        target = previewDocument.createElement('article');
        target.className = 'education-video-card';
        const thumbnail = previewDocument.createElement('div');
        thumbnail.className = 'education-video-thumb';
        const placeholder = previewDocument.createElement('span');
        placeholder.className = 'video-thumb-placeholder pixel-play-icon';
        placeholder.setAttribute('aria-hidden', 'true');
        thumbnail.append(placeholder);
        const copy = previewDocument.createElement('div');
        copy.className = 'education-video-copy';
        const category = previewDocument.createElement('span');
        category.className = 'category-pill pill-green';
        const title = previewDocument.createElement('h2');
        const summary = previewDocument.createElement('p');
        copy.append(category, title, summary);
        target.append(thumbnail, copy);
    } else if (contentType === 'glossary') {
        target = previewDocument.createElement('div');
        target.setAttribute('data-public-glossary-term', '');
        target.append(previewDocument.createElement('dt'), previewDocument.createElement('dd'));
    } else if (contentType === 'article') {
        target = previewDocument.createElement('article');
        target.className = 'education-article-card';
        const copy = previewDocument.createElement('div');
        copy.className = 'education-article-copy';
        const metadata = previewDocument.createElement('div');
        metadata.className = 'education-article-meta';
        const category = previewDocument.createElement('span');
        category.className = 'category-pill pill-green';
        const date = previewDocument.createElement('time');
        date.textContent = 'Tanggal publikasi belum dicantumkan';
        metadata.append(category, date);
        const heading = previewDocument.createElement('h2');
        const title = previewDocument.createElement('a');
        title.href = '#';
        heading.append(title);
        const summary = previewDocument.createElement('p');
        copy.append(metadata, heading, summary);
        target.append(copy);
    } else if (contentType === 'guide') {
        target = previewDocument.createElement('li');
        const step = previewDocument.createElement('span');
        const copy = previewDocument.createElement('div');
        copy.append(previewDocument.createElement('h2'), previewDocument.createElement('p'));
        target.append(step, copy);
    } else if (shape === 'education-principle') {
        target = previewDocument.createElement('article');
        const number = previewDocument.createElement('span');
        number.textContent = '01';
        const copy = previewDocument.createElement('div');
        copy.append(previewDocument.createElement('h3'), previewDocument.createElement('p'));
        target.append(number, copy);
    } else if (shape === 'classification-hazard') {
        target = previewDocument.createElement('article');
        target.className = 'hazard-card';
        const mark = previewDocument.createElement('span');
        mark.className = 'hazard-mark';
        mark.setAttribute('aria-hidden', 'true');
        mark.textContent = '!';
        const badge = previewDocument.createElement('span');
        badge.className = 'category-pill pill-amber';
        target.append(mark, badge, previewDocument.createElement('h3'), previewDocument.createElement('p'));
    } else {
        target = previewDocument.createElement('article');
        target.className = 'education-card';

        if (contentType === 'regulation') {
            target.classList.add('regulation-card');
            const badge = previewDocument.createElement('span');
            badge.className = 'category-pill pill-green';
            const subtitle = previewDocument.createElement('p');
            subtitle.className = 'regulation-subtitle';
            target.append(badge, previewDocument.createElement('h2'), subtitle, previewDocument.createElement('p'));
            const source = previewDocument.createElement('a');
            source.className = 'button button-primary';
            source.textContent = 'Buka sumber resmi';
            target.append(source);
        } else {
            const badge = previewDocument.createElement('span');
            badge.className = 'category-pill pill-green';
            const title = previewDocument.createElement('h3');
            const summary = previewDocument.createElement('p');
            target.append(badge, title, summary);

            if (contentType === 'education' || contentType === 'classification') {
                const body = previewDocument.createElement('div');
                body.className = 'public-content-body';
                target.append(body);
            }

            if (contentType === 'education' && shape === 'education-basic') {
                const link = previewDocument.createElement('a');
                link.className = 'link-arrow';
                target.append(link);
            }
        }
    }

    target.dataset.previewShape = shape;

    return target;
}

function getPublicContentPreviewContainer(previewDocument, contentType, category) {
    const shape = getPublicContentPreviewShape(contentType, category);
    const selectors = {
        digitalization: '[data-public-content-list="digitalization"]',
        'education-basic': '[data-public-content-list="education"]',
        'education-principle': '.education-principles',
        'education-extra': '[data-public-content-list="education-extra"]',
        'classification-hazard': '[data-public-content-list="classification-hazards"]',
        'classification-industry': '[data-public-content-list="classification-industry"]',
        'classification-extra': '[data-public-content-list="classification-extra"]',
        video: '[data-public-content-list="video"]',
        guide: '[data-public-content-list="guide"]',
        glossary: '[data-public-content-list="glossary"]',
        regulation: '[data-public-content-list="regulation"]',
        article: '.education-article-grid',
    };
    const existing = previewDocument.querySelector(selectors[shape] || selectors[contentType] || '.education-card-grid');

    if (existing) {
        existing.hidden = false;
        const emptyState = existing.querySelector('[data-public-content-empty]');

        if (emptyState) {
            emptyState.hidden = true;
        }

        if (contentType === 'video') {
            const videoEmptyState = previewDocument.querySelector('[data-video-empty]');

            if (videoEmptyState) {
                videoEmptyState.hidden = true;
            }
        }

        return existing;
    }

    const main = previewDocument.querySelector('main');

    if (!main) {
        return null;
    }

    const section = previewDocument.createElement('section');
    section.className = 'section';
    const container = previewDocument.createElement('div');
    container.className = 'container';
    const grid = previewDocument.createElement(contentType === 'guide' ? 'ol' : contentType === 'glossary' ? 'dl' : 'div');
    const listNames = {
        digitalization: 'digitalization',
        'education-basic': 'education',
        'education-extra': 'education-extra',
        'classification-hazard': 'classification-hazards',
        'classification-industry': 'classification-industry',
        'classification-extra': 'classification-extra',
        video: 'video',
        guide: 'guide',
        glossary: 'glossary',
        regulation: 'regulation',
    };
    const listName = listNames[shape] || contentType;
    grid.dataset.publicContentList = listName;

    if (contentType === 'guide') {
        grid.className = 'management-timeline';
    } else if (shape === 'education-principle') {
        grid.className = 'education-principles';
    } else {
        grid.className = contentType === 'digitalization'
            ? 'digital-hub-grid reading-card-grid'
            : contentType === 'video'
            ? 'education-video-grid'
            : shape === 'classification-hazard'
                ? 'hazard-grid'
                : contentType === 'glossary'
                ? 'public-glossary-list'
                : contentType === 'article'
                    ? 'education-article-grid'
                    : 'education-card-grid';
    }
    container.append(grid);
    section.append(container);
    main.append(section);

    return grid;
}

function orderPublicContentPreviewItems(container, sortOrder) {
    const orderableItems = [...container.children]
        .filter((element) => element.matches('[data-public-content-id], [data-preview-content-id]'));

    orderableItems.forEach((element) => {
        const savedOrder = Number.parseInt(element.dataset.publicContentSortOrder || '', 10);
        const previewOrder = Number.parseInt(element.dataset.previewSortOrder || '', 10);

        element.dataset.previewSortOrder = Number.isFinite(previewOrder)
            ? String(previewOrder)
            : Number.isFinite(savedOrder)
                ? String(savedOrder)
                : '65535';
    });

    const requestedOrder = Number.parseInt(sortOrder, 10);

    if (Number.isFinite(requestedOrder)) {
        const previewTarget = orderableItems.find((element) => element.hasAttribute('data-preview-content-id')
            || element.dataset.previewShape);

        if (previewTarget) {
            previewTarget.dataset.previewSortOrder = String(requestedOrder);
        }
    }

    orderableItems
        .sort((left, right) => Number(left.dataset.previewSortOrder) - Number(right.dataset.previewSortOrder))
        .forEach((element) => container.append(element));
}

function getPublicContentPreviewScope(previewDocument, contentType, container) {
    if (contentType === 'digitalization') {
        return previewDocument.querySelector('[data-public-preview-section="deck"]') || container;
    }

    return container;
}

function revealPublicContentPreviewCollection(container) {
    container.hidden = false;

    container.querySelectorAll('[data-public-content-id], [data-preview-content-id]').forEach((item) => {
        item.hidden = false;

        const front = item.querySelector('.reading-card-front');

        if (!(front instanceof HTMLAnchorElement)) {
            return;
        }

        item.classList.remove('is-unselected');
        item.classList.add('is-revealed');
        front.hidden = false;
        front.setAttribute('aria-hidden', 'false');
        front.tabIndex = -1;
        item.querySelector('.reading-card-back')?.setAttribute('aria-hidden', 'true');
    });
}

function isPreviewElement(element) {
    return element?.nodeType === 1;
}

function updatePublicContentFrontendPreview(form, contentType) {
    const dialog = form.closest('dialog');
    const previewFrame = form.querySelector('[data-education-live-frame]');
    const previewStatus = form.querySelector('[data-education-preview-status]');

    if (!(dialog instanceof HTMLDialogElement)
        || !dialog.open
        || !(previewFrame instanceof HTMLIFrameElement)) {
        return;
    }

    const previewRoutes = {
        digitalization: form.dataset.previewSrcDigitalization,
        education: form.dataset.previewSrcEducation,
        classification: form.dataset.previewSrcClassification,
        video: form.dataset.previewSrcVideo,
        guide: form.dataset.previewSrcGuide,
        glossary: form.dataset.previewSrcGlossary,
        regulation: form.dataset.previewSrcRegulation,
        article: form.dataset.previewSrcArticle,
    };
    const previewRoute = previewRoutes[contentType] || previewRoutes.article;

    if (previewRoute && previewFrame.dataset.previewSource !== previewRoute) {
        previewFrame.dataset.previewSource = previewRoute;
        previewFrame.src = previewRoute;

        if (previewStatus instanceof HTMLElement) {
            previewStatus.textContent = 'Memuat komponen halaman publik…';
        }

        return;
    }

    const previewDocument = previewFrame.contentDocument;

    if (!previewDocument || !previewDocument.body) {
        if (previewStatus instanceof HTMLElement) {
            previewStatus.textContent = 'Memuat komponen halaman publik…';
        }

        return;
    }

    const contentId = getEducationFormValue(form, '_modal_id');
    const categoryValue = getEducationFormValue(form, 'category').trim();
    const shape = getPublicContentPreviewShape(contentType, categoryValue);
    const container = getPublicContentPreviewContainer(previewDocument, contentType, categoryValue);
    let target = getPublicContentPreviewTarget(previewDocument, contentId);

    if (target && target.dataset.previewShape !== shape) {
        const replacement = createPublicContentPreviewCard(previewDocument, contentType, categoryValue);

        if (target.dataset.publicContentId) {
            replacement.dataset.publicContentId = target.dataset.publicContentId;
        } else {
            replacement.dataset.previewContentId = contentId || 'create';
        }

        target.replaceWith(replacement);
        target = replacement;
    }

    if (!target && container) {
        target = createPublicContentPreviewCard(previewDocument, contentType, categoryValue);
        target.dataset.previewContentId = contentId || 'create';
        container.append(target);
    }

    if (!target) {
        if (previewStatus instanceof HTMLElement) {
            previewStatus.textContent = 'Komponen publik belum tersedia untuk ditampilkan.';
        }
        return;
    }

    if (container && target.parentElement !== container) {
        container.append(target);
    }

    const value = (name, fallback = '') => getEducationFormValue(form, name).trim() || fallback;
    target.dataset.previewSortOrder = getEducationFormValue(form, 'sort_order').trim();
    const categorySelector = contentType === 'digitalization'
        ? '.reading-card-level'
        : contentType === 'video'
            ? '.education-video-copy .category-pill'
            : contentType === 'article'
                ? '.education-article-meta .category-pill'
                : contentType === 'guide'
                    ? ':scope > span'
                : '.category-pill';
    const category = target.querySelector(categorySelector);

    if (isPreviewElement(category)) {
        category.textContent = value('category', 'Kategori');
    }

    if (contentType === 'digitalization') {
        const front = target.querySelector('.reading-card-front');
        const action = target.querySelector('.reading-card-action');
        const marker = action?.querySelector('b');

        const title = target.querySelector('[data-reading-title]');
        const summary = target.querySelector('.reading-card-description');

        if (isPreviewElement(title)) {
            title.textContent = value('title', 'Judul konten');
        }

        if (isPreviewElement(summary)) {
            summary.textContent = value('summary', 'Ringkasan konten akan tampil di sini.');
        }

        if (isPreviewElement(action)) {
            const actionLabel = previewDocument.createTextNode(`${value('body', 'Buka materi')} `);
            action.replaceChildren(actionLabel);

            if (marker) {
                action.append(marker);
            }
        }

        if (front?.tagName === 'A') {
            const targetUrl = value('link_url', '#');
            front.href = targetUrl;
            front.removeAttribute('hidden');
            front.removeAttribute('tabindex');
            front.setAttribute('aria-hidden', 'false');
            target.classList.add('is-revealed');
        }
    } else if (contentType === 'video') {
        const title = target.querySelector('.education-video-copy h2');
        const summary = target.querySelector('.education-video-copy > p');

        if (isPreviewElement(title)) {
            title.textContent = value('title', 'Judul video');
        }

        if (isPreviewElement(summary)) {
            summary.textContent = value('summary', 'Ringkasan video akan tampil di sini.');
        }

        target.querySelector('.video-duration')?.remove();
        const duration = value('duration');

        if (duration !== '') {
            const durationLabel = previewDocument.createElement('span');
            durationLabel.className = 'video-duration';
            durationLabel.textContent = duration;
            target.querySelector('.education-video-thumb')?.append(durationLabel);
        }

        target.querySelector('.education-video-thumb img')?.remove();
        const thumbnailUrl = value('thumbnail_url');

        if (thumbnailUrl.startsWith('https://')) {
            const image = previewDocument.createElement('img');
            image.src = thumbnailUrl;
            image.alt = '';
            image.referrerPolicy = 'no-referrer';
            target.querySelector('.education-video-thumb')?.prepend(image);
        }

        target.querySelectorAll('button[data-play-video]').forEach((button) => {
            button.setAttribute('disabled', '');
        });
    } else if (contentType === 'guide') {
        const step = target.querySelector(':scope > span');
        const title = target.querySelector('h2');
        const summary = target.querySelector('p');

        if (isPreviewElement(step)) {
            step.textContent = value('category', '01');
        }

        if (isPreviewElement(title)) {
            title.textContent = value('title', 'Judul tahapan');
        }

        if (isPreviewElement(summary)) {
            summary.textContent = value('summary', 'Ringkasan tahapan akan tampil di sini.');
        }
    } else if (contentType === 'glossary') {
        const term = target.querySelector('dt');
        const definition = target.querySelector('dd');

        if (isPreviewElement(term)) {
            term.textContent = value('title', 'Istilah');
        }

        if (isPreviewElement(definition)) {
            definition.textContent = [value('summary'), value('body')].filter(Boolean).join(' ')
                || 'Definisi istilah akan tampil di sini.';
        }
    } else if (contentType === 'article') {
        const title = target.querySelector('.education-article-copy h2 a');
        const summary = target.querySelector('.education-article-copy > p');

        if (isPreviewElement(title)) {
            title.textContent = value('title', 'Judul artikel');
        }

        if (isPreviewElement(summary)) {
            summary.textContent = value('summary', 'Ringkasan artikel akan tampil di sini.');
        }

        target.querySelector('.education-article-image img')?.remove();
        const thumbnailUrl = value('thumbnail_url');

        if (thumbnailUrl.startsWith('https://')) {
            let imageContainer = target.querySelector('.education-article-image');

            if (!imageContainer) {
                imageContainer = previewDocument.createElement('div');
                imageContainer.className = 'education-article-image';
                target.prepend(imageContainer);
            }

            const image = previewDocument.createElement('img');
            image.src = thumbnailUrl;
            image.alt = '';
            image.referrerPolicy = 'no-referrer';
            imageContainer.append(image);
        }
    } else if (contentType === 'regulation') {
        const title = target.querySelector('h2');
        const summary = target.querySelector('.regulation-subtitle');
        const body = target.querySelector(':scope > p:not(.regulation-subtitle)');
        const source = target.querySelector('a.button');
        const sourceUrl = value('youtube_url');

        if (isPreviewElement(title)) {
            title.textContent = value('title', 'Judul regulasi');
        }

        if (isPreviewElement(summary)) {
            summary.textContent = value('summary', 'Ringkasan regulasi akan tampil di sini.');
        }

        if (isPreviewElement(body)) {
            body.textContent = value('body');
            body.hidden = body.textContent === '';
        }

        if (source instanceof HTMLAnchorElement) {
            source.hidden = !sourceUrl.startsWith('https://');

            if (!source.hidden) {
                source.href = sourceUrl;
                source.target = '_blank';
                source.rel = 'noopener noreferrer';
            }
        }
    } else {
        const isPrinciple = shape === 'education-principle';
        const title = target.querySelector('h3');
        const summary = target.querySelector(isPrinciple ? 'div > p' : ':scope > p:not(.public-content-body)');

        if (isPreviewElement(title)) {
            title.textContent = value('title', 'Judul konten');
        }

        if (isPreviewElement(summary)) {
            summary.textContent = value('summary', 'Ringkasan konten akan tampil di sini.');
        }

        if (!isPrinciple && !(contentType === 'classification' && shape === 'classification-hazard')) {
            let body = target.querySelector('.public-content-body');

            if (!isPreviewElement(body)) {
                body = previewDocument.createElement('div');
                body.className = 'public-content-body';
                target.append(body);
            }

            body.textContent = value('body');
            body.hidden = body.textContent === '';
        }

        if (contentType === 'education' && shape === 'education-basic') {
            const source = target.querySelector('a.link-arrow');
            const sourceUrl = value('link_url');

            if (source instanceof HTMLAnchorElement) {
                source.textContent = value('body', 'Pelajari lebih lanjut');
                source.hidden = sourceUrl === '';

                if (!source.hidden) {
                    source.href = sourceUrl;
                }
            }
        }
    }

    if (container) {
        orderPublicContentPreviewItems(container, getEducationFormValue(form, 'sort_order'));
        revealPublicContentPreviewCollection(container);
    }

    const previewScope = getPublicContentPreviewScope(previewDocument, contentType, container || target);

    if (contentType === 'digitalization' && container) {
        const cardCount = container.querySelectorAll('[data-public-content-id], [data-preview-content-id]').length;
        const deckCount = previewScope.querySelector('.digital-map-coordinates');

        if (deckCount) {
            deckCount.textContent = `WASTERA DECK — ${String(cardCount).padStart(2, '0')}`;
        }
    }

    isolatePublicPagePreview(previewFrame, previewScope);

    if (previewStatus instanceof HTMLElement) {
        previewStatus.textContent = contentType === 'digitalization'
            ? 'Pratinjau langsung · seluruh bagian Tarik Kartu Belajar ditampilkan.'
            : 'Pratinjau langsung · koleksi konten yang sedang dikelola ditampilkan.';
    }
}

const publicContentDialog = document.querySelector('[data-public-content-dialog]');
const publicContentForm = publicContentDialog?.querySelector('[data-public-content-form]');

if (publicContentDialog instanceof HTMLDialogElement && publicContentForm instanceof HTMLFormElement) {
    const methodField = publicContentForm.querySelector('[data-public-content-method]');
    const modalIdField = publicContentForm.querySelector('[data-public-content-modal-id]');
    const modalTitle = publicContentDialog.querySelector('[data-public-content-modal-title]');

    publicContentForm.addEventListener('input', () => updatePublicContentEditor(publicContentForm));
    publicContentForm.addEventListener('change', () => updatePublicContentEditor(publicContentForm));
    publicContentForm.querySelector('[data-education-live-frame]')?.addEventListener('load', () => {
        updatePublicContentEditor(publicContentForm);
    });
    updatePublicContentEditor(publicContentForm);

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const button = event.target.closest('[data-open-public-content-modal]');

        if (!(button instanceof HTMLButtonElement)) {
            return;
        }

            const isEditing = button.dataset.openPublicContentModal === 'edit';
            const fields = {
                type: button.dataset.contentType || 'article',
                title: button.dataset.title || '',
                slug: button.dataset.slug || '',
                category: button.dataset.category || '',
                summary: button.dataset.summary || '',
                body: button.dataset.body || '',
                youtube_url: button.dataset.youtubeUrl || '',
                link_url: button.dataset.linkUrl || '',
                thumbnail_url: button.dataset.thumbnailUrl || '',
                duration: button.dataset.duration || '',
                sort_order: button.dataset.sortOrder || button.dataset.nextSortOrder || '',
                published_at: button.dataset.publishedAt || '',
            };

            publicContentForm.reset();
            publicContentForm.action = isEditing
                ? button.dataset.updateAction || publicContentForm.action
                : button.dataset.storeAction || publicContentForm.dataset.storeAction || publicContentForm.action;

            if (methodField instanceof HTMLInputElement) {
                methodField.disabled = !isEditing;
            }

            if (modalIdField instanceof HTMLInputElement) {
                modalIdField.value = isEditing ? button.dataset.contentId || '' : 'create';
            }

            if (modalTitle instanceof HTMLElement) {
                modalTitle.textContent = isEditing ? 'Edit konten' : 'Tambah konten';
            }

            Object.entries(fields).forEach(([name, value]) => {
                const field = getEducationFormField(publicContentForm, name);

                if (field) {
                    field.value = value;
                }
            });

            const published = publicContentForm.querySelector('[data-content-preview-published]');

            if (published instanceof HTMLInputElement) {
                published.checked = isEditing && button.dataset.isPublished === '1';
            }

            if (!publicContentDialog.open) {
                publicContentDialog.showModal();
            }

            updatePublicContentEditor(publicContentForm);
    });

    if (publicContentDialog.hasAttribute('data-open-education-modal-on-load')) {
        publicContentDialog.showModal();
        updatePublicContentEditor(publicContentForm);
    }
}

function updateQuizEditor(form) {
    const previewFrame = form.querySelector('[data-quiz-live-frame]');
    const dialog = form.closest('dialog');

    if (!(previewFrame instanceof HTMLIFrameElement) || !(dialog instanceof HTMLDialogElement) || !dialog.open) {
        return;
    }

    if (!previewFrame.hasAttribute('src')) {
        previewFrame.src = previewFrame.dataset.previewSrc || '';

        const status = form.querySelector('[data-quiz-preview-status]');

        if (status instanceof HTMLElement) {
            status.textContent = 'Memuat komponen soal publik…';
        }

        return;
    }

    const previewDocument = previewFrame.contentDocument;

    if (!previewDocument) {
        return;
    }

    const arena = previewDocument.querySelector('[data-quiz-arena]');

    if (!arena) {
        return;
    }

    const questionId = getEducationFormValue(form, '_modal_id');
    let question = questionId && questionId !== 'create'
        ? [...previewDocument.querySelectorAll('[data-public-quiz-question-id]')]
            .find((item) => item.dataset.publicQuizQuestionId === questionId)
        : null;

    if (!question) {
        let quizForm = arena.querySelector('.pixel-quiz-form');

        if (!quizForm || quizForm.tagName !== 'FORM') {
            quizForm = previewDocument.createElement('form');
            quizForm.className = 'pixel-quiz-form';
            arena.append(quizForm);
        }

        question = quizForm.querySelector('[data-preview-question]');

        if (!question) {
            question = previewDocument.createElement('fieldset');
            question.className = 'quiz-question';
            question.dataset.previewQuestion = '';
            const legend = previewDocument.createElement('legend');
            const number = previewDocument.createElement('span');
            number.textContent = '01';
            legend.append(number, previewDocument.createTextNode(''));
            question.append(legend);

            ['a', 'b', 'c'].forEach((option) => {
                const label = previewDocument.createElement('label');
                label.dataset.option = option.toUpperCase();
                const input = previewDocument.createElement('input');
                input.type = 'radio';
                input.name = 'preview-question';
                input.value = option;
                const text = previewDocument.createElement('span');
                text.textContent = `Pilihan ${option.toUpperCase()}`;
                label.append(input, text);
                question.append(label);
            });

            quizForm.append(question);
        }
    }

    const gamePanel = arena.querySelector('[data-quiz-game]');
    const startPanel = arena.querySelector('[data-quiz-start]');
    const resultPanel = arena.querySelector('[data-quiz-result]');
    const quizForm = arena.querySelector('.pixel-quiz-form');
    const questions = quizForm ? [...quizForm.querySelectorAll('.quiz-question')] : [];
    const selectedQuestionIndex = Math.max(0, questions.indexOf(question));
    const totalQuestions = Math.max(questions.length, 1);
    const seconds = Number.parseInt(arena.dataset.quizSecondsPerQuestion || '20', 10);

    startPanel && (startPanel.hidden = true);
    gamePanel && (gamePanel.hidden = false);
    resultPanel && (resultPanel.hidden = true);
    questions.forEach((item) => {
        item.hidden = false;
    });

    const legend = question.querySelector('legend');
    const number = legend?.querySelector('span');
    const correctOption = getEducationFormValue(form, 'correct_option').trim() || 'a';
    const explanation = getEducationFormValue(form, 'explanation').trim();

    if (legend) {
        legend.replaceChildren(
            ...(number ? [number, previewDocument.createTextNode(' ')] : []),
            previewDocument.createTextNode(getEducationFormValue(form, 'question').trim() || 'Pertanyaan akan tampil di sini.'),
        );
    }

    question.dataset.correct = correctOption;
    question.dataset.explanation = explanation;

    ['a', 'b', 'c'].forEach((option) => {
        const label = question.querySelector(`[data-option="${option.toUpperCase()}"]`);
        const answerText = label?.querySelector('span');

        if (isPreviewElement(answerText)) {
            answerText.textContent = getEducationFormValue(form, `option_${option}`).trim() || `Pilihan ${option.toUpperCase()}`;
        }
    });

    if (number) {
        number.textContent = String(selectedQuestionIndex + 1).padStart(2, '0');
    }

    const progressLabel = arena.querySelector('[data-quiz-progress-label]');
    const progress = arena.querySelector('[data-quiz-progress]');
    const timer = arena.querySelector('[data-quiz-timer]');

    if (progressLabel) {
        progressLabel.textContent = `SOAL ${selectedQuestionIndex + 1} DARI ${totalQuestions}`;
    }

    if (progress) {
        progress.setAttribute('aria-valuemax', String(totalQuestions));
        progress.setAttribute('aria-valuenow', String(selectedQuestionIndex));
    }

    if (timer) {
        timer.textContent = String(Number.isFinite(seconds) ? seconds : 20).padStart(2, '0');
    }

    isolatePublicPagePreview(previewFrame, arena);

    const status = form.querySelector('[data-quiz-preview-status]');

    if (status instanceof HTMLElement) {
        status.textContent = 'Pratinjau langsung · seluruh soal kuis ditampilkan.';
    }
}

const quizDialog = document.querySelector('[data-quiz-dialog]');
const quizForm = quizDialog?.querySelector('[data-quiz-form]');

if (quizDialog instanceof HTMLDialogElement && quizForm instanceof HTMLFormElement) {
    const methodField = quizForm.querySelector('[data-quiz-method]');
    const modalIdField = quizForm.querySelector('[data-quiz-modal-id]');
    const modalTitle = quizDialog.querySelector('[data-quiz-modal-title]');

    quizForm.addEventListener('input', () => updateQuizEditor(quizForm));
    quizForm.addEventListener('change', () => updateQuizEditor(quizForm));
    quizForm.querySelector('[data-quiz-live-frame]')?.addEventListener('load', () => {
        updateQuizEditor(quizForm);
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const button = event.target.closest('[data-open-quiz-modal]');

        if (!(button instanceof HTMLButtonElement)) {
            return;
        }

            const isEditing = button.dataset.openQuizModal === 'edit';
            const fields = {
                question: button.dataset.question || '',
                option_a: button.dataset.optionA || '',
                option_b: button.dataset.optionB || '',
                option_c: button.dataset.optionC || '',
                correct_option: button.dataset.correctOption || 'a',
                explanation: button.dataset.explanation || '',
                sort_order: button.dataset.sortOrder || button.dataset.nextSortOrder || quizForm.dataset.nextSortOrder || '0',
            };

            quizForm.reset();
            quizForm.action = isEditing
                ? button.dataset.updateAction || quizForm.action
                : button.dataset.storeAction || quizForm.dataset.storeAction || quizForm.action;

            if (methodField instanceof HTMLInputElement) {
                methodField.disabled = !isEditing;
            }

            if (modalIdField instanceof HTMLInputElement) {
                modalIdField.value = isEditing ? button.dataset.questionId || '' : 'create';
            }

            if (modalTitle instanceof HTMLElement) {
                modalTitle.textContent = isEditing ? 'Edit soal' : 'Tambah soal';
            }

            Object.entries(fields).forEach(([name, value]) => {
                const field = getEducationFormField(quizForm, name);

                if (field) {
                    field.value = value;
                }
            });

            const published = quizForm.querySelector('[data-quiz-preview-published]');

            if (published instanceof HTMLInputElement) {
                published.checked = isEditing ? button.dataset.isPublished === '1' : true;
            }

            if (!quizDialog.open) {
                quizDialog.showModal();
            }

            updateQuizEditor(quizForm);
    });

    if (quizDialog.hasAttribute('data-open-education-modal-on-load')) {
        quizDialog.showModal();
        updateQuizEditor(quizForm);
    }
}

const simulatorDialog = document.querySelector('[data-simulator-dialog]');
const simulatorForm = simulatorDialog?.querySelector('[data-simulator-form]');

if (simulatorDialog instanceof HTMLDialogElement && simulatorForm instanceof HTMLFormElement) {
    const previewFrame = simulatorForm.querySelector('[data-simulator-live-frame]');
    const previewStatus = simulatorForm.querySelector('[data-simulator-preview-status]');

    const updateSimulatorPreview = (field = simulatorForm.dataset.previewCurrentField || 'page_heading') => {
        const selectedField = getEducationFormField(simulatorForm, field);

        if (!(previewFrame instanceof HTMLIFrameElement) || !selectedField) {
            return;
        }

        simulatorForm.dataset.previewCurrentField = field;

        if (!simulatorDialog.open) {
            return;
        }

        if (!previewFrame.hasAttribute('src')) {
            previewFrame.src = simulatorForm.dataset.previewSrc || '';

            if (previewStatus instanceof HTMLElement) {
                previewStatus.textContent = 'Memuat halaman simulasi publik…';
            }

            return;
        }

        const previewDocument = previewFrame.contentDocument;
        const target = previewDocument?.querySelector(`[data-tonnage-preview="${field}"]`);

        if (!previewDocument || !target) {
            if (previewStatus instanceof HTMLElement) {
                previewStatus.textContent = 'Elemen publik ini belum tersedia untuk pratinjau.';
            }

            return;
        }

        const value = selectedField.value;

        if (field === 'disclaimer') {
            const text = target.querySelector('span');

            if (text) {
                text.textContent = value;
            }
        } else if (field === 'submit_label') {
            target.textContent = value;
        } else {
            target.textContent = value;
        }

        isolatePublicPagePreview(previewFrame, previewDocument.querySelector('main') || target);

        if (previewStatus instanceof HTMLElement) {
            previewStatus.textContent = 'Pratinjau langsung · seluruh halaman simulasi tonase ditampilkan.';
        }
    };

    simulatorForm.addEventListener('input', (event) => {
        const field = event.target;

        if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
            updateSimulatorPreview(field.name);
        }
    });
    simulatorForm.addEventListener('focusin', (event) => {
        const field = event.target;

        if (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) {
            updateSimulatorPreview(field.name);
        }
    });
    simulatorForm.querySelector('[data-simulator-live-frame]')?.addEventListener('load', () => {
        updateSimulatorPreview();
    });
    if (simulatorDialog.hasAttribute('data-open-education-modal-on-load')) {
        simulatorDialog.showModal();
        updateSimulatorPreview();
    }

    document.querySelectorAll('[data-open-simulator-dialog]').forEach((button) => {
        if (button instanceof HTMLButtonElement) {
            button.addEventListener('click', () => {
                if (!simulatorDialog.open) {
                    simulatorDialog.showModal();
                }

                updateSimulatorPreview();
            });
        }
    });
}

const deleteContentDialog = document.querySelector('[data-delete-content-dialog]');
const deleteContentForm = deleteContentDialog?.querySelector('[data-delete-content-form]');
const deleteContentTitle = deleteContentDialog?.querySelector('[data-delete-title]');

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)
        || !(deleteContentDialog instanceof HTMLDialogElement)
        || !(deleteContentForm instanceof HTMLFormElement)) {
        return;
    }

    const button = event.target.closest('[data-open-delete-dialog]');

    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    deleteContentForm.action = button.dataset.deleteAction || '';

    if (deleteContentTitle instanceof HTMLElement) {
        deleteContentTitle.textContent = button.dataset.deleteTitle || 'Konfirmasi perubahan';
    }

    if (!deleteContentDialog.open) {
        deleteContentDialog.showModal();
    }
});

document.querySelectorAll('[data-open-on-load]').forEach((dialog) => {
    if (dialog instanceof HTMLDialogElement) {
        dialog.showModal();
        loadPublicPagePreview(dialog);
    }
});

const adminCreateDialog = document.querySelector('[data-admin-create-dialog]');

if (adminCreateDialog instanceof HTMLDialogElement) {
    document.querySelectorAll('[data-open-admin-create-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();

            if (!adminCreateDialog.open) {
                adminCreateDialog.showModal();
            }
        });
    });

    document.querySelectorAll('[data-close-admin-create-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', () => adminCreateDialog.close());
    });

    if (adminCreateDialog.hasAttribute('data-open-admin-create-on-load')) {
        adminCreateDialog.showModal();
    }
}

const adminEditDialog = document.querySelector('[data-admin-edit-dialog]');

if (adminEditDialog instanceof HTMLDialogElement) {
    document.querySelectorAll('[data-close-admin-edit-dialog]').forEach((trigger) => {
        trigger.addEventListener('click', () => adminEditDialog.close());
    });

    if (adminEditDialog.hasAttribute('data-open-admin-edit-on-load')) {
        adminEditDialog.showModal();
    }
}

document.querySelectorAll('[data-admin-access-form]').forEach((form) => {
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-primary-locked')) {
        return;
    }

    const primaryToggle = form.querySelector('[data-admin-primary-toggle]');
    const moduleToggles = [...form.querySelectorAll('[data-admin-module-permission]')];

    if (!(primaryToggle instanceof HTMLInputElement) || primaryToggle.type !== 'checkbox') {
        return;
    }

    primaryToggle.addEventListener('change', () => {
        moduleToggles.forEach((toggle) => {
            if (toggle instanceof HTMLInputElement && toggle.type === 'checkbox') {
                toggle.checked = primaryToggle.checked;
            }
        });
    });

    moduleToggles.forEach((toggle) => {
        if (!(toggle instanceof HTMLInputElement) || toggle.type !== 'checkbox') {
            return;
        }

        toggle.addEventListener('change', () => {
            if (!toggle.checked) {
                primaryToggle.checked = false;
            }
        });
    });
});

document.querySelectorAll('[data-open-education-modal-on-load]').forEach((dialog) => {
    if (dialog instanceof HTMLDialogElement && !dialog.open) {
        dialog.showModal();
    }
});
