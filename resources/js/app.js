import '../css/user-guide.css';
import '../css/public-education.css';
import './user-guide.js';
import './public-education.js';

document.addEventListener('click', (event) => {
    const printButton = event.target.closest('[data-print-page]');

    if (printButton) {
        event.preventDefault();
        window.print();
    }
});

const restorePublicImlLinks = () => {
    document.querySelectorAll('[data-public-iml-print][data-pending="1"]').forEach((link) => {
        delete link.dataset.pending;
        link.removeAttribute('aria-disabled');
        link.removeAttribute('aria-busy');
        link.textContent = link.dataset.label || 'Cetak IML';
    });
};

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const printLink = event.target.closest('[data-public-iml-print]');

    if (!(printLink instanceof HTMLAnchorElement)) {
        return;
    }

    if (printLink.dataset.pending === '1') {
        event.preventDefault();

        return;
    }

    printLink.dataset.pending = '1';
    printLink.setAttribute('aria-disabled', 'true');
    printLink.setAttribute('aria-busy', 'true');
    printLink.textContent = 'Membuka PDF IML...';
}, true);

window.addEventListener('focus', restorePublicImlLinks);

const tabAuthContextKey = 'wastera.tab-auth-context';
const tabAuthContextMeta = document.querySelector('meta[name="tab-auth-context"]')?.content;
let tabAuthContext = null;

try {
    if (tabAuthContextMeta) {
        sessionStorage.setItem(tabAuthContextKey, tabAuthContextMeta);
    }

    tabAuthContext = sessionStorage.getItem(tabAuthContextKey);
} catch (error) {
    console.error('Tab authentication context could not be stored.', error);
    tabAuthContext = tabAuthContextMeta ?? null;
}

const isValidTabAuthContext = (context) => typeof context === 'string'
    && /^[aw][0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(context);

const isWorkspaceAuthDestination = (destination) => /^\/internal(?:\/|$)/.test(destination.pathname);

const replyWithTabAuthContext = (event) => {
    if (event.data?.type === 'get-tab-auth-context') {
        let context = null;

        try {
            context = sessionStorage.getItem(tabAuthContextKey);
        } catch (error) {
            console.error('Tab authentication context could not be read.', error);
        }

        event.ports[0]?.postMessage({
            context: isValidTabAuthContext(context) ? context : null,
        });
    }
};

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', replyWithTabAuthContext);
}

void (async () => {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        console.warn('Per-tab authentication is using URL context fallback because Service Worker support is unavailable.');

        return;
    }

    try {
        await navigator.serviceWorker.register('/tab-auth-service-worker.js', {
            scope: '/',
            updateViaCache: 'none',
        });

        if (!navigator.serviceWorker.controller) {
            await new Promise((resolve) => {
                const timeout = window.setTimeout(resolve, 5000);
                navigator.serviceWorker.addEventListener('controllerchange', () => {
                    window.clearTimeout(timeout);
                    resolve();
                }, { once: true });
            });
        }

        const controller = navigator.serviceWorker.controller;

        if (!controller) {
            console.warn('Per-tab authentication is using URL context fallback because the Service Worker did not take control.');

            return;
        }

        const channel = new MessageChannel();
        const contextRegistered = new Promise((resolve) => {
            const timeout = window.setTimeout(() => resolve(false), 3000);
            channel.port1.onmessage = () => {
                window.clearTimeout(timeout);
                resolve(true);
            };
        });

        controller.postMessage({
            type: 'set-tab-auth-context',
            context: isValidTabAuthContext(tabAuthContext) ? tabAuthContext : null,
        }, [channel.port2]);

        const isRegistered = await contextRegistered;

        if (!isRegistered) {
            console.warn('Per-tab authentication is using URL context fallback because the Service Worker did not register the tab context.');
        }
    } catch (error) {
        console.error('Tab authentication service worker registration failed.', error);
    }
})();

document.addEventListener('click', (event) => {
    if (
        event.defaultPrevented
        || event.button !== 0
        || event.metaKey
        || event.ctrlKey
        || event.shiftKey
        || event.altKey
        || !(event.target instanceof Element)
    ) {
        return;
    }

    const anchor = event.target.closest('a[href]');

    if (
        !(anchor instanceof HTMLAnchorElement)
        || anchor.hasAttribute('download')
        || anchor.target !== ''
        || anchor.getAttribute('href')?.startsWith('#')
    ) {
        return;
    }

    const destination = new URL(anchor.href);

    if (destination.origin !== window.location.origin) {
        return;
    }

    if (anchor.hasAttribute('data-open-internal-form')) {
        destination.searchParams.delete('context');

        if (tabAuthContext && isWorkspaceAuthDestination(destination) && !anchor.hasAttribute('data-new-auth-context')) {
            destination.searchParams.set('context', tabAuthContext);
        }

        anchor.href = destination.href;

        return;
    }

    event.preventDefault();
    destination.searchParams.delete('context');

    if (tabAuthContext && isWorkspaceAuthDestination(destination) && !anchor.hasAttribute('data-new-auth-context')) {
        destination.searchParams.set('context', tabAuthContext);
    }

    window.location.assign(destination.href);
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (
        event.defaultPrevented
        || !(form instanceof HTMLFormElement)
        || form.hasAttribute('data-local-form')
        || form.dataset.asyncInternalAction === '1'
        || (form.hasAttribute('data-confirm') && form.dataset.confirmBypass !== '1')
        || form.target !== ''
    ) {
        return;
    }

    const destination = new URL(form.action || window.location.href);

    if (destination.origin !== window.location.origin) {
        return;
    }

    event.preventDefault();

    if (tabAuthContext && !form.querySelector('input[name="context"]')) {
        const contextInput = document.createElement('input');
        contextInput.type = 'hidden';
        contextInput.name = 'context';
        contextInput.value = tabAuthContext;
        form.append(contextInput);
    }

    destination.searchParams.delete('context');

    if (tabAuthContext && isWorkspaceAuthDestination(destination)) {
        destination.searchParams.set('context', tabAuthContext);
    }

    form.action = destination.href;
    HTMLFormElement.prototype.submit.call(form);
}, true);

const menuToggle = document.querySelector('.menu-toggle');
const primaryNavigation = document.querySelector('.primary-nav');

if (menuToggle instanceof HTMLButtonElement && primaryNavigation instanceof HTMLElement) {
    const mobileNavigation = window.matchMedia('(max-width: 1200px)');
    const setNavigationOpen = (isOpen) => {
        menuToggle.setAttribute('aria-expanded', String(isOpen));
        menuToggle.setAttribute('aria-label', isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
        primaryNavigation.classList.toggle('is-open', isOpen);
    };

    menuToggle.addEventListener('click', () => {
        const isExpanded = menuToggle.getAttribute('aria-expanded') === 'true';
        setNavigationOpen(!isExpanded);
    });

    primaryNavigation.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (link && mobileNavigation.matches) {
            setNavigationOpen(false);
        }
    });

    document.addEventListener('click', (event) => {
        if (!mobileNavigation.matches
            || menuToggle.getAttribute('aria-expanded') !== 'true'
            || !(event.target instanceof Node)
            || primaryNavigation.contains(event.target)
            || menuToggle.contains(event.target)) {
            return;
        }

        setNavigationOpen(false);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape'
            || menuToggle.getAttribute('aria-expanded') !== 'true') {
            return;
        }

        setNavigationOpen(false);
        menuToggle.focus();
    });

    window.addEventListener('resize', () => {
        if (!mobileNavigation.matches) {
            setNavigationOpen(false);
        }
    });
}

const passwordToggle = document.querySelector('.password-toggle');
const passwordInput = document.querySelector('#login-password');

if (passwordToggle instanceof HTMLButtonElement && passwordInput instanceof HTMLInputElement) {
    passwordToggle.addEventListener('click', () => {
        const shouldShow = passwordInput.type === 'password';
        passwordInput.type = shouldShow ? 'text' : 'password';
        passwordToggle.textContent = shouldShow ? 'Sembunyikan' : 'Lihat';
        passwordToggle.setAttribute('aria-label', shouldShow ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        passwordToggle.setAttribute('aria-pressed', String(shouldShow));
    });
}

const resendCountdown = document.querySelector('[data-resend-countdown]');
const resendButton = document.querySelector('[data-resend-button]');

if (resendCountdown instanceof HTMLElement && resendButton instanceof HTMLButtonElement) {
    let remainingSeconds = Number.parseInt(resendCountdown.dataset.seconds ?? '0', 10);

    const updateResendCountdown = () => {
        resendButton.disabled = remainingSeconds > 0;
        resendCountdown.textContent = remainingSeconds > 0
            ? `Kirim ulang tersedia dalam ${remainingSeconds} detik.`
            : 'Anda dapat meminta kode baru.';
    };

    updateResendCountdown();

    if (remainingSeconds > 0) {
        const countdownInterval = window.setInterval(() => {
            remainingSeconds -= 1;
            updateResendCountdown();

            if (remainingSeconds <= 0) {
                window.clearInterval(countdownInterval);
            }
        }, 1000);
    }
}

const revealSections = document.querySelectorAll('main > section');

if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches && 'IntersectionObserver' in window) {
    const revealObserver = new IntersectionObserver((entries, observer) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -32px 0px' });

    revealSections.forEach((section) => {
        section.classList.add('scroll-reveal');
        revealObserver.observe(section);
    });
}
