/**
 * Yuushi-Labs copyright line shown under Pterodactyl's own "© 2015 - YYYY" footer.
 *
 * Shared protocol between the Yuushi-Labs extensions (Pterodactyl-ja, discord-auth,
 * self-serve) so that any number of enabled extensions renders exactly one line:
 *
 *  - `window.__yuushiLabsFooterOwner` holds the id of the extension that owns the line;
 *  - the rendered element carries `data-yuushi-labs-footer="1"` and `data-owner="<id>"`;
 *  - when another extension already declared ownership AND a
 *    `[data-yuushi-labs-footer="1"]` element exists, this module yields (does nothing);
 *  - otherwise it claims ownership and inserts right below the Pterodactyl copyright
 *    line (logged-in pages and the sign-in page alike), re-checking right before the
 *    insertion that nobody else has rendered the line in the meantime;
 *  - the year comes from the `Date` response header of a same-origin HEAD request (only
 *    when that fails does it fall back to the browser's clock): 2026 → "Yuushi-Labs 2026",
 *    2027 or later → "Yuushi-Labs 2026-YYYY".
 *
 * A MutationObserver and `popstate` listener keep the line in place across client-side
 * navigation (the panel's SPA replaces the footer on every route change).
 */

export const FOOTER_OWNER = 'discord-auth';
export const FOOTER_OWNER_KEY = '__yuushiLabsFooterOwner';
export const FOOTER_SELECTOR = '[data-yuushi-labs-footer="1"]';
export const FOOTER_ATTRIBUTE = 'data-yuushi-labs-footer';
export const FOOTER_OWNER_ATTRIBUTE = 'data-owner';
export const FOOTER_BASE_YEAR = 2026;

const installed = new WeakMap();

/**
 * "Yuushi-Labs 2026" up to 2026, "Yuushi-Labs 2026-YYYY" from 2027 on.
 *
 * @param {unknown} year
 * @returns {string}
 */
export function formatYuushiLabsCopyright(year) {
    const value = typeof year === 'number' && Number.isFinite(year) ? Math.trunc(year) : FOOTER_BASE_YEAR;

    return value >= FOOTER_BASE_YEAR + 1 ? `Yuushi-Labs ${FOOTER_BASE_YEAR}-${value}` : `Yuushi-Labs ${FOOTER_BASE_YEAR}`;
}

/**
 * Year of an HTTP `Date` header such as "Sat, 26 Dec 2026 02:48:55 GMT", or null when
 * the header is missing or unparseable.
 *
 * @param {unknown} header
 * @returns {number | null}
 */
export function yearFromDateHeader(header) {
    if (typeof header !== 'string' || header.trim() === '') return null;

    const time = Date.parse(header);
    if (!Number.isFinite(time)) return null;

    const year = new Date(time).getFullYear();

    return Number.isFinite(year) && year >= 2000 && year <= 9999 ? year : null;
}

/**
 * Ask the panel server for its clock (same-origin HEAD, `Date` header). Falls back to
 * the supplied/browser year only when the request fails or the header is unusable.
 *
 * @param {Window} win
 * @param {Document} _doc
 * @param {((input: string, init?: object) => Promise<{ headers?: { get(name: string): string | null } | null }>) | null} [fetchImpl]
 * @param {number} [fallbackYear]
 * @returns {Promise<number>}
 */
export async function resolveServerYear(win, _doc, fetchImpl, fallbackYear) {
    const localYear = typeof fallbackYear === 'number' && Number.isFinite(fallbackYear) ? Math.trunc(fallbackYear) : new Date().getFullYear();
    if (typeof fetchImpl !== 'function') return localYear;

    let url = '/';
    if (win && win.location) {
        if (typeof win.location.href === 'string' && win.location.href !== '') url = win.location.href;
        else if (typeof win.location.origin === 'string' && win.location.origin !== '') url = `${win.location.origin}/`;
    }

    try {
        const response = await fetchImpl(url, {
            method: 'HEAD',
            cache: 'no-store',
            credentials: 'same-origin',
        });
        const header = response && response.headers && typeof response.headers.get === 'function' ? response.headers.get('Date') : null;
        const year = yearFromDateHeader(header);

        return year !== null ? year : localYear;
    } catch {
        return localYear;
    }
}

/**
 * The Pterodactyl copyright line: the <p> around the link to pterodactyl.io that also
 * contains "2015". Covers both the signed-in footer (PageFooter) and the sign-in card
 * (AuthCard: "© 2015 - YYYY Pterodactyl Software").
 *
 * @param {Document} doc
 * @returns {Element | null}
 */
export function findCopyrightElement(doc) {
    if (!doc || typeof doc.querySelectorAll !== 'function') return null;

    const anchors = Array.from(doc.querySelectorAll('a[href]'));
    for (const anchor of anchors) {
        const href = String(anchor.getAttribute('href') || '');
        if (!/^https?:\/\/(?:www\.)?pterodactyl\.io(?:\/|$)/i.test(href)) continue;

        const block = typeof anchor.closest === 'function' ? anchor.closest('p') : null;
        if (block && String(block.textContent || '').includes('2015')) return block;
    }

    for (const block of Array.from(doc.querySelectorAll('p'))) {
        const text = String(block.textContent || '');
        if (text.includes('2015') && /pterodactyl/i.test(text)) return block;
    }

    return null;
}

/**
 * @param {Document} doc
 * @param {string} ownerId
 * @param {number} year
 * @returns {Element}
 */
function createFooterElement(doc, ownerId, year) {
    const element = doc.createElement('p');
    element.setAttribute(FOOTER_ATTRIBUTE, '1');
    element.setAttribute(FOOTER_OWNER_ATTRIBUTE, ownerId);
    element.textContent = formatYuushiLabsCopyright(year);
    element.className = 'yuushi-labs-footer';

    const style = element.style || (element.style = {});
    style.margin = '0.35rem 0 0';
    style.fontSize = '0.75rem';
    style.lineHeight = '1.4';
    style.textAlign = 'center';
    style.opacity = '0.8';

    return element;
}

/**
 * Install the footer watcher on this document.
 *
 * @param {Window} win
 * @param {Document} doc
 * @param {{ MutationObserver?: unknown, fetch?: ((input: string, init?: object) => Promise<unknown>) | null, now?: () => number, fallbackYear?: number }} [deps]
 * @returns {() => void} cleanup function
 */
export function installYuushiLabsFooter(win, doc, deps = {}) {
    if (!win || !doc) return () => {};

    const previous = installed.get(doc);
    if (typeof previous === 'function') previous();

    const ownerId = FOOTER_OWNER;
    const readOwner = () => (typeof win[FOOTER_OWNER_KEY] === 'string' ? win[FOOTER_OWNER_KEY] : '');
    const currentOwner = readOwner();
    const existing = typeof doc.querySelector === 'function' ? doc.querySelector(FOOTER_SELECTOR) : null;

    // Somebody already rendered the line: another extension (yield) or an earlier load
    // of this one. Never add a second one.
    if (existing) return () => {};

    // Another extension declared ownership AND its line is in the DOM: yield.
    if (currentOwner !== '' && currentOwner !== ownerId && existing !== null) return () => {};

    // Claim ownership (protocol: "未担当なら自分が担当宣言").
    win[FOOTER_OWNER_KEY] = ownerId;

    const Observer = deps.MutationObserver || win.MutationObserver;
    const localYear = typeof deps.now === 'function' ? new Date(deps.now()).getFullYear() : new Date().getFullYear();
    const fallbackYear = typeof deps.fallbackYear === 'number' ? deps.fallbackYear : localYear;
    const fetchImpl =
        typeof deps.fetch === 'function'
            ? deps.fetch
            : typeof win.fetch === 'function'
              ? win.fetch.bind(win)
              : typeof fetch === 'function'
                ? fetch
                : null;

    let stopped = false;
    let observer = null;
    let inserted = null;
    let year = null;

    const stop = () => {
        if (stopped) return;
        stopped = true;

        if (observer) {
            observer.disconnect();
            observer = null;
        }
        if (typeof win.removeEventListener === 'function') {
            win.removeEventListener('popstate', onPopState);
        }
        if (inserted && inserted.parentNode && typeof inserted.parentNode.removeChild === 'function') {
            inserted.parentNode.removeChild(inserted);
        }
        inserted = null;
        if (readOwner() === ownerId) {
            try {
                win[FOOTER_OWNER_KEY] = '';
            } catch {
                // A non-writable window property: ownership simply stays as it is.
            }
        }
        installed.delete(doc);
    };

    const onPopState = () => sync();

    const sync = () => {
        if (stopped || year === null) return;

        // Re-check right before inserting that no other extension rendered the line.
        const existingFooter = typeof doc.querySelector === 'function' ? doc.querySelector(FOOTER_SELECTOR) : null;
        if (existingFooter) {
            // Our own line is still there (e.g. the SPA moved nodes around): nothing to do.
            if (existingFooter === inserted) return;
            // Another owner's line exists: yield for good.
            stop();
            return;
        }
        if (readOwner() !== ownerId) {
            stop();
            return;
        }

        const block = findCopyrightElement(doc);
        if (!block || !block.parentNode) return;

        inserted = createFooterElement(doc, ownerId, year);
        block.parentNode.insertBefore(inserted, block.nextSibling || null);
    };

    const start = () => {
        if (stopped) return;

        if (typeof Observer === 'function') {
            observer = new Observer(() => sync());
            const target = doc.body || doc.documentElement || doc;
            if (target && typeof observer.observe === 'function') {
                observer.observe(target, { childList: true, subtree: true });
            }
        }
        if (typeof win.addEventListener === 'function') {
            win.addEventListener('popstate', onPopState);
        }
    };

    installed.set(doc, stop);

    if (doc.body) {
        start();
    } else if (typeof doc.addEventListener === 'function') {
        // Called before the body exists: wait for the document, then start watching.
        doc.addEventListener(
            'DOMContentLoaded',
            () => {
                if (!stopped) start();
            },
            { once: true },
        );
    } else {
        start();
    }

    Promise.resolve(resolveServerYear(win, doc, fetchImpl, fallbackYear))
        .then((resolved) => {
            if (stopped) return;
            if (readOwner() !== ownerId) {
                stop();
                return;
            }
            year = resolved;
            sync();
        })
        .catch(() => {
            if (stopped) return;
            if (readOwner() !== ownerId) {
                stop();
                return;
            }
            year = fallbackYear;
            sync();
        });

    return stop;
}

/**
 * Remove the watcher and the line it inserted (for tests and reloads).
 *
 * @param {Document} doc
 */
export function uninstallYuushiLabsFooter(doc) {
    const stop = installed.get(doc);
    if (typeof stop === 'function') stop();
}
