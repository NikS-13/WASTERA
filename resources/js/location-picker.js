const locationDialog = document.querySelector('[data-location-dialog]');

if (locationDialog instanceof HTMLDialogElement) {
    const mapElement = locationDialog.querySelector('[data-location-map]');
    const openButton = document.querySelector('[data-open-location-map]');
    const closeButtons = [...locationDialog.querySelectorAll('[data-close-location-map]')];
    const searchInput = locationDialog.querySelector('#location-map-query');
    const searchButton = locationDialog.querySelector('[data-search-location]');
    const resultsElement = locationDialog.querySelector('[data-location-results]');
    const searchStatusElement = locationDialog.querySelector('[data-location-search-status]');
    const feedbackElement = locationDialog.querySelector('[data-location-feedback]');
    const confirmButton = locationDialog.querySelector('[data-confirm-location]');
    const nameField = document.querySelector('#field-name');
    const addressField = document.querySelector('#field-address');
    const latitudeField = document.querySelector('#field-latitude');
    const longitudeField = document.querySelector('#field-longitude');
    const locationSummary = document.querySelector('[data-location-summary]');

    let map;
    let marker;
    let selection = null;
    let searchController;
    let reverseController;
    let pendingReverse;
    let pendingReversePoint;
    let leafletPromise;
    let searchDebounce;

    const setFeedback = (message, isError = false, isBusy = false) => {
        if (!(feedbackElement instanceof HTMLElement)) {
            return;
        }

        feedbackElement.textContent = message;
        feedbackElement.classList.toggle('is-error', isError);
        feedbackElement.setAttribute('aria-busy', String(isBusy));
    };

    const setAutocompleteStatus = (message, isError = false, isBusy = false) => {
        if (!(searchStatusElement instanceof HTMLElement)) {
            return;
        }

        searchStatusElement.textContent = message;
        searchStatusElement.classList.toggle('is-error', isError);
        searchStatusElement.setAttribute('aria-busy', String(isBusy));

        if (searchInput instanceof HTMLInputElement) {
            searchInput.setAttribute('aria-expanded', String(message !== '' || resultsElement.childElementCount > 0));
        }
    };

    const coordinates = (latitude, longitude) => `${latitude.toFixed(7)}, ${longitude.toFixed(7)}`;

    const loadLeaflet = () => {
        if (window.L) {
            return Promise.resolve();
        }

        if (leafletPromise) {
            return leafletPromise;
        }

        leafletPromise = new Promise((resolve, reject) => {
            const stylesheet = document.createElement('link');
            stylesheet.rel = 'stylesheet';
            stylesheet.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            stylesheet.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
            stylesheet.crossOrigin = '';
            document.head.append(stylesheet);

            const script = document.createElement('script');
            script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
            script.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
            script.crossOrigin = '';
            script.addEventListener('load', () => resolve(), { once: true });
            script.addEventListener('error', () => {
                stylesheet.remove();
                leafletPromise = null;
                reject(new Error('Peta gagal dimuat. Periksa koneksi internet, lalu coba kembali.'));
            }, { once: true });
            document.head.append(script);
        });

        return leafletPromise;
    };

    const updateSelection = (latitude, longitude, name = null, address = null, isIndonesia = false, detailWarning = null) => {
        selection = { latitude, longitude, name, address, isIndonesia, detailWarning };
        confirmButton.disabled = !isIndonesia;

        if (!marker) {
            marker = window.L.marker([latitude, longitude], { draggable: true }).addTo(map);
            marker.on('dragstart', () => reverseController?.abort());
            marker.on('dragend', () => {
                const point = marker.getLatLng();
                updateSelection(point.lat, point.lng);
                resolveSelectionAddress(point.lat, point.lng);
            });
        }

        marker.setLatLng([latitude, longitude]);
        setFeedback(detailWarning || address || `Titik dipilih: ${coordinates(latitude, longitude)}. Pin dapat digeser untuk menyesuaikan posisi.`);
    };

    const wait = (milliseconds, signal) => new Promise((resolve, reject) => {
        if (signal?.aborted) {
            reject(new DOMException('Pencarian dibatalkan.', 'AbortError'));
            return;
        }

        let timeout;
        const onAbort = () => {
            window.clearTimeout(timeout);
            reject(new DOMException('Pencarian dibatalkan.', 'AbortError'));
        };

        timeout = window.setTimeout(() => {
            signal?.removeEventListener('abort', onAbort);
            resolve();
        }, milliseconds);
        signal?.addEventListener('abort', onAbort, { once: true });
    });

    const geocodingFetch = async (endpoint, signal) => {
        let response = await fetch(endpoint, {
            headers: { Accept: 'application/json' },
            signal,
        });
        let payload = await response.json().catch(() => ({}));

        if (response.status === 429 && Number(payload.retry_after) > 0) {
            await wait(Number(payload.retry_after) * 1000, signal);
            response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                signal,
            });
            payload = await response.json().catch(() => ({}));
        }

        return { response, payload };
    };

    const resolveSelectionAddress = (latitude, longitude) => {
        if (pendingReverse && pendingReversePoint?.latitude === latitude && pendingReversePoint?.longitude === longitude) {
            return pendingReverse;
        }

        reverseController?.abort();
        reverseController = new AbortController();
        const controller = reverseController;
        pendingReversePoint = { latitude, longitude };
        const endpoint = new URL(locationDialog.dataset.reverseUrl, window.location.origin);
        endpoint.searchParams.set('latitude', String(latitude));
        endpoint.searchParams.set('longitude', String(longitude));
        setFeedback('Mencari alamat untuk titik terpilih…', false, true);

        const request = (async () => {
            try {
                const { response, payload } = await geocodingFetch(endpoint, controller.signal);

                if (!response.ok) {
                    throw new Error(payload.message ?? 'Alamat untuk titik ini tidak ditemukan.');
                }

                if (!selection || selection.latitude !== latitude || selection.longitude !== longitude) {
                    return;
                }

                selection.name = payload.name || selection.name;
                selection.address = payload.address || payload.label || '';
                selection.isIndonesia = payload.country_code === 'ID';
                selection.detailWarning = payload.detail_warning || null;

                if (!selection.isIndonesia) {
                    throw new Error('Lokasi yang dipilih harus berada di Indonesia.');
                }

                confirmButton.disabled = false;

                if (nameField instanceof HTMLInputElement && selection.name) {
                    nameField.value = selection.name;
                }

                setFeedback(selection.detailWarning || selection.address || 'Alamat tidak tersedia untuk titik ini. Anda dapat mengisi alamat secara manual.');
            } catch (error) {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }

                setFeedback(error instanceof Error ? error.message : 'Alamat tidak dapat dicari. Isi alamat secara manual.', true);
            } finally {
                if (pendingReverse === request) {
                    pendingReverse = null;
                    pendingReversePoint = null;
                }
            }
        })();
        pendingReverse = request;

        return request;
    };

    const initializeMap = () => {
        if (map || !(mapElement instanceof HTMLElement)) {
            return;
        }

        if (!window.L) {
            setFeedback('Peta gagal dimuat. Periksa koneksi internet, lalu muat ulang halaman.', true);
            return;
        }

        const savedLatitude = Number(latitudeField?.value);
        const savedLongitude = Number(longitudeField?.value);
        const hasSavedPoint = latitudeField?.value !== '' && longitudeField?.value !== ''
            && Number.isFinite(savedLatitude) && Number.isFinite(savedLongitude);

        map = window.L.map(mapElement).setView(
            hasSavedPoint ? [savedLatitude, savedLongitude] : [-2.5, 118],
            hasSavedPoint ? 16 : 5,
        );
        window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>',
        }).addTo(map);

        if (hasSavedPoint) {
            updateSelection(
                savedLatitude,
                savedLongitude,
                nameField instanceof HTMLInputElement ? nameField.value : null,
                addressField instanceof HTMLTextAreaElement ? addressField.value : null,
                true,
            );
        }

        map.on('click', (event) => {
            updateSelection(event.latlng.lat, event.latlng.lng);
            resolveSelectionAddress(event.latlng.lat, event.latlng.lng);
        });
    };

    const openMap = async () => {
        locationDialog.showModal();
        setFeedback('Memuat peta…', false, true);

        try {
            await loadLeaflet();

            if (!locationDialog.open) {
                return;
            }

            initializeMap();
            window.requestAnimationFrame(() => map?.invalidateSize());
            setFeedback('Klik peta untuk memilih titik atau geser pin untuk menyesuaikan posisi.');
        } catch (error) {
            setFeedback(error instanceof Error ? error.message : 'Peta gagal dimuat. Periksa koneksi internet.', true);
        }
    };

    openButton?.addEventListener('click', openMap);
    closeButtons.forEach((button) => button.addEventListener('click', () => locationDialog.close()));
    locationDialog.addEventListener('click', (event) => {
        if (event.target === locationDialog) {
            locationDialog.close();
        }
    });
    locationDialog.addEventListener('close', () => {
        window.clearTimeout(searchDebounce);
        searchController?.abort();
        reverseController?.abort();
        resultsElement.replaceChildren();
        setAutocompleteStatus('');
        openButton?.focus();
    });

    const searchLocations = async () => {
        if (!(searchInput instanceof HTMLInputElement) || searchInput.value.trim().length < 1) {
            setAutocompleteStatus('Ketik nama lokasi untuk melihat saran.', true);
            return;
        }

        searchController?.abort();
        searchController = new AbortController();
        const controller = searchController;
        const query = searchInput.value.trim();
        resultsElement.replaceChildren();
        setAutocompleteStatus('Mencari saran lokasi…', false, true);

        try {
            const endpoint = new URL(locationDialog.dataset.searchUrl, window.location.origin);
            endpoint.searchParams.set('q', query);
            const { response, payload } = await geocodingFetch(endpoint, controller.signal);

            if (!response.ok) {
                throw new Error(payload.message ?? 'Pencarian lokasi gagal.');
            }

            if (controller.signal.aborted || searchInput.value.trim() !== query) {
                return;
            }

            const results = Array.isArray(payload.results) ? payload.results : [];

            if (results.length === 0) {
                setAutocompleteStatus('Lokasi tidak ditemukan. Coba kata kunci lain.');
                return;
            }

            results.forEach((result) => {
                const button = document.createElement('button');
                button.className = 'location-map-result';
                button.type = 'button';
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', 'false');

                const placeName = typeof result.name === 'string' && result.name !== ''
                    ? result.name
                    : result.label;
                const nameElement = document.createElement('strong');
                nameElement.textContent = placeName || 'Lokasi';
                const addressElement = document.createElement('small');
                addressElement.textContent = result.address || coordinates(Number(result.latitude), Number(result.longitude));
                button.append(nameElement, addressElement);
                button.addEventListener('click', () => {
                    updateSelection(
                        Number(result.latitude),
                        Number(result.longitude),
                        placeName,
                        typeof result.address === 'string' && result.address !== '' ? result.address : null,
                        result.country_code === 'ID',
                        typeof result.detail_warning === 'string' ? result.detail_warning : null,
                    );
                    map.setView([selection.latitude, selection.longitude], 17);
                    resultsElement.querySelectorAll('.location-map-result').forEach((item) => {
                        item.classList.remove('is-selected');
                        item.setAttribute('aria-selected', 'false');
                    });
                    button.classList.add('is-selected');
                    button.setAttribute('aria-selected', 'true');
                    setAutocompleteStatus('');
                    if (nameField instanceof HTMLInputElement) {
                        nameField.value = selection.name || '';
                    }
                });
                resultsElement.append(button);
            });

            setAutocompleteStatus('');
            searchInput.setAttribute('aria-expanded', 'true');
            setFeedback(payload.detail_warning || `${results.length} hasil ditemukan. Pilih lokasi yang paling sesuai.`);
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') {
                return;
            }

            setAutocompleteStatus(error instanceof Error ? error.message : 'Pencarian lokasi gagal. Periksa koneksi lalu coba kembali.', true);
        }
    };

    const scheduleLocationSearch = () => {
        window.clearTimeout(searchDebounce);
        searchController?.abort();
        reverseController?.abort();
        resultsElement.replaceChildren();
        selection = null;
        confirmButton.disabled = true;

        if (!(searchInput instanceof HTMLInputElement) || searchInput.value.trim().length < 1) {
            setAutocompleteStatus('');
            return;
        }

        setAutocompleteStatus('Menunggu pencarian…', false, true);
        searchDebounce = window.setTimeout(searchLocations, 400);
    };

    searchInput?.addEventListener('input', scheduleLocationSearch);
    searchButton?.addEventListener('click', () => {
        window.clearTimeout(searchDebounce);
        searchLocations();
    });
    searchInput?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            window.clearTimeout(searchDebounce);
            searchLocations();
        }
        if (event.key === 'Escape') {
            resultsElement.replaceChildren();
            setAutocompleteStatus('');
        }
    });

    confirmButton?.addEventListener('click', async () => {
        if (!selection || !(addressField instanceof HTMLTextAreaElement)
            || !(nameField instanceof HTMLInputElement)
            || !(latitudeField instanceof HTMLInputElement)
            || !(longitudeField instanceof HTMLInputElement)) {
            setFeedback('Pilih titik di peta terlebih dahulu.', true);
            return;
        }

        confirmButton.disabled = true;
        setFeedback('Mengambil alamat dari titik terpilih…', false, true);
        let address = selection.address;

        if (!address) {
            await resolveSelectionAddress(selection.latitude, selection.longitude);
            address = selection.address || selection.name || '';
        }

        nameField.value = selection.name || nameField.value || address;
        latitudeField.value = selection.latitude.toFixed(7);
        longitudeField.value = selection.longitude.toFixed(7);
        addressField.value = address;
        addressField.dispatchEvent(new Event('input', { bubbles: true }));
        if (locationSummary instanceof HTMLElement) {
            locationSummary.textContent = address
                ? `Alamat dan titik tersimpan: ${coordinates(selection.latitude, selection.longitude)}`
                : `Titik tersimpan: ${coordinates(selection.latitude, selection.longitude)}. Isi alamat secara manual.`;
        }

        if (address) {
            setFeedback(selection.detailWarning || 'Nama lokasi, alamat, dan titik berhasil dipilih.');
        }

        locationDialog.close();
    });
}
