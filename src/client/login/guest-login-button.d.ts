import type { PublicConfig } from '../config.js';

export const LOGIN_BUTTON_MARKER: string;
export const LOGIN_PATH: string;
export const LOGIN_HREF: string;
export const DEFAULT_LOGIN_LABEL: string;
export const AUTO_REDIRECT_KEY: string;
export const AUTO_REDIRECT_COOLDOWN_MS: number;

export function isLoginPath(pathname: unknown): boolean;

export interface AutoRedirectInput {
    trigger?: unknown;
    pathname?: unknown;
    search?: unknown;
    hasUser?: unknown;
    lastAttemptAt?: number | null;
    now?: number;
}

export function shouldAutoRedirect(input: AutoRedirectInput): boolean;

export function createFallbackButton(doc: Document, label?: string): HTMLAnchorElement;
export function findLoginForm(doc: Document): Element | null;

export function installGuestLoginButton(
    win: Window,
    doc: Document,
    config: PublicConfig,
    deps?: { label?: string; MutationObserver?: unknown; now?: () => number },
): () => void;

export function uninstallGuestLoginButton(doc: Document): void;
