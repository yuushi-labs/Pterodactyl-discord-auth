/**
 * Login page button for guests.
 *
 * The React slot (`auth.login.form.after`) renders the primary button. Panel v2 sends
 * `ui.views` / `ui.screens` only to signed-in users and never delivers view overrides to
 * guest pages, so as a safety net this module draws the same button directly into the
 * login form when the slot has not rendered it — always at most one button:
 *
 *  - it never injects while a `[data-discord-auth-login-button]` marker (slot or guest) exists;
 *  - when the slot later mounts, the fallback button is removed;
 *  - leaving `/auth/login` (client-side navigation) removes it again;
 *  - a MutationObserver and `popstate` listener watch for these changes and `stop()` cleans
 *    everything up (the arraylayout layer of Pterodactyl-ja uses the same approach).
 */

export const LOGIN_BUTTON_MARKER = 'discord-auth-login-button';
export const LOGIN_PATH = '/auth/login';
export const LOGIN_HREF = '/discord-auth/login';
export const DEFAULT_LOGIN_LABEL = 'Discord でログイン';
export const AUTO_REDIRECT_KEY = 'discord-auth-auto-redirect-at';
export const AUTO_REDIRECT_COOLDOWN_MS = 30000;

const MARKER_SELECTOR = `[data-${LOGIN_BUTTON_MARKER}]`;
const installed = new WeakMap();

/**
 * @param {unknown} pathname
 * @returns {boolean}
 */
export function isLoginPath(pathname) {
    return pathname === LOGIN_PATH || pathname === LOGIN_PATH + '/';
}

/**
 * Decide whether opening /auth/login should navigate straight to Discord.
 * `?local=1` is the explicit "password login" escape hatch (also used from our error page).
 *
 * @param {{ trigger?: unknown, pathname?: unknown, search?: unknown, hasUser?: unknown, lastAttemptAt?: number | null, now?: number }} input
 * @returns {boolean}
 */
export function shouldAutoRedirect(input) {
    const { trigger, pathname, search, hasUser, lastAttemptAt, now } = input || {};
    if (trigger !== 'auto') return false;
    if (hasUser) return false;
    if (!isLoginPath(pathname)) return false;

    const params = new URLSearchParams(typeof search === 'string' ? search : '');
    if (params.has('local') || params.has('discord_error')) return false;

    const current = typeof now === 'number' ? now : Date.now();
    if (typeof lastAttemptAt === 'number' && Number.isFinite(lastAttemptAt) && current - lastAttemptAt < AUTO_REDIRECT_COOLDOWN_MS) {
        return false;
    }

    return true;
}

/**
 * @param {Document} doc
 * @returns {HTMLAnchorElement}
 */
export function createFallbackButton(doc, label = DEFAULT_LOGIN_LABEL) {
    const anchor = doc.createElement('a');
    anchor.setAttribute('href', LOGIN_HREF);
    anchor.setAttribute(`data-${LOGIN_BUTTON_MARKER}`, 'guest');
    anchor.className = 'discord-auth-login-fallback';
    anchor.textContent = label;

    const style = anchor.style || (anchor.style = {});
    style.display = 'flex';
    style.alignItems = 'center';
    style.justifyContent = 'center';
    style.gap = '0.5rem';
    style.marginTop = '1rem';
    style.padding = '0.85rem 1rem';
    style.borderRadius = '6px';
    style.background = '#5865F2';
    style.color = '#ffffff';
    style.fontWeight = '600';
    style.textDecoration = 'none';

    return anchor;
}

/**
 * @param {Document} doc
 * @returns {Element | null}
 */
export function findLoginForm(doc) {
    const password = doc.querySelector ? doc.querySelector('form input[type="password"]') : null;
    if (!password || typeof password.closest !== 'function') return null;

    return password.closest('form');
}

/**
 * @param {Document} doc
 * @returns {Element[]}
 */
function findMarkers(doc) {
    if (!doc.querySelectorAll) return [];

    return Array.from(doc.querySelectorAll(MARKER_SELECTOR));
}

/**
 * @param {Window} win
 * @param {string} key
 * @returns {number | null}
 */
function readAttempt(win, key) {
    try {
        const value = win.sessionStorage ? win.sessionStorage.getItem(key) : null;
        if (value === null || value === undefined || value === '') return null;
        const parsed = Number(value);

        return Number.isFinite(parsed) ? parsed : null;
    } catch {
        return null;
    }
}

/**
 * @param {Window} win
 * @param {string} key
 * @param {number} value
 */
function writeAttempt(win, key, value) {
    try {
        if (win.sessionStorage) win.sessionStorage.setItem(key, String(value));
    } catch {
        // Private mode or disabled storage: the cooldown simply does not apply.
    }
}

/**
 * Install the guest login button / auto-redirect watcher.
 *
 * @param {Window} win
 * @param {Document} doc
 * @param {{ enabled: boolean, loginTrigger?: string }} config
 * @param {{ label?: string, MutationObserver?: unknown, now?: () => number }} [deps]
 * @returns {() => void} cleanup function
 */
export function installGuestLoginButton(win, doc, config, deps = {}) {
    if (!win || !doc || !doc.body || !config || config.enabled !== true) {
        return () => {};
    }

    const existing = installed.get(doc);
    if (typeof existing === 'function') {
        existing();
    }

    const label = typeof deps.label === 'string' && deps.label !== '' ? deps.label : DEFAULT_LOGIN_LABEL;
    const trigger = config.loginTrigger === 'auto' ? 'auto' : 'button';
    const Observer = deps.MutationObserver || win.MutationObserver;
    const now = typeof deps.now === 'function' ? deps.now : () => Date.now();

    let stopped = false;
    let observer = null;
    let fallback = null;
    let redirected = false;
    /** @type {() => void} */
    let unwatch = () => {};

    const removeFallback = () => {
        if (!fallback) return;
        const node = fallback;
        fallback = null;
        if (typeof node.remove === 'function') {
            node.remove();
        } else if (node.parentNode && typeof node.parentNode.removeChild === 'function') {
            node.parentNode.removeChild(node);
        }
    };

    const hasUser = () => Boolean(win.PterodactylUser);

    const sync = () => {
        if (stopped) return;

        const pathname = String((win.location && win.location.pathname) || '');
        if (!isLoginPath(pathname) || hasUser()) {
            removeFallback();
            return;
        }

        const markers = findMarkers(doc);

        // Any slot marker means the React slot drew the button; drop our fallback.
        if (markers.some((element) => element.getAttribute(`data-${LOGIN_BUTTON_MARKER}`) === 'slot')) {
            removeFallback();
            return;
        }

        // Keep at most one guest fallback (ours or a stale duplicate from another load).
        const duplicates = markers.filter((element) => element !== fallback);
        if (duplicates.length > 0) {
            duplicates.forEach((element) => {
                if (typeof element.remove === 'function') element.remove();
            });
        }
        if (fallback && typeof doc.contains === 'function' && doc.contains(fallback)) {
            return;
        }

        if (typeof doc.contains === 'function' && fallback && !doc.contains(fallback)) {
            fallback = null;
        }

        if (!fallback) {
            const form = findLoginForm(doc);
            if (form) {
                fallback = createFallbackButton(doc, label);
                insertFallback(form, fallback);
            }
        }

        if (!redirected) {
            const search = String((win.location && win.location.search) || '');
            const attempt = shouldAutoRedirect({
                trigger,
                pathname,
                search,
                hasUser: hasUser(),
                lastAttemptAt: readAttempt(win, AUTO_REDIRECT_KEY),
                now: now(),
            });
            if (attempt) {
                redirected = true;
                writeAttempt(win, AUTO_REDIRECT_KEY, now());
                if (win.location && typeof win.location.assign === 'function') {
                    win.location.assign(LOGIN_HREF);
                }
            }
        }
    };

    const onPopState = () => sync();

    unwatch = () => {
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        if (typeof win.removeEventListener === 'function') {
            win.removeEventListener('popstate', onPopState);
        }
        removeFallback();
        installed.delete(doc);
    };

    const stop = () => {
        if (stopped) return;
        stopped = true;
        unwatch();
    };

    installed.set(doc, stop);

    if (typeof Observer === 'function') {
        observer = new Observer(() => sync());
        observer.observe(doc.body, { childList: true, subtree: true });
    }
    if (typeof win.addEventListener === 'function') {
        win.addEventListener('popstate', onPopState);
    }

    sync();

    return stop;
}

/**
 * Remove any guest fallback installed on this document.
 *
 * @param {Document} doc
 */
export function uninstallGuestLoginButton(doc) {
    const stop = installed.get(doc);
    if (typeof stop === 'function') stop();
}

/**
 * @param {Element} form
 * @param {Element} button
 */
function insertFallback(form, button) {
    const submit = form.querySelector ? form.querySelector('button[type="submit"]') : null;
    if (!submit) {
        form.appendChild(button);
        return;
    }

    // The classic login page wraps the submit button in its own block; place the fallback
    // right after that block. When the button sits directly in the form, follow it there.
    const container = submit.parentElement;
    if (!container || container === form) {
        form.insertBefore(button, submit.nextSibling || null);
        return;
    }

    const parent = container.parentElement;
    if (parent) {
        parent.insertBefore(button, container.nextSibling || null);
    } else {
        form.appendChild(button);
    }
}
