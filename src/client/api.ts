import { http } from '@pterodactyl/sdk';

const ADMIN_BASE = '/api/admin/extensions/discord-auth';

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
    updated_at?: string | null;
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

/** A Pterodactyl user row returned by the admin user search, with their current Discord link. */
export interface AdminUserRow {
    id: number;
    uuid: string;
    username: string;
    email: string;
    name: string;
    root_admin: boolean;
    discord: {
        discord_id: string;
        discord_username: string | null;
        linked_at: string | null;
        updated_at: string | null;
    } | null;
}

export interface AdminUsersResponse {
    users: AdminUserRow[];
    total: number;
    limit: number;
}

export interface AdminLinkResult {
    linked: boolean;
    link: AdminLinkRow;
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
    const response = await http.get(`${ADMIN_BASE}/overview`, { headers: csrfHeaders() });
    return response.data as AdminOverview;
}

export async function saveAdminSettings(settings: AdminSettings): Promise<void> {
    await http.patch(`${ADMIN_BASE}/settings`, { settings }, { headers: csrfHeaders() });
}

/** Users matching the search text (username, email, name or linked Discord ID). */
export async function fetchAdminUsers(search: string): Promise<AdminUsersResponse> {
    const response = await http.get(`${ADMIN_BASE}/users`, {
        headers: csrfHeaders(),
        params: { search: search.trim() },
    });
    return response.data as AdminUsersResponse;
}

/**
 * Link a user to a Discord user ID, or replace their current link.
 * The panel binds User by uuid, so the user's uuid is sent in the path.
 */
export async function linkAdminUser(userUuid: string, discordId: string): Promise<AdminLinkResult> {
    const response = await http.put(
        `${ADMIN_BASE}/users/${encodeURIComponent(userUuid)}/link`,
        { discord_id: discordId },
        { headers: csrfHeaders() },
    );
    return response.data as AdminLinkResult;
}

/** Remove the Discord link of the given user (by uuid). */
export async function unlinkAdminUser(userUuid: string): Promise<void> {
    await http.delete(`${ADMIN_BASE}/users/${encodeURIComponent(userUuid)}/link`, { headers: csrfHeaders() });
}

export async function deleteAdminLink(discordId: string): Promise<void> {
    await http.delete(`${ADMIN_BASE}/links/${encodeURIComponent(discordId)}`, { headers: csrfHeaders() });
}
