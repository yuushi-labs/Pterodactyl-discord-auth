/**
 * Small pure helpers shared by the admin and account screens (and covered by unit tests).
 */

const SNOWFLAKE_PATTERN = /^[0-9]{17,20}$/;

/**
 * Parse the "allowed guild IDs" textarea: any mix of newlines, spaces and commas is
 * accepted; every token must be a 17-20 digit Discord snowflake.
 *
 * @param {unknown} text
 * @returns {{ valid: string[], invalid: string[] }}
 */
export function parseGuildIds(text) {
    const valid = [];
    const invalid = [];

    for (const token of String(text ?? '').split(/[\s,]+/)) {
        const value = token.trim();
        if (value === '') continue;

        if (SNOWFLAKE_PATTERN.test(value)) {
            if (!valid.includes(value)) valid.push(value);
        } else {
            invalid.push(value);
        }
    }

    return { valid, invalid };
}

/**
 * @param {unknown} ids
 * @returns {string}
 */
export function formatGuildIds(ids) {
    return Array.isArray(ids) ? ids.filter((id) => typeof id === 'string' || typeof id === 'number').join('\n') : '';
}

/**
 * @param {unknown} iso
 * @returns {string}
 */
export function formatDateTime(iso) {
    if (typeof iso !== 'string' || iso === '') return '—';

    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '—';

    try {
        return date.toLocaleString('ja-JP', { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' });
    } catch {
        return date.toISOString();
    }
}

/**
 * @param {unknown} value
 * @returns {string}
 */
export function formatDiscordId(value) {
    return typeof value === 'string' || typeof value === 'number' ? String(value) : '—';
}

export { SNOWFLAKE_PATTERN };
