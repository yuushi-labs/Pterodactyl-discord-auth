export const SNOWFLAKE_PATTERN: RegExp;
export function parseGuildIds(text: unknown): { valid: string[]; invalid: string[] };
export function formatGuildIds(ids: unknown): string;
export function formatDateTime(iso: unknown): string;
export function formatDiscordId(value: unknown): string;
export function parseDiscordIdInput(value: unknown): { valid: boolean; value: string; error: string | null };
export function formatUserLabel(user: { username?: unknown; email?: unknown } | null | undefined): string;
