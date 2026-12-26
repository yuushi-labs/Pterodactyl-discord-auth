export type LoginTrigger = 'button' | 'auto';

export interface PublicConfig {
    readonly enabled: boolean;
    readonly loginTrigger: LoginTrigger;
}

export const DEFAULT_PUBLIC_CONFIG: Readonly<{ enabled: boolean; loginTrigger: LoginTrigger }>;

export function parsePublicConfig(config: unknown): { enabled: boolean; loginTrigger: LoginTrigger };
