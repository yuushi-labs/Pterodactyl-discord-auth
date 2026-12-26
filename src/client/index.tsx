import { definePterodactylExtension } from '@pterodactyl/sdk';
import { parsePublicConfig } from './config.js';
import DiscordLoginSlot from './login/DiscordLoginSlot';
import { installGuestLoginButton } from './login/guest-login-button.js';
import DiscordUserIdField, { type DiscordIdValues } from './fields/DiscordUserIdField';

export default definePterodactylExtension({
    setup({ config, slots, screens, forms }) {
        const parsed = parsePublicConfig(config);

        // "Discord でログイン" on /auth/login. Slots are registered on guest pages too; the
        // extension entry is delivered to guests because two settings are ->public().
        slots.register('auth.login.form.after', () => <DiscordLoginSlot config={parsed} />);

        // Fallback DOM button / auto-redirect for guest routes (no ui.views / ui.screens there).
        if (typeof window !== 'undefined' && typeof document !== 'undefined') {
            installGuestLoginButton(window, document, parsed);
        }

        // /panel/settings/discord (admin area) and /account/discord (account area).
        screens.register('admin-discord', () => import('./admin/AdminDiscordScreen'));
        screens.register('account-discord', () => import('./account/AccountDiscordScreen'));

        // "Discord ID" field in the admin user create/edit form.
        forms.extend<'admin.user', DiscordIdValues>('admin.user', DiscordUserIdField);
    },
});
