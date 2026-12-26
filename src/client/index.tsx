import { definePterodactylExtension } from '@pterodactyl/sdk';
import { parsePublicConfig } from './config.js';
import DiscordLoginSlot from './login/DiscordLoginSlot';
import { installGuestLoginButton } from './login/guest-login-button.js';
import DiscordUserIdField, { type DiscordIdValues } from './fields/DiscordUserIdField';
import { installYuushiLabsFooter } from './footer/yuushi-labs-footer.js';

export default definePterodactylExtension({
    setup({ config, slots, screens, forms }) {
        const parsed = parsePublicConfig(config);

        // "Discord でログイン" on /auth/login. Slots are registered on guest pages too; the
        // extension entry is delivered to guests because two settings are ->public().
        slots.register('auth.login.form.after', () => <DiscordLoginSlot config={parsed} />);

        // Fallback DOM button / auto-redirect for guest routes (no ui.views / ui.screens there).
        if (typeof window !== 'undefined' && typeof document !== 'undefined') {
            installGuestLoginButton(window, document, parsed);

            // "Yuushi-Labs 2026" below Pterodactyl's copyright line on every page (guests and
            // signed-in users alike). The other Yuushi-Labs extensions run the same protocol
            // and yield to whoever rendered the line first, so it is never shown twice.
            installYuushiLabsFooter(window, document);
        }

        // /panel/discord-auth (admin area) and /account/discord (account area).
        screens.register('admin-discord', () => import('./admin/AdminDiscordScreen'));
        screens.register('account-discord', () => import('./account/AccountDiscordScreen'));

        // "Discord ID" field in the admin user create/edit form.
        forms.extend<'admin.user', DiscordIdValues>('admin.user', DiscordUserIdField);
    },
});
