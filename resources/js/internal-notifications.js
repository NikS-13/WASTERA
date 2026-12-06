const notificationSelector = '.internal-alert.is-success, .internal-alert.is-info, .internal-alert.is-warning, .internal-alert.is-error, [data-internal-success-toast]';

export const initializeInternalNotifications = (documentRef = document, windowRef = window) => {
    const timers = new Map();
    let observer = null;

    const isElement = (value) => value?.nodeType === 1;
    const messageFor = (notification) => {
        if (notification.dataset.notificationMessage) {
            return notification.dataset.notificationMessage.trim();
        }

        const copy = notification.cloneNode(true);
        copy.querySelectorAll('[data-close-notification], [data-close-success-toast]').forEach((button) => button.remove());

        return copy.textContent.trim();
    };
    const dismiss = (notification) => {
        const timer = timers.get(notification);

        if (timer !== undefined) {
            windowRef.clearTimeout(timer);
            timers.delete(notification);
        }

        notification.remove();
    };
    const manage = (notification) => {
        if (!isElement(notification) || !notification.isConnected || !notification.matches(notificationSelector)) {
            return;
        }

        const message = messageFor(notification);
        const isPersistent = notification.hasAttribute('data-persistent-notification');
        const duplicate = [...documentRef.querySelectorAll(notificationSelector)].find((candidate) => (
            candidate !== notification
            && isElement(candidate)
            && !candidate.hasAttribute('data-persistent-notification')
            && !isPersistent
            && messageFor(candidate) === message
        ));

        if (duplicate) {
            dismiss(duplicate);
        }

        if (!notification.querySelector('[data-close-notification], [data-close-success-toast]')) {
            const closeButton = documentRef.createElement('button');
            closeButton.type = 'button';
            closeButton.setAttribute('data-close-notification', '');
            closeButton.setAttribute('aria-label', 'Tutup notifikasi');
            closeButton.textContent = '×';
            closeButton.addEventListener('click', () => dismiss(notification));
            notification.append(closeButton);
        }

        if (isPersistent) {
            return;
        }

        const duration = notification.matches('.is-error') ? 6000 : 4000;
        timers.set(notification, windowRef.setTimeout(() => dismiss(notification), duration));

        while (timers.size > 3) {
            const oldest = timers.keys().next().value;

            if (!isElement(oldest) || oldest === notification) {
                break;
            }

            dismiss(oldest);
        }
    };
    const cleanupRemoved = (node) => {
        if (!isElement(node)) {
            return;
        }

        [node, ...node.querySelectorAll(notificationSelector)].forEach((notification) => {
            const timer = timers.get(notification);

            if (timer !== undefined) {
                windowRef.clearTimeout(timer);
                timers.delete(notification);
            }
        });
    };
    const manageAdded = (node) => {
        if (!isElement(node)) {
            return;
        }

        if (node.matches(notificationSelector)) {
            manage(node);
        }

        node.querySelectorAll(notificationSelector).forEach(manage);
    };

    documentRef.querySelectorAll(notificationSelector).forEach(manage);
    observer = new windowRef.MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.removedNodes.forEach(cleanupRemoved);
            mutation.addedNodes.forEach(manageAdded);
        });
    });
    observer.observe(documentRef.body, { childList: true, subtree: true });

    const showInternalSuccessToast = (message) => {
        documentRef.querySelectorAll('[data-internal-success-toast]').forEach(dismiss);

        const toast = documentRef.createElement('div');
        toast.className = 'internal-success-toast';
        toast.setAttribute('data-internal-success-toast', '');
        toast.dataset.notificationMessage = message;
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');
        toast.textContent = message;

        const closeButton = documentRef.createElement('button');
        closeButton.type = 'button';
        closeButton.setAttribute('aria-label', 'Tutup notifikasi');
        closeButton.setAttribute('data-close-success-toast', '');
        closeButton.textContent = '×';
        closeButton.addEventListener('click', () => dismiss(toast));
        toast.append(closeButton);
        documentRef.body.append(toast);
    };

    windowRef.addEventListener('pagehide', () => {
        observer?.disconnect();
        timers.forEach((timer) => windowRef.clearTimeout(timer));
        timers.clear();
    }, { once: true });

    return { showInternalSuccessToast };
};
