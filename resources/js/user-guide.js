const guideDialog = document.querySelector('[data-user-guide-dialog]');
const guideTrigger = document.querySelector('[data-open-user-guide]');

if (guideDialog instanceof HTMLDialogElement && guideTrigger instanceof HTMLButtonElement) {
    let previousFocus = null;

    guideTrigger.addEventListener('click', () => {
        previousFocus = document.activeElement;
        guideDialog.showModal();
        guideDialog.querySelector('[data-close-user-guide]')?.focus();
    });

    guideDialog.querySelectorAll('[data-close-user-guide]').forEach((button) => {
        button.addEventListener('click', () => guideDialog.close());
    });

    guideDialog.addEventListener('click', (event) => {
        if (event.target === guideDialog) {
            guideDialog.close();
        }
    });

    guideDialog.addEventListener('close', () => {
        if (previousFocus instanceof HTMLElement) {
            previousFocus.focus();
        }
    });
}

const glossarySearch = document.querySelector('[data-glossary-search]');

if (glossarySearch instanceof HTMLInputElement) {
    const terms = [...document.querySelectorAll('[data-glossary-term]')];
    const status = document.querySelector('[data-glossary-status]');

    glossarySearch.addEventListener('input', () => {
        const query = glossarySearch.value.trim().toLocaleLowerCase('id');
        let visibleCount = 0;

        terms.forEach((term) => {
            const matches = term.textContent.toLocaleLowerCase('id').includes(query);
            term.hidden = !matches;

            if (matches) {
                visibleCount += 1;
            }
        });

        if (status) {
            status.textContent = query !== '' && visibleCount === 0
                ? 'Istilah tidak ditemukan. Coba kata lain.'
                : query !== ''
                    ? `${visibleCount} istilah ditemukan.`
                    : '';
        }
    });
}
