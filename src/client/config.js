/**
 * Public frontend configuration delivered in `ctx.config`.
 *
 * Only non-secret values marked `->frontend()->public()` in the PHP settings definition
 * reach visitors who are not signed in: whether Discord login is enabled, and which
 * login trigger the administrator selected.
 */

export const DEFAULT_PUBLIC_CONFIG = Object.freeze({
    enabled: false,
    loginTrigger: 'button',
});

/**
 * @param {unknown} config
 * @returns {{ enabled: boolean, loginTrigger: 'button' | 'auto' }}
 */
export function parsePublicConfig(config) {
    const source = config && typeof config === 'object' ? config : {};

    return {
        enabled: source.enabled === true,
        loginTrigger: source.login_trigger === 'auto' ? 'auto' : 'button',
    };
}
