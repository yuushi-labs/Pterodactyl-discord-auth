import { http } from '@pterodactyl/sdk';

export interface AccountStatus {
    linked: boolean;
    discord_id: string | null;
    discord_username: string | null;
    discord_avatar: string | null;
    linked_at: string | null;
    enabled: boolean;
    configured: boolean;
}

export interface AdminSettings {
    enabled: boolean;
    login_trigger: 'button' | 'auto';
    allow_registration: boolean;
    require_verified_email: boolean;
    allow_link_flow: boolean;
    allowed_guild_ids: string[];
}

export interface AdminLinkRow {
    discord_id: string;
    discord_username: string | null;
    discord_avatar: string | null;
    linked_at: string | null;
    user: {
        id: number;
        uuid: string;
        username: string;
        email: string;
        root_admin: boolean;
    } | null;
}

export interface AdminOverview {
    environment: {
        client_id: boolean;
        client_secret: boolean;
        redirect_uri_override: boolean;
        configured: boolean;
    };
    redirect_uri: string;
    settings: AdminSettings;
    links: AdminLinkRow[];
    total_links: number;
}

/** The panel renders the current CSRF token in <meta name="csrf-token">. */
export function csrfHeaders(): Record<string, string> {
    if (typeof document === 'undefined') return {};
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    return token ? { 'X-CSRF-TOKEN': token } : {};
}

export async function fetchAccountStatus(): Promise<AccountStatus> {
    const response = await http.get('/api/client/extensions/discord-auth/status');
    return response.data as AccountStatus;
}

export async function unlinkMyDiscord(): Promise<void> {
    await http.post('/discord-auth/unlink', null, { headers: csrfHeaders() });
}

export async function fetchAdminOverview(): Promise<AdminOverview> {
    const response = await http.get('/api/admin/extensions/discord-auth/overview', { headers: csrfHeaders() });
    return response.data as AdminOverview;
}

export async function saveAdminSettings(settings: AdminSettings): Promise<void> {
    await http.patch('/api/admin/extensions/discord-auth/settings', { settings }, { headers: csrfHeaders() });
}

export async function deleteAdminLink(discordId: string): Promise<void> {
    await http.delete(`/api/admin/extensions/discord-auth/links/${encodeURIComponent(discordId)}`, { headers: csrfHeaders() });
}
