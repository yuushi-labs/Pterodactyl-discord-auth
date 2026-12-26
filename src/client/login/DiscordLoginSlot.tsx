import type { RouteSlotData, SlotComponentProps } from '@pterodactyl/sdk';
import type { PublicConfig } from '../config.js';

export function DiscordLogo({ size = 20 }: { size?: number }) {
    return (
        <svg width={size} height={size} viewBox='0 0 24 24' fill='currentColor' aria-hidden='true'>
            <path d='M20.317 4.369A19.79 19.79 0 0 0 15.443 3a.07.07 0 0 0-.074.035c-.211.375-.445.864-.609 1.249a18.27 18.27 0 0 0-5.52 0 12.6 12.6 0 0 0-.617-1.249.072.072 0 0 0-.074-.035 19.735 19.735 0 0 0-4.874 1.37.066.066 0 0 0-.03.026C.533 9.045-.32 13.579.099 18.057a.083.083 0 0 0 .032.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.027 14.3 14.3 0 0 0 1.226-1.994.076.076 0 0 0-.042-.106 13.1 13.1 0 0 1-1.872-.892.077.077 0 0 1-.008-.128c.126-.094.252-.192.372-.291a.074.074 0 0 1 .077-.01c3.927 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.009c.12.099.246.198.373.292a.077.077 0 0 1-.006.127 12.3 12.3 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.84 19.84 0 0 0 6.002-3.03.077.077 0 0 0 .032-.056c.5-5.177-.838-9.673-3.548-13.663a.06.06 0 0 0-.03-.027zM8.02 15.331c-1.182 0-2.157-1.085-2.157-2.419 0-1.333.956-2.418 2.157-2.418 1.21 0 2.176 1.095 2.157 2.418 0 1.334-.956 2.419-2.157 2.419zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.418 2.157-2.418 1.21 0 2.176 1.095 2.157 2.418 0 1.334-.947 2.419-2.157 2.419z' />
        </svg>
    );
}

export const discordButtonStyle = {
    display: 'flex',
    alignItems: 'center',
    justifyContent: 'center',
    gap: '0.5rem',
    width: '100%',
    padding: '0.85rem 1rem',
    borderRadius: '6px',
    background: '#5865F2',
    color: '#ffffff',
    fontWeight: 600,
    textDecoration: 'none',
    boxSizing: 'border-box',
} as const;

type Props = { config: PublicConfig } & Partial<SlotComponentProps<RouteSlotData>>;

/**
 * "Discord でログイン" inside the login form (`auth.login.form.after`).
 * Registered for guests too — the panel loads extension bundles on the sign-in pages
 * when the extension has at least one public frontend setting.
 */
export default function DiscordLoginSlot({ config }: Props) {
    if (!config.enabled) return null;

    return (
        <div data-discord-auth-login-button='slot' style={{ marginTop: '1rem' }}>
            <a href='/discord-auth/login' style={discordButtonStyle}>
                <DiscordLogo />
                <span>Discord でログイン</span>
            </a>
            {config.loginTrigger === 'auto' && (
                <p style={{ margin: '0.75rem 0 0', textAlign: 'center', fontSize: '0.75rem' }}>
                    <a href='/auth/login?local=1' style={{ color: 'inherit', opacity: 0.75 }}>
                        パスワードでログイン
                    </a>
                </p>
            )}
        </div>
    );
}
