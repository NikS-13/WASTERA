const readingCardKeys = [...document.querySelectorAll('[data-card-reading] [data-reading-card]')]
    .map((card) => card.dataset.readingKey)
    .filter((key) => typeof key === 'string' && key !== '');
const readingDeckStoragePrefix = 'wastera.readingDeck.';

const readReadingDeck = (token) => {
    if (!token || !/^[a-zA-Z0-9-]{8,80}$/.test(token)) {
        return null;
    }

    try {
        const storedValue = sessionStorage.getItem(`${readingDeckStoragePrefix}${token}`);

        if (!storedValue) {
            return null;
        }

        const state = JSON.parse(storedValue);

        if (
            !state
            || !Array.isArray(state.selectedKeys)
            || state.selectedKeys.length !== 3
            || !state.selectedKeys.every((key) => readingCardKeys.includes(key))
            || !Array.isArray(state.visitedKeys)
            || !Array.isArray(state.sealedKeys)
            || !Array.isArray(state.keptOpenKeys)
            || typeof state.destinationPath !== 'string'
        ) {
            return null;
        }

        return {
            ...state,
            visitedKeys: state.visitedKeys.filter((key) => readingCardKeys.includes(key)),
            sealedKeys: state.sealedKeys.filter((key) => readingCardKeys.includes(key)),
            keptOpenKeys: state.keptOpenKeys.filter((key) => readingCardKeys.includes(key)),
        };
    } catch (error) {
        console.error('Pilihan kartu tidak dapat dibaca dari penyimpanan tab.', error);
        return null;
    }
};

const saveReadingDeck = (token, state) => {
    try {
        sessionStorage.setItem(`${readingDeckStoragePrefix}${token}`, JSON.stringify(state));
        return true;
    } catch (error) {
        console.error('Pilihan kartu tidak dapat disimpan di tab ini.', error);
        return false;
    }
};

const makeReadingDeckToken = () => {
    if (typeof globalThis.crypto?.randomUUID === 'function') {
        return globalThis.crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(36).slice(2, 14)}`;
};

const readingDeck = document.querySelector('[data-card-reading]');

if (readingDeck instanceof HTMLElement) {
    const drawButton = readingDeck.querySelector('[data-draw-reading-cards]');
    const readingStatus = readingDeck.querySelector('[data-reading-status]');
    const readingCards = [...readingDeck.querySelectorAll('[data-reading-card]')];
    const getDrawCount = () => {
        const configuredDrawCount = Number.parseInt(readingDeck.dataset.drawCount || '3', 10);

        return Number.isFinite(configuredDrawCount)
            ? Math.max(1, Math.min(configuredDrawCount, readingCards.length))
            : Math.min(3, readingCards.length);
    };
    const cardsByKey = new Map(readingCards.map((card) => [card.dataset.readingKey, card]));
    const cardReturnUrl = new URL(window.location.href);
    const returnToken = cardReturnUrl.searchParams.get('readingReturn');
    const returnCardKey = cardReturnUrl.searchParams.get('readingCard');
    let activeDeckState = null;
    let activeDeckToken = null;

    const selectedCardTitles = (keys) => keys
        .map((key) => cardsByKey.get(key)?.querySelector('[data-reading-title]')?.textContent?.trim())
        .filter(Boolean);

    const announceDeck = (state) => {
        if (readingStatus) {
            readingStatus.textContent = `${state.selectedKeys.length} pilihan hari ini: ${selectedCardTitles(state.selectedKeys).join(', ')}. Pilih kartu untuk membuka materinya.`;
        }
    };

    const updateCardSeal = (card, state) => {
        const key = card.dataset.readingKey;
        const front = card.querySelector('[data-reading-card-link]');
        const seal = card.querySelector('.reading-card-seal');
        const tools = card.querySelector('.reading-card-tools');
        const message = card.querySelector('[data-reading-card-choice]');
        const sealButton = card.querySelector('[data-reading-seal]');
        const keepOpenButton = card.querySelector('[data-reading-keep-open]');
        const isSealed = state.sealedKeys.includes(key);
        const hasKeptOpen = state.keptOpenKeys.includes(key);

        if (!(front instanceof HTMLAnchorElement) || !(seal instanceof HTMLElement)) {
            return;
        }

        card.classList.toggle('is-sealed', isSealed);
        seal.hidden = !isSealed;
        front.inert = isSealed;
        front.tabIndex = isSealed ? -1 : 0;
        front.setAttribute('aria-disabled', String(isSealed));

        if (tools instanceof HTMLElement) {
            tools.hidden = false;
        }

        if (message instanceof HTMLElement) {
            message.textContent = isSealed
                ? 'Kartu ini sudah disegel dan terkunci. Buka segelnya jika ingin mempelajari materi lagi.'
                : hasKeptOpen
                    ? 'Kartu ini dibiarkan terbuka. Kamu masih bisa menyegelnya kapan saja.'
                    : 'Materi sudah dibuka. Mau menyegel kartu ini atau membiarkannya terbuka?';
        }

        if (sealButton instanceof HTMLButtonElement) {
            sealButton.textContent = isSealed ? 'Buka segel' : 'Segel kartu';
            sealButton.setAttribute('aria-label', `${isSealed ? 'Buka segel' : 'Segel'} kartu ${selectedCardTitles([key])[0] ?? ''}`);
        }

        if (keepOpenButton instanceof HTMLButtonElement) {
            keepOpenButton.hidden = isSealed || hasKeptOpen;
        }
    };

    const saveCardChoice = (card, choice) => {
        if (!activeDeckToken || !activeDeckState) {
            if (readingStatus) {
                readingStatus.textContent = 'Sesi kartu sudah berakhir. Acak kembali kartu untuk memulai sesi baru.';
            }

            return;
        }

        const key = card.dataset.readingKey;
        const nextState = {
            ...activeDeckState,
            sealedKeys: activeDeckState.sealedKeys.filter((savedKey) => savedKey !== key),
            keptOpenKeys: activeDeckState.keptOpenKeys.filter((savedKey) => savedKey !== key),
        };

        if (choice === 'seal') {
            nextState.sealedKeys = [...nextState.sealedKeys, key];
        } else if (choice === 'keep') {
            nextState.keptOpenKeys = [...nextState.keptOpenKeys, key];
        } else if (choice === 'unseal') {
            nextState.keptOpenKeys = [...nextState.keptOpenKeys, key];
        }

        if (!saveReadingDeck(activeDeckToken, nextState)) {
            if (readingStatus) {
                readingStatus.textContent = 'Pilihan segel tidak dapat disimpan di tab ini. Kartu tetap dalam keadaan sebelumnya.';
            }

            return;
        }

        activeDeckState = nextState;
        updateCardSeal(card, activeDeckState);
    };

    const addCardControls = (card) => {
        const seal = document.createElement('div');
        seal.className = 'reading-card-seal';
        seal.setAttribute('aria-hidden', 'true');
        seal.hidden = true;

        const chain = document.createElement('span');
        chain.className = 'reading-card-chain';
        chain.setAttribute('aria-hidden', 'true');

        for (let index = 0; index < 11; index += 1) {
            const link = document.createElement('i');
            link.className = 'reading-card-chain-link';
            link.style.setProperty('--chain-index', String(index));
            chain.append(link);
        }

        const lock = document.createElement('span');
        lock.className = 'reading-card-padlock';
        lock.setAttribute('aria-hidden', 'true');
        lock.append(document.createElement('i'), document.createElement('b'));
        seal.append(chain, lock);
        card.querySelector('.reading-card-inner')?.append(seal);

        const tools = document.createElement('div');
        tools.className = 'reading-card-tools';
        tools.hidden = true;

        const message = document.createElement('p');
        message.dataset.readingCardChoice = '';
        message.setAttribute('aria-live', 'polite');

        const sealButton = document.createElement('button');
        sealButton.className = 'reading-card-choice-button reading-card-choice-seal';
        sealButton.type = 'button';
        sealButton.dataset.readingSeal = '';
        sealButton.addEventListener('click', () => {
            saveCardChoice(card, card.classList.contains('is-sealed') ? 'unseal' : 'seal');
        });

        const keepOpenButton = document.createElement('button');
        keepOpenButton.className = 'reading-card-choice-button reading-card-choice-keep';
        keepOpenButton.type = 'button';
        keepOpenButton.textContent = 'Biarkan terbuka';
        keepOpenButton.dataset.readingKeepOpen = '';
        keepOpenButton.addEventListener('click', () => saveCardChoice(card, 'keep'));

        tools.append(message, sealButton, keepOpenButton);
        card.append(tools);
    };

    const revealSelectedCards = (state) => {
        readingCards.forEach((card) => {
            const key = card.dataset.readingKey;
            const isSelected = state.selectedKeys.includes(key);
            const front = card.querySelector('[data-reading-card-link]');
            const back = card.querySelector('.reading-card-back');

            card.classList.toggle('is-revealed', isSelected);
            card.classList.toggle('is-unselected', !isSelected);

            if (front instanceof HTMLAnchorElement) {
                front.hidden = !isSelected;
                front.setAttribute('aria-hidden', String(!isSelected));
                front.tabIndex = isSelected ? 0 : -1;
            }

            back?.setAttribute('aria-hidden', String(isSelected));

            if (isSelected && state.visitedKeys.includes(key)) {
                updateCardSeal(card, state);
            }
        });

        announceDeck(state);
    };

    readingCards.forEach((card, index) => {
        card.style.setProperty('--card-index', String(index));
        addCardControls(card);

        card.querySelector('[data-reading-card-link]')?.addEventListener('click', (event) => {
            const link = event.currentTarget;
            const key = card.dataset.readingKey;

            if (
                !(link instanceof HTMLAnchorElement)
                || !activeDeckState
                || !activeDeckState.selectedKeys.includes(key)
                || card.classList.contains('is-sealed')
            ) {
                event.preventDefault();
                return;
            }

            const token = activeDeckToken ?? makeReadingDeckToken();
            const destination = new URL(link.href, window.location.href);
            const nextState = {
                ...activeDeckState,
                visitedKeys: [...new Set([...activeDeckState.visitedKeys, key])],
                destinationPath: destination.pathname,
                destinationTitle: card.querySelector('[data-reading-title]')?.textContent?.trim() ?? 'materi pilihan',
            };

            if (!saveReadingDeck(token, nextState)) {
                event.preventDefault();

                if (readingStatus) {
                    readingStatus.textContent = 'Kartu tidak dapat dibuka karena sesi sementara gagal disimpan di tab ini.';
                }

                return;
            }

            activeDeckToken = token;
            activeDeckState = nextState;
            if (destination.origin === window.location.origin) {
                const originUrl = new URL(window.location.href);
                originUrl.searchParams.set('readingReturn', token);
                originUrl.searchParams.set('readingCard', key);
                window.history.replaceState(null, '', originUrl.toString());
                destination.searchParams.set('readingReturn', token);
                destination.searchParams.set('readingCard', key);
                link.href = destination.toString();
            }
        });
    });

    const savedDeck = readReadingDeck(returnToken);

    if (
        savedDeck
        && returnCardKey
        && savedDeck.selectedKeys.includes(returnCardKey)
        && savedDeck.visitedKeys.includes(returnCardKey)
    ) {
        activeDeckToken = returnToken;
        activeDeckState = savedDeck;
        revealSelectedCards(activeDeckState);
    }

    drawButton?.addEventListener('click', () => {
        if (!(drawButton instanceof HTMLButtonElement) || drawButton.disabled || readingCards.length === 0) {
            return;
        }

        drawButton.disabled = true;
        drawButton.textContent = 'Kartu sedang diacak...';
        activeDeckState = null;
        activeDeckToken = null;

        if (returnToken) {
            window.history.replaceState(null, '', window.location.pathname);
        }

        const drawCount = getDrawCount();

        if (readingStatus) {
            readingStatus.textContent = `Kartu sedang diacak. ${drawCount} materi pilihan akan segera dibuka.`;
        }

        readingCards.forEach((card) => {
            card.classList.remove('is-revealed', 'is-unselected', 'is-sealed');
            card.classList.add('is-shuffling');

            const front = card.querySelector('[data-reading-card-link]');
            const back = card.querySelector('.reading-card-back');
            const seal = card.querySelector('.reading-card-seal');
            const tools = card.querySelector('.reading-card-tools');

            if (front instanceof HTMLAnchorElement) {
                front.hidden = true;
                front.inert = false;
                front.setAttribute('aria-hidden', 'true');
                front.removeAttribute('aria-disabled');
                front.tabIndex = -1;
            }

            if (seal instanceof HTMLElement) {
                seal.hidden = true;
            }

            if (tools instanceof HTMLElement) {
                tools.hidden = true;
            }

            back?.setAttribute('aria-hidden', 'true');
        });

        const shuffledCards = [...readingCards];

        for (let index = shuffledCards.length - 1; index > 0; index -= 1) {
            const randomIndex = Math.floor(Math.random() * (index + 1));
            [shuffledCards[index], shuffledCards[randomIndex]] = [shuffledCards[randomIndex], shuffledCards[index]];
        }

        const selectedCards = shuffledCards.slice(0, drawCount);
        const nextState = {
            selectedKeys: selectedCards.map((card) => card.dataset.readingKey),
            visitedKeys: [],
            sealedKeys: [],
            keptOpenKeys: [],
            destinationPath: '',
            destinationTitle: '',
        };
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        window.setTimeout(() => {
            readingCards.forEach((card) => card.classList.remove('is-shuffling'));
            void readingDeck.offsetWidth;
            activeDeckState = nextState;

            readingCards.forEach((card) => {
                if (selectedCards.includes(card)) {
                    card.classList.add('is-revealed');
                    const front = card.querySelector('[data-reading-card-link]');
                    const back = card.querySelector('.reading-card-back');

                    if (front instanceof HTMLAnchorElement) {
                        front.hidden = false;
                        front.setAttribute('aria-hidden', 'false');
                        front.tabIndex = 0;
                    }

                    back?.setAttribute('aria-hidden', 'true');
                } else {
                    card.classList.add('is-unselected');
                }
            });

            if (reduceMotion) {
                finishReading(drawButton, readingStatus, nextState, selectedCardTitles);
                return;
            }

            window.setTimeout(() => finishReading(drawButton, readingStatus, nextState, selectedCardTitles), 1050);
        }, reduceMotion ? 0 : 1050);
    });
}

const finishReading = (button, status, state, selectedCardTitles) => {
    button.disabled = false;
    const icon = document.createElement('span');
    icon.className = 'pixel-map-icon';
    icon.setAttribute('aria-hidden', 'true');
    button.replaceChildren(icon, document.createTextNode(` Acak ${state.selectedKeys.length} kartu lagi`));

    if (status) {
        const titles = selectedCardTitles(state.selectedKeys);
        status.textContent = `${state.selectedKeys.length} pilihan hari ini: ${titles.join(', ')}. Pilih kartu untuk membuka materinya.`;
    }
};

const readingReturnPanel = document.querySelector('[data-reading-return-panel]');

if (readingReturnPanel instanceof HTMLElement) {
    const returnUrl = new URL(window.location.href);
    const returnToken = returnUrl.searchParams.get('readingReturn');
    const returnCardKey = returnUrl.searchParams.get('readingCard');
    const savedDeck = readReadingDeck(returnToken);
    const returnLink = readingReturnPanel.querySelector('[data-reading-return-link]');
    const returnTitle = readingReturnPanel.querySelector('[data-reading-return-title]');
    const returnMessage = readingReturnPanel.querySelector('[data-reading-return-message]');
    const hubUrl = readingReturnPanel.dataset.hubUrl;

    if (
        savedDeck
        && returnCardKey
        && savedDeck.destinationPath === window.location.pathname
        && savedDeck.selectedKeys.includes(returnCardKey)
        && savedDeck.visitedKeys.includes(returnCardKey)
        && returnLink instanceof HTMLAnchorElement
        && hubUrl
    ) {
        const deckUrl = new URL(hubUrl, window.location.href);
        deckUrl.searchParams.set('readingReturn', returnToken);
        deckUrl.searchParams.set('readingCard', returnCardKey);
        returnLink.href = deckUrl.toString();
        readingReturnPanel.hidden = false;

        if (returnTitle instanceof HTMLElement) {
            returnTitle.textContent = `${savedDeck.destinationTitle || 'Materi pilihan'} sudah dibuka`;
        }

        if (returnMessage instanceof HTMLElement) {
            returnMessage.textContent = 'Kartu pilihanmu akan tetap terbuka. Kembali ke dek untuk memilih apakah kartu ini ingin disegel atau dibiarkan terbuka.';
        }
    } else if (returnToken || returnCardKey) {
        if (returnMessage instanceof HTMLElement) {
            returnMessage.textContent = 'Sesi kartu sudah berakhir atau tidak tersedia di tab ini. Kamu tetap bisa kembali ke dek, tetapi kartu sebelumnya tidak dapat dipulihkan.';
        }

        readingReturnPanel.hidden = false;
    }
}

const simulator = document.querySelector('[data-tonnage-simulator]');

if (simulator instanceof HTMLFormElement) {
    const grossInput = simulator.querySelector('[name="gross"]');
    const tareInput = simulator.querySelector('[name="tare"]');
    const result = document.querySelector('[data-simulator-result]');
    const tonnes = document.querySelector('[data-simulator-tonnes]');
    const error = document.querySelector('[data-simulator-error]');

    simulator.addEventListener('submit', (event) => {
        event.preventDefault();

        const gross = grossInput instanceof HTMLInputElement ? grossInput.valueAsNumber : Number.NaN;
        const tare = tareInput instanceof HTMLInputElement ? tareInput.valueAsNumber : Number.NaN;

        if (!Number.isFinite(gross) || !Number.isFinite(tare) || gross < 0 || tare < 0) {
            if (error) {
                error.textContent = 'Masukkan berat Bruto dan Tara sebagai angka nol atau lebih.';
                error.hidden = false;
            }

            return;
        }

        if (gross < tare) {
            if (error) {
                error.textContent = 'Berat Bruto tidak boleh lebih kecil daripada berat Tara.';
                error.hidden = false;
            }

            return;
        }

        if (error) {
            error.textContent = '';
            error.hidden = true;
        }

        const netto = gross - tare;
        const formatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 });

        if (result) {
            result.replaceChildren(document.createTextNode(`${formatter.format(netto)} `));
            const unit = document.createElement('small');
            unit.textContent = 'kg';
            result.append(unit);
        }

        if (tonnes) {
            tonnes.textContent = `${formatter.format(netto / 1000)} ton (1 ton = 1.000 kg).`;
        }
    });
}

const quiz = document.querySelector('[data-waste-quiz]');

if (quiz instanceof HTMLFormElement) {
    const arena = document.querySelector('[data-quiz-arena]');
    const startPanel = arena?.querySelector('[data-quiz-start]');
    const startButton = arena?.querySelector('[data-quiz-start-button]');
    const gamePanel = arena?.querySelector('[data-quiz-game]');
    const result = document.querySelector('[data-quiz-result]');
    const questions = [...quiz.querySelectorAll('[data-correct]')];
    const nextButton = quiz.querySelector('[data-quiz-next]');
    const feedback = quiz.querySelector('[data-quiz-feedback]');
    const scoreDisplay = arena?.querySelector('[data-quiz-score]');
    const streakDisplay = arena?.querySelector('[data-quiz-streak]');
    const timerDisplay = arena?.querySelector('[data-quiz-timer]');
    const timerFill = arena?.querySelector('[data-quiz-timer-fill]');
    const timerWrap = arena?.querySelector('[data-quiz-timer-wrap]');
    const progress = arena?.querySelector('[data-quiz-progress]');
    const progressFill = arena?.querySelector('[data-quiz-progress-fill]');
    const progressLabel = arena?.querySelector('[data-quiz-progress-label]');
    const progressMeter = arena?.querySelector('[data-quiz-progress-meter]');
    const getTimePerQuestion = () => {
        const configuredTimePerQuestion = Number.parseInt(arena?.dataset.quizSecondsPerQuestion || '20', 10);

        return Number.isFinite(configuredTimePerQuestion)
            ? Math.max(5, Math.min(configuredTimePerQuestion, 300))
            : 20;
    };
    let questionIndex = 0;
    let score = 0;
    let streak = 0;
    let bestStreak = 0;
    let correctCount = 0;
    let timerInterval = null;
    let answerLocked = false;
    const answers = [];

    const setNextButtonLabel = (label) => {
        if (!(nextButton instanceof HTMLButtonElement)) {
            return;
        }

        const marker = document.createElement('span');
        marker.className = 'pixel-action-marker';
        marker.setAttribute('aria-hidden', 'true');
        nextButton.replaceChildren(document.createTextNode(label), marker);
    };

    const clearQuestionTimer = () => {
        if (timerInterval !== null) {
            window.clearInterval(timerInterval);
            timerInterval = null;
        }
    };

    const setQuizProgress = (completedCount) => {
        const percentage = Math.round((completedCount / questions.length) * 100);

        if (progress instanceof HTMLElement) {
            progress.setAttribute('aria-valuenow', String(completedCount));
        }

        if (progressFill instanceof HTMLElement) {
            progressFill.style.width = `${percentage}%`;
        }

        if (progressLabel instanceof HTMLElement) {
            progressLabel.textContent = `SOAL ${Math.min(completedCount + 1, questions.length)} DARI ${questions.length}`;
        }

        if (progressMeter instanceof HTMLElement) {
            progressMeter.textContent = `${percentage}%`;
        }
    };

    const renderScore = () => {
        if (scoreDisplay instanceof HTMLElement) {
            scoreDisplay.textContent = String(score).padStart(5, '0');
        }

        if (streakDisplay instanceof HTMLElement) {
            streakDisplay.textContent = String(streak);
        }
    };

    const revealAnswer = (question, selectedInput, timedOut = false) => {
        if (answerLocked || !question) {
            return;
        }

        answerLocked = true;
        clearQuestionTimer();
        const correctAnswer = question.dataset.correct;
        const correctLabel = question.querySelector(`input[value="${correctAnswer}"]`)?.closest('label');
        const selectedLabel = selectedInput?.closest('label');
        const isCorrect = selectedInput?.value === correctAnswer;
        const remainingSeconds = timerDisplay instanceof HTMLElement
            ? Number.parseInt(timerDisplay.textContent ?? '0', 10)
            : 0;
        const answerText = selectedLabel?.querySelector('span')?.textContent?.trim() ?? 'Waktu habis — tidak ada jawaban dipilih';
        const correctText = correctLabel?.querySelector('span')?.textContent?.trim() ?? 'Periksa pembahasan';

        question.querySelectorAll('input').forEach((input) => {
            input.disabled = true;
        });

        question.querySelectorAll('label').forEach((label) => {
            label.classList.add('is-locked');
        });
        correctLabel?.classList.add('is-answer-correct');

        if (selectedLabel && !isCorrect) {
            selectedLabel.classList.add('is-answer-wrong');
        }

        if (isCorrect) {
            correctCount += 1;
            streak += 1;
            bestStreak = Math.max(bestStreak, streak);
            score += 1000 + Math.max(0, remainingSeconds) * 50;
        } else {
            streak = 0;
            if (timerWrap instanceof HTMLElement) {
                timerWrap.classList.add('is-timeout');
            }
        }

        answers[questionIndex] = {
            number: questionIndex + 1,
            isCorrect,
            timedOut,
            selectedText: answerText,
            correctText,
            explanation: question.dataset.explanation ?? '',
        };
        renderScore();

        if (feedback instanceof HTMLElement) {
            feedback.replaceChildren();
            feedback.className = `pixel-quiz-feedback ${isCorrect ? 'is-correct' : 'is-incorrect'}`;
            const title = document.createElement('strong');
            title.textContent = isCorrect ? 'Jawaban tepat! + poin' : timedOut ? 'Waktu habis!' : 'Belum tepat';
            const answer = document.createElement('span');
            answer.textContent = isCorrect ? `Jawabanmu: ${answerText}` : `Jawaban benar: ${correctText}`;
            const explanation = document.createElement('p');
            explanation.textContent = question.dataset.explanation ?? '';
            feedback.append(title, answer, explanation);
            feedback.hidden = false;
        }

        if (nextButton instanceof HTMLButtonElement) {
            nextButton.disabled = false;
            setNextButtonLabel(questionIndex === questions.length - 1 ? 'Lihat hasil' : 'Soal berikutnya');
            nextButton.focus({ preventScroll: true });
        }
    };

    const startQuestionTimer = () => {
        clearQuestionTimer();
        const question = questions[questionIndex];
        const timePerQuestion = getTimePerQuestion();
        const deadline = Date.now() + timePerQuestion * 1000;

        if (timerWrap instanceof HTMLElement) {
            timerWrap.classList.remove('is-timeout');
        }

        const tick = () => {
            const millisecondsLeft = Math.max(0, deadline - Date.now());
            const remainingSeconds = Math.ceil(millisecondsLeft / 1000);
            const percentage = (millisecondsLeft / (timePerQuestion * 1000)) * 100;

            if (timerDisplay instanceof HTMLElement) {
                timerDisplay.textContent = String(remainingSeconds).padStart(2, '0');
            }

            if (timerFill instanceof HTMLElement) {
                timerFill.style.width = `${percentage}%`;
            }

            if (timerWrap instanceof HTMLElement) {
                timerWrap.classList.toggle('is-low-time', remainingSeconds <= 5 && remainingSeconds > 0);
            }

            if (millisecondsLeft === 0) {
                clearQuestionTimer();
                revealAnswer(question, null, true);
            }
        };

        tick();
        timerInterval = window.setInterval(tick, 200);
    };

    const showResults = () => {
        clearQuestionTimer();

        if (!(result instanceof HTMLElement) || !(gamePanel instanceof HTMLElement)) {
            return;
        }

        gamePanel.hidden = true;
        result.replaceChildren();
        result.className = 'pixel-quiz-result';

        const resultHeader = document.createElement('div');
        resultHeader.className = 'pixel-quiz-result-header';
        const badge = document.createElement('span');
        badge.className = 'pixel-quiz-result-badge';
        badge.setAttribute('aria-hidden', 'true');
        if (correctCount === questions.length) {
            badge.classList.add('is-perfect');
        } else if (correctCount === 0) {
            badge.classList.add('is-retry');
        }
        const headingCopy = document.createElement('div');
        const eyebrow = document.createElement('span');
        eyebrow.className = 'pixel-quiz-eyebrow';
        eyebrow.textContent = 'MISI SELESAI';
        const heading = document.createElement('h2');
        heading.textContent = correctCount === questions.length ? 'Luar biasa, semua tepat!' : 'Hasil petualanganmu';
        headingCopy.append(eyebrow, heading);
        resultHeader.append(badge, headingCopy);

        const scoreBoard = document.createElement('div');
        scoreBoard.className = 'pixel-quiz-final-score';
        const scoreLabel = document.createElement('span');
        scoreLabel.textContent = 'TOTAL SKOR';
        const scoreValue = document.createElement('strong');
        scoreValue.textContent = String(score).padStart(5, '0');
        const correctValue = document.createElement('small');
        correctValue.textContent = `${correctCount} dari ${questions.length} jawaban benar · Rentetan terbaik ${bestStreak}`;
        scoreBoard.append(scoreLabel, scoreValue, correctValue);

        const reviewHeading = document.createElement('h3');
        reviewHeading.className = 'pixel-quiz-review-title';
        reviewHeading.textContent = 'Peta pembahasan';
        const review = document.createElement('ol');
        review.className = 'pixel-quiz-review';

        answers.forEach((answer) => {
            const item = document.createElement('li');
            item.className = answer.isCorrect ? 'is-correct' : 'is-incorrect';
            const marker = document.createElement('span');
            marker.className = 'pixel-quiz-review-marker';
            marker.setAttribute('aria-hidden', 'true');
            marker.textContent = answer.isCorrect ? '✓' : '!';
            const copy = document.createElement('div');
            const answerHeading = document.createElement('strong');
            answerHeading.textContent = `Soal ${String(answer.number).padStart(2, '0')} · ${answer.isCorrect ? 'Tepat' : answer.timedOut ? 'Waktu habis' : 'Perlu dipelajari'}`;
            const selectedAnswer = document.createElement('p');
            selectedAnswer.textContent = answer.isCorrect ? `Jawabanmu: ${answer.selectedText}` : `Jawaban benar: ${answer.correctText}`;
            const explanation = document.createElement('p');
            explanation.textContent = answer.explanation;
            copy.append(answerHeading, selectedAnswer, explanation);
            item.append(marker, copy);
            review.append(item);
        });

        const restartButton = document.createElement('button');
        restartButton.className = 'button button-primary pixel-quiz-restart';
        restartButton.type = 'button';
        restartButton.textContent = 'Main lagi';
        restartButton.addEventListener('click', resetQuiz);
        result.append(resultHeader, scoreBoard, reviewHeading, review, restartButton);
        result.hidden = false;
        result.focus({ preventScroll: true });
        result.scrollIntoView({ behavior: 'smooth', block: 'start' });
        setQuizProgress(questions.length);
    };

    const resetQuiz = () => {
        clearQuestionTimer();
        questionIndex = 0;
        score = 0;
        streak = 0;
        bestStreak = 0;
        correctCount = 0;
        answerLocked = false;
        answers.length = 0;
        quiz.reset();
        questions.forEach((question, index) => {
            question.hidden = index !== 0;
            question.querySelectorAll('input').forEach((input) => {
                input.disabled = false;
            });
            question.querySelectorAll('label').forEach((label) => {
                label.classList.remove('is-locked', 'is-answer-correct', 'is-answer-wrong');
            });
        });

        if (startPanel instanceof HTMLElement) {
            startPanel.hidden = false;
        }

        if (gamePanel instanceof HTMLElement) {
            gamePanel.hidden = true;
        }

        if (result instanceof HTMLElement) {
            result.replaceChildren();
            result.hidden = true;
        }

        if (feedback instanceof HTMLElement) {
            feedback.replaceChildren();
            feedback.hidden = true;
            feedback.className = 'pixel-quiz-feedback';
        }

        if (nextButton instanceof HTMLButtonElement) {
            nextButton.disabled = true;
            setNextButtonLabel('Soal berikutnya');
        }

        if (timerDisplay instanceof HTMLElement) {
            timerDisplay.textContent = String(getTimePerQuestion()).padStart(2, '0');
        }

        if (timerFill instanceof HTMLElement) {
            timerFill.style.width = '100%';
        }

        if (timerWrap instanceof HTMLElement) {
            timerWrap.classList.remove('is-timeout', 'is-low-time');
        }

        setQuizProgress(0);
        renderScore();
    };

    questions.forEach((question, index) => {
        question.hidden = true;
        question.dataset.questionIndex = String(index);
    });

    if (startButton instanceof HTMLButtonElement && startPanel instanceof HTMLElement && gamePanel instanceof HTMLElement) {
        startButton.addEventListener('click', () => {
            startPanel.hidden = true;
            gamePanel.hidden = false;
            questionIndex = 0;
            answerLocked = false;
            questions.forEach((question, index) => {
                question.hidden = index !== questionIndex;
            });
            setQuizProgress(0);
            startQuestionTimer();
            questions[0]?.querySelector('input')?.focus({ preventScroll: true });
        });
    }

    quiz.addEventListener('change', (event) => {
        const target = event.target;
        const question = questions[questionIndex];

        if (
            target instanceof HTMLInputElement
            && target.type === 'radio'
            && question?.contains(target)
            && target.checked
        ) {
            revealAnswer(question, target);
        }
    });

    if (nextButton instanceof HTMLButtonElement) {
        nextButton.addEventListener('click', () => {
            if (!answerLocked) {
                return;
            }

            if (questionIndex >= questions.length - 1) {
                showResults();
                return;
            }

            questionIndex += 1;
            answerLocked = false;
            if (feedback instanceof HTMLElement) {
                feedback.replaceChildren();
                feedback.hidden = true;
                feedback.className = 'pixel-quiz-feedback';
            }

            nextButton.disabled = true;
            setNextButtonLabel('Soal berikutnya');
            questions.forEach((question, index) => {
                question.hidden = index !== questionIndex;
            });
            setQuizProgress(questionIndex);
            startQuestionTimer();
            questions[questionIndex]?.querySelector('input')?.focus({ preventScroll: true });
        });
    }

    quiz.addEventListener('submit', (event) => {
        event.preventDefault();
    });

    resetQuiz();
}

const glossarySearch = document.querySelector('[data-public-glossary-search]');

if (glossarySearch instanceof HTMLInputElement) {
    const entries = [...document.querySelectorAll('[data-public-glossary-term]')];
    const status = document.querySelector('[data-public-glossary-status]');

    glossarySearch.addEventListener('input', () => {
        const query = glossarySearch.value.trim().toLocaleLowerCase('id');
        let visibleCount = 0;

        entries.forEach((entry) => {
            const matches = entry.textContent.toLocaleLowerCase('id').includes(query);
            entry.hidden = !matches;
            visibleCount += Number(matches);
        });

        if (status) {
            status.textContent = query === ''
                ? ''
                : visibleCount === 0
                    ? 'Istilah tidak ditemukan. Coba kata lain.'
                    : `${visibleCount} istilah ditemukan.`;
        }
    });
}

const videoPlayer = document.querySelector('[data-video-player]');
const videoFrame = document.querySelector('[data-video-frame]');
const videoTitle = document.querySelector('[data-video-title]');
const relatedVideos = document.querySelector('[data-video-related]');
const videoFallback = document.querySelector('[data-video-fallback]');

const playEducationVideo = (button) => {
    if (
        !(button instanceof HTMLButtonElement)
        || !(videoPlayer instanceof HTMLElement)
        || !(videoFrame instanceof HTMLElement)
    ) {
        return;
    }

    const videoId = button.dataset.playVideo;

    if (!videoId || !/^[A-Za-z0-9_-]{11}$/.test(videoId)) {
        return;
    }

    const iframe = document.createElement('iframe');
    iframe.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(videoId)}?autoplay=1&rel=0`;
    iframe.title = `Video edukasi: ${button.dataset.title ?? 'WASTERA'}`;
    iframe.loading = 'eager';
    iframe.referrerPolicy = 'strict-origin-when-cross-origin';
    iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
    iframe.allowFullscreen = true;
    videoFrame.replaceChildren(iframe);

    if (videoTitle) {
        videoTitle.textContent = button.dataset.title ?? 'Video edukasi';
    }

    if (videoFallback) {
        const fallbackLink = document.createElement('a');
        fallbackLink.href = `https://www.youtube.com/watch?v=${encodeURIComponent(videoId)}`;
        fallbackLink.target = '_blank';
        fallbackLink.rel = 'noopener noreferrer';
        fallbackLink.textContent = 'Jika video tidak dapat diputar, buka langsung di YouTube.';
        videoFallback.replaceChildren(fallbackLink);
    }

    if (relatedVideos) {
        relatedVideos.replaceChildren();
        const currentCategory = button.dataset.category;
        const suggestions = [...document.querySelectorAll('[data-play-video]')]
            .filter((candidate) => candidate.dataset.playVideo !== videoId && candidate.dataset.category === currentCategory)
            .slice(0, 3);

        suggestions.forEach((suggestion) => {
            const relatedButton = document.createElement('button');
            relatedButton.type = 'button';
            relatedButton.dataset.playVideo = suggestion.dataset.playVideo ?? '';
            relatedButton.dataset.title = suggestion.dataset.title ?? '';
            relatedButton.dataset.category = suggestion.dataset.category ?? '';
            relatedButton.textContent = suggestion.dataset.title ?? 'Video terkait';
            relatedVideos.append(relatedButton);
        });
    }

    videoPlayer.hidden = false;
    videoPlayer.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const playButton = event.target.closest('[data-play-video]');
    if (playButton) {
        playEducationVideo(playButton);
    }

    if (event.target.closest('[data-close-video]') && videoPlayer instanceof HTMLElement) {
        videoFrame?.replaceChildren();
        videoPlayer.hidden = true;
    }
});

document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement && event.target.matches('[data-public-thumbnail]')) {
        event.target.hidden = true;
    }
}, true);
