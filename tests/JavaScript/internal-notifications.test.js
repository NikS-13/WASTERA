import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeInternalNotifications } from '../../resources/js/internal-notifications.js';

class FakeElement {
    constructor(documentRef, tagName = 'div') {
        this.documentRef = documentRef;
        this.nodeType = 1;
        this.tagName = tagName.toUpperCase();
        this.attributes = new Map();
        this.children = [];
        this.dataset = {};
        this.listeners = new Map();
        this.parent = null;
        this.className = '';
        this.text = '';
    }

    get isConnected() {
        return this === this.documentRef.body || Boolean(this.parent?.isConnected);
    }

    get textContent() {
        return this.text + this.children.map((child) => child.textContent).join('');
    }

    set textContent(value) {
        this.text = String(value);
        this.children.forEach((child) => {
            child.parent = null;
        });
        this.children = [];
    }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    hasAttribute(name) {
        return this.attributes.has(name);
    }

    matches(selector) {
        return selector.split(',').some((part) => {
            const trimmed = part.trim();
            const classes = [...trimmed.matchAll(/\.([a-z-]+)/g)].map((match) => match[1]);
            const attributes = [...trimmed.matchAll(/\[([a-z-]+)\]/g)].map((match) => match[1]);
            return classes.every((className) => this.className.split(/\s+/).includes(className))
                && attributes.every((attribute) => this.hasAttribute(attribute));
        });
    }

    querySelectorAll(selector) {
        return this.children.flatMap((child) => [
            ...(child.matches(selector) ? [child] : []),
            ...child.querySelectorAll(selector),
        ]);
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    cloneNode(deep = false) {
        const clone = new FakeElement(this.documentRef, this.tagName);
        clone.attributes = new Map(this.attributes);
        clone.dataset = { ...this.dataset };
        clone.className = this.className;
        clone.text = this.text;

        if (deep) {
            this.children.forEach((child) => clone.append(child.cloneNode(true)));
        }

        return clone;
    }

    append(child) {
        child.parent = this;
        this.children.push(child);

        if (this.isConnected) {
            this.documentRef.notify({ addedNodes: [child], removedNodes: [] });
        }
    }

    remove() {
        if (!this.parent) {
            return;
        }

        const parent = this.parent;
        parent.children = parent.children.filter((child) => child !== this);
        this.parent = null;

        if (parent.isConnected) {
            this.documentRef.notify({ addedNodes: [], removedNodes: [this] });
        }
    }

    addEventListener(eventName, listener) {
        this.listeners.set(eventName, listener);
    }

    click() {
        this.listeners.get('click')?.();
    }
}

class FakeDocument {
    constructor() {
        this.observers = [];
        this.body = new FakeElement(this, 'body');
    }

    createElement(tagName) {
        return new FakeElement(this, tagName);
    }

    querySelectorAll(selector) {
        return this.body.querySelectorAll(selector);
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    notify(change) {
        this.observers.forEach((observer) => observer.callback([change]));
    }
}

class FakeWindow {
    constructor(documentRef) {
        this.documentRef = documentRef;
        this.nextTimerId = 1;
        this.timers = new Map();
        this.listeners = new Map();
        const windowRef = this;

        this.MutationObserver = class {
            constructor(callback) {
                this.callback = callback;
                this.active = true;
            }

            observe() {
                documentRef.observers.push(this);
            }

            disconnect() {
                this.active = false;
                documentRef.observers = documentRef.observers.filter((observer) => observer !== this);
            }
        };
        this.setTimeout = (callback, duration) => {
            const id = windowRef.nextTimerId++;
            windowRef.timers.set(id, { callback, duration });
            return id;
        };
        this.clearTimeout = (id) => windowRef.timers.delete(id);
    }

    addEventListener(eventName, listener) {
        this.listeners.set(eventName, listener);
    }

    fireTimeout(id) {
        const timer = this.timers.get(id);
        this.timers.delete(id);
        timer?.callback();
    }
}

const setup = () => {
    const documentRef = new FakeDocument();
    const windowRef = new FakeWindow(documentRef);
    const notifications = initializeInternalNotifications(documentRef, windowRef);

    return { documentRef, windowRef, notifications };
};

const alert = (documentRef, className, message, persistent = false) => {
    const notification = documentRef.createElement('div');
    notification.className = `internal-alert ${className}`;
    notification.setAttribute('role', className === 'is-error' ? 'alert' : 'status');
    if (persistent) {
        notification.setAttribute('data-persistent-notification', '');
    }
    notification.textContent = message;
    return notification;
};

test('success and information notifications dismiss after four seconds', () => {
    const { documentRef, windowRef } = setup();
    const success = alert(documentRef, 'is-success', 'Berhasil menyimpan data.');
    const info = alert(documentRef, 'is-warning', 'Informasi tersedia.');
    documentRef.body.append(success);
    documentRef.body.append(info);

    const timers = [...windowRef.timers.entries()];
    assert.deepEqual(timers.map(([, timer]) => timer.duration), [4000, 4000]);

    timers.forEach(([id]) => windowRef.fireTimeout(id));
    assert.equal(success.isConnected, false);
    assert.equal(info.isConnected, false);
});

test('error notifications wait six seconds and validation summaries remain until dismissed', () => {
    const { documentRef, windowRef } = setup();
    const error = alert(documentRef, 'is-error', 'Gagal menyimpan data.');
    const validation = alert(documentRef, 'is-error', 'Perbaiki data.', true);
    documentRef.body.append(error);
    documentRef.body.append(validation);

    const timer = [...windowRef.timers.entries()][0];
    assert.equal(timer[1].duration, 6000);
    assert.equal(windowRef.timers.size, 1);
    windowRef.fireTimeout(timer[0]);
    assert.equal(error.isConnected, false);
    assert.equal(validation.isConnected, true);

    validation.querySelector('[data-close-notification]').click();
    assert.equal(validation.isConnected, false);
});

test('manual dismissal and external removal clear the notification timer', () => {
    const { documentRef, windowRef } = setup();
    const notification = alert(documentRef, 'is-success', 'Selesai.');
    documentRef.body.append(notification);
    notification.querySelector('[data-close-notification]').click();
    assert.equal(notification.isConnected, false);
    assert.equal(windowRef.timers.size, 0);

    const removed = alert(documentRef, 'is-success', 'Dihapus.');
    documentRef.body.append(removed);
    removed.remove();
    assert.equal(windowRef.timers.size, 0);
});

test('repeated notifications are deduplicated and visible notifications are capped', () => {
    const { documentRef, windowRef } = setup();
    const first = alert(documentRef, 'is-success', 'Data tersimpan.');
    const duplicate = alert(documentRef, 'is-success', 'Data tersimpan.');
    documentRef.body.append(first);
    documentRef.body.append(duplicate);
    assert.equal(documentRef.querySelectorAll('.internal-alert.is-success').length, 1);
    assert.equal(windowRef.timers.size, 1);

    const additional = ['Satu.', 'Dua.', 'Tiga.'].map((message) => alert(documentRef, 'is-success', message));
    additional.forEach((notification) => documentRef.body.append(notification));
    assert.equal(windowRef.timers.size, 3);
    assert.equal(first.isConnected, false);
});

test('success toasts are manually dismissible and repeated toasts replace old timers', () => {
    const { documentRef, windowRef, notifications } = setup();
    notifications.showInternalSuccessToast('Tersimpan.');
    const first = documentRef.querySelector('[data-internal-success-toast]');
    const firstTimerId = [...windowRef.timers.keys()][0];
    assert.equal(windowRef.timers.get(firstTimerId).duration, 4000);

    notifications.showInternalSuccessToast('Tersimpan lagi.');
    const second = documentRef.querySelector('[data-internal-success-toast]');
    assert.equal(first.isConnected, false);
    assert.equal(windowRef.timers.has(firstTimerId), false);
    second.querySelector('[data-close-success-toast]').click();
    assert.equal(second.isConnected, false);
    assert.equal(windowRef.timers.size, 0);
});
