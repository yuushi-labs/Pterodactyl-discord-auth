import test from 'node:test';
import assert from 'node:assert/strict';
import {
    AUTO_REDIRECT_KEY,
    LOGIN_HREF,
    installGuestLoginButton,
    isLoginPath,
    shouldAutoRedirect,
    uninstallGuestLoginButton,
} from '../src/client/login/guest-login-button.js';

class FakeElement {
    constructor(tag) {
        this.tagName = tag.toUpperCase();
        this.attributes = new Map();
        this.children = [];
        this.parentNode = null;
        this.style = {};
        this.textContent = '';
        this.className = '';
    }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    getAttribute(name) {
        return this.attributes.has(name) ? this.attributes.get(name) : null;
    }

    get parentElement() {
        return this.parentNode;
    }

    get nextSibling() {
        if (!this.parentNode) return null;
        const index = this.parentNode.children.indexOf(this);
        return index >= 0 && index < this.parentNode.children.length - 1 ? this.parentNode.children[index + 1] : null;
    }

    appendChild(child) {
        return this.insertBefore(child, null);
    }

    insertBefore(child, reference) {
        if (child.parentNode) child.parentNode.removeChild(child);
        child.parentNode = this;
        const index = reference ? this.children.indexOf(reference) : -1;
        if (index === -1) this.children.push(child);
        else this.children.splice(index, 0, child);
        return child;
    }

    removeChild(child) {
        const index = this.children.indexOf(child);
        if (index >= 0) {
            this.children.splice(index, 1);
            child.parentNode = null;
        }
        return child;
    }

    remove() {
        if (this.parentNode) this.parentNode.removeChild(this);
    }

    closest(selector) {
        let node = this;
        while (node) {
            if (node.matchesSelf && node.matchesSelf(selector)) return node;
            node = node.parentNode;
        }
        return null;
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] ?? null;
    }

    querySelectorAll(selector) {
        const found = [];
        const visit = (node) => {
            for (const child of node.children) {
                if (child.matchesSelector(selector)) found.push(child);
                visit(child);
            }
        };
        visit(this);
        return found;
    }

    contains(node) {
        let current = node;
        while (current) {
            if (current === this) return true;
            current = current.parentNode;
        }
        return false;
    }

    matchesSelf(selector) {
        return matchesCompound(this, selector);
    }

    matchesSelector(selector) {
        const parts = String(selector).trim().split(/\s+/);
        if (parts.length > 1) {
            const last = parts[parts.length - 1];
            if (!matchesCompound(this, last)) return false;
            let ancestor = this.parentNode;
            let remaining = parts.slice(0, -1);
            while (ancestor && remaining.length > 0) {
                if (matchesCompound(ancestor, remaining[remaining.length - 1])) remaining = remaining.slice(0, -1);
                ancestor = ancestor.parentNode;
            }
            return remaining.length === 0;
        }
        return matchesCompound(this, selector);
    }
}

function matchesCompound(element, compound) {
    let rest = String(compound).trim();
    const attributePattern = /\[([a-zA-Z0-9_-]+)(?:="([^"]*)")?\]/g;
    let match;
    while ((match = attributePattern.exec(rest)) !== null) {
        const value = element.getAttribute(match[1]);
        if (match[2] === undefined) {
            if (value === null) return false;
        } else if (value !== match[2]) {
            return false;
        }
    }
    rest = rest.replace(attributePattern, '');
    if (rest === '') return true;
    return element.tagName.toLowerCase() === rest.toLowerCase();
}

class FakeDocument extends FakeElement {
    constructor() {
        super('#document');
        this.body = new FakeElement('body');
        this.body.parentNode = this;
        this.children = [this.body];
    }

    createElement(tag) {
        return new FakeElement(tag);
    }
}

class FakeWindow {
    constructor(pathname = '/auth/login', search = '') {
        this.location = {
            pathname,
            search,
            assigned: null,
            assign(url) {
                this.assigned = url;
            },
        };
        const storage = new Map();
        this.sessionStorage = {
            getItem: (key) => (storage.has(key) ? storage.get(key) : null),
            setItem: (key, value) => storage.set(key, String(value)),
            __map: storage,
        };
        this.listeners = new Map();
        this.addedListeners = [];
        this.removedListeners = [];
    }

    addEventListener(name, callback) {
        this.listeners.set(name, callback);
        this.addedListeners.push(name);
    }

    removeEventListener(name) {
        this.listeners.delete(name);
        this.removedListeners.push(name);
    }
}

function createObservers() {
    const list = [];
    class FakeMutationObserver {
        constructor(callback) {
            this.callback = callback;
            this.active = false;
            this.observed = null;
            list.push(this);
        }

        observe(target) {
            this.active = true;
            this.observed = target;
        }

        disconnect() {
            this.active = false;
        }
    }

    const trigger = () => {
        for (const observer of list) {
            if (observer.active) observer.callback();
        }
    };

    return { FakeMutationObserver, trigger, list };
}

function createLoginPage() {
    const doc = new FakeDocument();
    const form = doc.createElement('form');
    const usernameField = doc.createElement('div');
    const passwordField = doc.createElement('div');
    const password = doc.createElement('input');
    password.setAttribute('type', 'password');
    passwordField.appendChild(password);
    const submitWrapper = doc.createElement('div');
    const submit = doc.createElement('button');
    submit.setAttribute('type', 'submit');
    submitWrapper.appendChild(submit);
    form.appendChild(usernameField);
    form.appendChild(passwordField);
    form.appendChild(submitWrapper);
    doc.body.appendChild(form);

    return { doc, form, submitWrapper, submit };
}

const enabledConfig = { enabled: true, loginTrigger: 'button' };

test('isLoginPath matches only /auth/login', () => {
    assert.equal(isLoginPath('/auth/login'), true);
    assert.equal(isLoginPath('/auth/login/'), true);
    assert.equal(isLoginPath('/auth/password'), false);
    assert.equal(isLoginPath('/auth/login/checkpoint'), false);
    assert.equal(isLoginPath(undefined), false);
});

test('shouldAutoRedirect honours trigger, escape hatch, user state and cooldown', () => {
    const base = { trigger: 'auto', pathname: '/auth/login', search: '', hasUser: false, lastAttemptAt: null, now: 1000000 };
    assert.equal(shouldAutoRedirect(base), true);
    assert.equal(shouldAutoRedirect({ ...base, trigger: 'button' }), false);
    assert.equal(shouldAutoRedirect({ ...base, pathname: '/auth/password' }), false);
    assert.equal(shouldAutoRedirect({ ...base, hasUser: true }), false);
    assert.equal(shouldAutoRedirect({ ...base, search: '?local=1' }), false);
    assert.equal(shouldAutoRedirect({ ...base, search: '?discord_error=cancelled' }), false);
    assert.equal(shouldAutoRedirect({ ...base, lastAttemptAt: 990000, now: 1000000 }), false);
    assert.equal(shouldAutoRedirect({ ...base, lastAttemptAt: 900000, now: 1000000 }), true);
    assert.equal(shouldAutoRedirect({ ...base, search: '?redirect=%2Fserver%2Fabc' }), true);
});

test('injects exactly one fallback button below the submit button', () => {
    const { doc, form, submitWrapper } = createLoginPage();
    const win = new FakeWindow();
    const { FakeMutationObserver } = createObservers();

    const stop = installGuestLoginButton(win, doc, enabledConfig, { MutationObserver: FakeMutationObserver });

    const markers = doc.querySelectorAll('[data-discord-auth-login-button]');
    assert.equal(markers.length, 1);
    assert.equal(markers[0].getAttribute('data-discord-auth-login-button'), 'guest');
    assert.equal(markers[0].getAttribute('href'), LOGIN_HREF);
    assert.equal(markers[0].textContent, 'Discord でログイン');
    assert.equal(form.children[form.children.indexOf(submitWrapper) + 1], markers[0]);

    stop();
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 0);
});

test('does nothing when disabled or on a non-login page', () => {
    const { doc } = createLoginPage();
    const win = new FakeWindow('/auth/password');
    const { FakeMutationObserver } = createObservers();

    installGuestLoginButton(win, doc, { enabled: false, loginTrigger: 'button' }, { MutationObserver: FakeMutationObserver });
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 0);

    const otherWin = new FakeWindow('/auth/password');
    const stop = installGuestLoginButton(otherWin, doc, enabledConfig, { MutationObserver: FakeMutationObserver });
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 0);
    stop();

    const userWin = new FakeWindow('/auth/login');
    userWin.PterodactylUser = { uuid: 'x' };
    const stopUser = installGuestLoginButton(userWin, doc, enabledConfig, { MutationObserver: FakeMutationObserver });
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 0);
    stopUser();
});

test('never duplicates the slot button and removes the fallback once the slot mounts', () => {
    const { doc } = createLoginPage();
    const slot = doc.createElement('a');
    slot.setAttribute('data-discord-auth-login-button', 'slot');
    doc.body.appendChild(slot);

    const win = new FakeWindow();
    const { FakeMutationObserver, trigger } = createObservers();
    const stop = installGuestLoginButton(win, doc, enabledConfig, { MutationObserver: FakeMutationObserver });
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]')[0].getAttribute('data-discord-auth-login-button'), 'slot');
    stop();

    const page = createLoginPage();
    const observers = createObservers();
    const stopSecond = installGuestLoginButton(new FakeWindow(), page.doc, enabledConfig, { MutationObserver: observers.FakeMutationObserver });
    assert.equal(page.doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);

    const lateSlot = page.doc.createElement('a');
    lateSlot.setAttribute('data-discord-auth-login-button', 'slot');
    page.doc.body.appendChild(lateSlot);
    observers.trigger();

    const remaining = page.doc.querySelectorAll('[data-discord-auth-login-button]');
    assert.equal(remaining.length, 1);
    assert.equal(remaining[0], lateSlot);
    stopSecond();
});

test('removes the fallback when navigating away from the login page', () => {
    const { doc } = createLoginPage();
    const win = new FakeWindow();
    const { FakeMutationObserver, trigger } = createObservers();
    const stop = installGuestLoginButton(win, doc, enabledConfig, { MutationObserver: FakeMutationObserver });
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);

    win.location.pathname = '/auth/password';
    trigger();
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 0);

    win.location.pathname = '/auth/login';
    trigger();
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);
    stop();
});

test('auto trigger redirects once and respects the cooldown, local=1 and user state', () => {
    const auto = { enabled: true, loginTrigger: 'auto' };

    const first = createLoginPage();
    const win = new FakeWindow();
    const observers = createObservers();
    const stop = installGuestLoginButton(win, first.doc, auto, { MutationObserver: observers.FakeMutationObserver, now: () => 500000 });
    assert.equal(win.location.assigned, '/discord-auth/login');
    assert.equal(win.sessionStorage.getItem(AUTO_REDIRECT_KEY), '500000');
    assert.equal(first.doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);
    stop();

    // Same session, inside the cooldown window: no second redirect.
    const second = createLoginPage();
    const win2 = new FakeWindow();
    win2.sessionStorage = win.sessionStorage;
    const observers2 = createObservers();
    const stop2 = installGuestLoginButton(win2, second.doc, auto, { MutationObserver: observers2.FakeMutationObserver, now: () => 505000 });
    assert.equal(win2.location.assigned, null);
    stop2();

    // Escape hatch: ?local=1 never redirects.
    const third = createLoginPage();
    const win3 = new FakeWindow('/auth/login', '?local=1');
    const observers3 = createObservers();
    const stop3 = installGuestLoginButton(win3, third.doc, auto, { MutationObserver: observers3.FakeMutationObserver, now: () => 900000 });
    assert.equal(win3.location.assigned, null);
    assert.equal(third.doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);
    stop3();

    // No redirect for a signed-in user.
    const fourth = createLoginPage();
    const win4 = new FakeWindow();
    win4.PterodactylUser = { uuid: 'x' };
    const observers4 = createObservers();
    const stop4 = installGuestLoginButton(win4, fourth.doc, auto, { MutationObserver: observers4.FakeMutationObserver, now: () => 900000 });
    assert.equal(win4.location.assigned, null);
    stop4();
});

test('re-installing replaces the previous observer and uninstall cleans everything up', () => {
    const { doc } = createLoginPage();
    const win = new FakeWindow();
    const observers = createObservers();

    installGuestLoginButton(win, doc, enabledConfig, { MutationObserver: observers.FakeMutationObserver });
    installGuestLoginButton(win, doc, enabledConfig, { MutationObserver: observers.FakeMutationObserver });

    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);
    assert.equal(observers.list.filter((observer) => observer.active).length, 1);

    uninstallGuestLoginButton(doc);
    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 0);
    assert.equal(observers.list.filter((observer) => observer.active).length, 0);
    assert.ok(win.removedListeners.includes('popstate'));
});

test('cleanup returned by install disconnects the observer', () => {
    const { doc } = createLoginPage();
    const win = new FakeWindow();
    const observers = createObservers();
    const stop = installGuestLoginButton(win, doc, enabledConfig, { MutationObserver: observers.FakeMutationObserver });
    stop();

    const marker = doc.createElement('a');
    marker.setAttribute('data-discord-auth-login-button', 'slot');
    doc.body.appendChild(marker);
    observers.trigger();

    assert.equal(doc.querySelectorAll('[data-discord-auth-login-button]').length, 1);
    assert.equal(observers.list.filter((observer) => observer.active).length, 0);
});
