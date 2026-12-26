export declare const FOOTER_OWNER: string;
export declare const FOOTER_OWNER_KEY: string;
export declare const FOOTER_SELECTOR: string;
export declare const FOOTER_ATTRIBUTE: string;
export declare const FOOTER_OWNER_ATTRIBUTE: string;
export declare const FOOTER_BASE_YEAR: number;

export declare function formatYuushiLabsCopyright(year: number): string;
export declare function yearFromDateHeader(header: unknown): number | null;
export declare function resolveServerYear(
    win: Window,
    doc: Document,
    fetchImpl?: ((input: string, init?: object) => Promise<unknown>) | null,
    fallbackYear?: number,
): Promise<number>;
export declare function findCopyrightElement(doc: Document): Element | null;
export declare function installYuushiLabsFooter(
    win: Window,
    doc: Document,
    deps?: {
        MutationObserver?: unknown;
        fetch?: ((input: string, init?: object) => Promise<unknown>) | null;
        now?: () => number;
        fallbackYear?: number;
    },
): () => void;
export declare function uninstallYuushiLabsFooter(doc: Document): void;
