import test from 'node:test';
import assert from 'node:assert/strict';
import {
    FOOTER_OWNER,
    FOOTER_OWNER_KEY,
    FOOTER_SELECTOR,
    formatYuushiLabsCopyright,
    installYuushiLabsFooter,
    resolveServerYear,
    uninstallYuushiLabsFooter,
    yearFromDateHeader,
} from '../src/client/footer/yuushi-labs-footer.js';

class FakeElement {
    constructor(tag) {
        this.tagName = tag.toUpperCase();
        this.attributes = new Map();
        this.children = [];
        this.parentNode = null;
        this.style = {};
        this.className = '';
        this._text = '';
    }

    get textContent() {
        if (this.children.length === 0) return this._text;
        return [this._text, ...this.children.map((child) => child.textContent)].filter(Boolean).join(' ');
    }

    set textContent(value) {
        this._text = String(value);
    }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    getAttribute(name) {
        return this.attributes.has(name) ? this.attributes.get(name) : null;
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
            if (node.matchesSelector && node.matchesSelector(selector)) return node;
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

    matchesSelector(selector) {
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
    constructor(href = 'https://panel.example.com/server/abc') {
        this.location = { href, origin: new URL(href).origin };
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

function responseWithDate(dateHeader) {
    return {
        headers: {
            get(name) {
                return String(name).toLowerCase() === 'date' ? dateHeader : null;
            },
        },
    };
}

function fetching(dateHeader, calls = []) {
    return (input, init) => {
        calls.push({ input, init });
        if (dateHeader instanceof Error) return Promise.reject(dateHeader);
        return Promise.resolve(responseWithDate(dateHeader));
    };
}

function createSignedInFooter(doc) {
    const wrapper = doc.createElement('div');
    const copyright = doc.createElement('p');
    const link = doc.createElement('a');
    link.setAttribute('href', 'https://pterodactyl.io');
    link.setAttribute('target', '_blank');
    link.textContent = 'Pterodactyl®';
    copyright.appendChild(link);
    const yearSpan = doc.createElement('span');
    yearSpan.textContent = '2026';
    const tail = doc.createElement('span');
    tail.textContent = '© 2015 -';
    copyright.appendChild(tail);
    copyright.appendChild(yearSpan);
    wrapper.appendChild(copyright);
    doc.body.appendChild(wrapper);

    return { wrapper, copyright };
}

function createGuestAuthCard(doc) {
    const card = doc.createElement('div');
    const copyright = doc.createElement('p');
    copyright.textContent = '© 2015 - 2026';
    const link = doc.createElement('a');
    link.setAttribute('href', 'https://pterodactyl.io');
    link.textContent = 'Pterodactyl Software';
    copyright.appendChild(link);
    card.appendChild(copyright);
    doc.body.appendChild(card);

    return { card, copyright };
}

async function settle() {
    await Promise.resolve();
    await Promise.resolve();
    await new Promise((resolve) => setTimeout(resolve, 0));
}

test('formatYuushiLabsCopyright shows 2026 up to 2026 and 2026-YYYY from 2027', () => {
    assert.equal(formatYuushiLabsCopyright(2025), 'Yuushi-Labs 2026');
    assert.equal(formatYuushiLabsCopyright(2026), 'Yuushi-Labs 2026');
    assert.equal(formatYuushiLabsCopyright(2027), 'Yuushi-Labs 2026-2027');
    assert.equal(formatYuushiLabsCopyright(2030), 'Yuushi-Labs 2026-2030');
    assert.equal(formatYuushiLabsCopyright(Number.NaN), 'Yuushi-Labs 2026');
});

test('yearFromDateHeader reads an HTTP Date header and rejects garbage', () => {
    assert.equal(yearFromDateHeader('Sat, 26 Dec 2026 02:48:55 GMT'), 2026);
    assert.equal(yearFromDateHeader('Tue, 02 Mar 2027 10:00:00 GMT'), 2027);
    assert.equal(yearFromDateHeader(''), null);
    assert.equal(yearFromDateHeader(null), null);
    assert.equal(yearFromDateHeader('not a date'), null);
});

test('resolveServerYear uses a same-origin HEAD Date header and falls back only on failure', async () => {
    const win = new FakeWindow('https://panel.example.com/server/abc');
    const calls = [];

    assert.equal(await resolveServerYear(win, new FakeDocument(), fetching('Tue, 02 Mar 2027 10:00:00 GMT', calls), 2026), 2027);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].input, 'https://panel.example.com/server/abc');
    assert.equal(calls[0].init.method, 'HEAD');
    assert.equal(calls[0].init.credentials, 'same-origin');

    assert.equal(await resolveServerYear(win, new FakeDocument(), fetching(new Error('offline')), 2026), 2026);
    assert.equal(await resolveServerYear(win, new FakeDocument(), fetching(null), 2026), 2026);
    assert.equal(await resolveServerYear(win, new FakeDocument(), null, 2026), 2026);
});

test('inserts the Yuushi-Labs line right below the signed-in Pterodactyl copyright', async () => {
    const doc = new FakeDocument();
    const { wrapper, copyright } = createSignedInFooter(doc);
    const win = new FakeWindow();
    const observers = createObservers();

    const stop = installYuushiLabsFooter(win, doc, {
        MutationObserver: observers.FakeMutationObserver,
        fetch: fetching('Sat, 26 Dec 2026 02:48:55 GMT'),
        fallbackYear: 2026,
    });
    await settle();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(footers[0].getAttribute('data-yuushi-labs-footer'), '1');
    assert.equal(footers[0].getAttribute('data-owner'), 'discord-auth');
    assert.equal(footers[0].textContent, 'Yuushi-Labs 2026');
    assert.equal(wrapper.children[wrapper.children.indexOf(copyright) + 1], footers[0]);
    assert.equal(win[FOOTER_OWNER_KEY], FOOTER_OWNER);

    stop();
    assert.equal(doc.querySelectorAll(FOOTER_SELECTOR).length, 0);
});

test('shows 2026-YYYY when the server clock is in 2027 or later', async () => {
    const doc = new FakeDocument();
    createSignedInFooter(doc);
    const win = new FakeWindow();
    const observers = createObservers();

    const stop = installYuushiLabsFooter(win, doc, {
        MutationObserver: observers.FakeMutationObserver,
        fetch: fetching('Mon, 04 Jan 2027 00:00:00 GMT'),
        fallbackYear: 2026,
    });
    await settle();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(footers[0].textContent, 'Yuushi-Labs 2026-2027');
    stop();
});

test('also inserts on the guest sign-in card (AuthCard footer)', async () => {
    const doc = new FakeDocument();
    const { card, copyright } = createGuestAuthCard(doc);
    const win = new FakeWindow('https://panel.example.com/auth/login');
    const observers = createObservers();

    const stop = installYuushiLabsFooter(win, doc, {
        MutationObserver: observers.FakeMutationObserver,
        fetch: fetching('Sat, 26 Dec 2026 02:48:55 GMT'),
        fallbackYear: 2026,
    });
    await settle();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(footers[0].textContent, 'Yuushi-Labs 2026');
    assert.equal(card.children[card.children.indexOf(copyright) + 1], footers[0]);
    stop();
});

test('yields to another extension that declared ownership and rendered the line', async () => {
    const doc = new FakeDocument();
    createSignedInFooter(doc);
    const other = doc.createElement('p');
    other.setAttribute('data-yuushi-labs-footer', '1');
    other.setAttribute('data-owner', 'pterodactyl-ja');
    other.textContent = 'Yuushi-Labs 2026';
    doc.body.appendChild(other);

    const win = new FakeWindow();
    win[FOOTER_OWNER_KEY] = 'pterodactyl-ja';
    const observers = createObservers();

    const stop = installYuushiLabsFooter(win, doc, {
        MutationObserver: observers.FakeMutationObserver,
        fetch: fetching('Sat, 26 Dec 2026 02:48:55 GMT'),
        fallbackYear: 2026,
    });
    await settle();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(footers[0], other);
    assert.equal(footers[0].getAttribute('data-owner'), 'pterodactyl-ja');
    assert.equal(win[FOOTER_OWNER_KEY], 'pterodactyl-ja');
    assert.equal(observers.list.filter((observer) => observer.active).length, 0);
    stop();
});

test('takes over when another extension declared ownership but never rendered a line', async () => {
    const doc = new FakeDocument();
    createSignedInFooter(doc);
    const win = new FakeWindow();
    win[FOOTER_OWNER_KEY] = 'self-serve';
    const observers = createObservers();

    const stop = installYuushiLabsFooter(win, doc, {
        MutationObserver: observers.FakeMutationObserver,
        fetch: fetching('Sat, 26 Dec 2026 02:48:55 GMT'),
        fallbackYear: 2026,
    });
    await settle();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(footers[0].getAttribute('data-owner'), 'discord-auth');
    assert.equal(win[FOOTER_OWNER_KEY], 'discord-auth');
    stop();
});

test('never duplicates the line when installed twice or when the footer re-renders', async () => {
    const doc = new FakeDocument();
    const { wrapper, copyright } = createSignedInFooter(doc);
    const win = new FakeWindow();
    const observers = createObservers();
    const deps = {
        MutationObserver: observers.FakeMutationObserver,
        fetch: fetching('Sat, 26 Dec 2026 02:48:55 GMT'),
        fallbackYear: 2026,
    };

    installYuushiLabsFooter(win, doc, deps);
    installYuushiLabsFooter(win, doc, deps);
    await settle();

    assert.equal(doc.querySelectorAll(FOOTER_SELECTOR).length, 1);
    assert.equal(observers.list.filter((observer) => observer.active).length, 1);

    // The SPA replaces the footer on navigation: the observer puts the line back once.
    const newCopyright = doc.createElement('p');
    newCopyright.textContent = 'Pterodactyl © 2015 - 2026';
    while (wrapper.children.length > 0) wrapper.removeChild(wrapper.children[0]);
    wrapper.appendChild(newCopyright);
    observers.trigger();
    observers.trigger();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(wrapper.children[wrapper.children.indexOf(newCopyright) + 1], footers[0]);
    assert.equal(copyright.parentNode, null);

    uninstallYuushiLabsFooter(doc);
    assert.equal(doc.querySelectorAll(FOOTER_SELECTOR).length, 0);
    assert.equal(observers.list.filter((observer) => observer.active).length, 0);
    assert.ok(win.removedListeners.includes('popstate'));
});

test('re-checks right before inserting and yields if another footer appeared in the meantime', async () => {
    const doc = new FakeDocument();
    createSignedInFooter(doc);
    const win = new FakeWindow();
    const observers = createObservers();

    let releaseFetch;
    const pendingFetch = () =>
        new Promise((resolve) => {
            releaseFetch = () => resolve(responseWithDate('Sat, 26 Dec 2026 02:48:55 GMT'));
        });

    const stop = installYuushiLabsFooter(win, doc, {
        MutationObserver: observers.FakeMutationObserver,
        fetch: pendingFetch,
        fallbackYear: 2026,
    });

    // Another extension finishes first while the HEAD request is still pending.
    const other = doc.createElement('p');
    other.setAttribute('data-yuushi-labs-footer', '1');
    other.setAttribute('data-owner', 'pterodactyl-ja');
    other.textContent = 'Yuushi-Labs 2026';
    doc.body.appendChild(other);
    win[FOOTER_OWNER_KEY] = 'pterodactyl-ja';

    releaseFetch();
    await settle();

    const footers = doc.querySelectorAll(FOOTER_SELECTOR);
    assert.equal(footers.length, 1);
    assert.equal(footers[0], other);
    assert.equal(win[FOOTER_OWNER_KEY], 'pterodactyl-ja');
    stop();
});
