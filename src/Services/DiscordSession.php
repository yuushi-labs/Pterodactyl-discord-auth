<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Services;

use Illuminate\Contracts\Session\Session;
use YuushiLabs\DiscordAuth\Support\SafeRedirect;

/**
 * Session buckets used by the Discord OAuth2 flow.
 *
 * - OAuth state: single pending authorization started at /discord-auth/login, consumed on
 *   the first callback hit (one-time, 10 minutes).
 * - Pending link: the minimal Discord profile kept while a guest signs in to link their
 *   Pterodactyl account (10 minutes). The Discord access token is never stored.
 * - Checkpoint intent: where to continue after the panel's two-factor checkpoint.
 */
final class DiscordSession
{
    public const TTL_SECONDS = 600;

    private const OAUTH = 'discord_auth.oauth';

    private const PENDING_LINK = 'discord_auth.pending_link';

    private const CHECKPOINT_INTENT = 'discord_auth.checkpoint_intent';

    private const CHECKPOINT_REDIRECT = 'discord_auth.checkpoint_redirect';

    public function __construct(private readonly Session $session) {}

    /** @param array<string, mixed> $payload */
    public function putOAuth(array $payload): void
    {
        $this->session->put(self::OAUTH, [...$payload, 'expires_at' => time() + self::TTL_SECONDS]);
    }

    /** @return array<string, mixed>|null */
    public function pullOAuth(): ?array
    {
        $value = $this->session->get(self::OAUTH);
        $this->session->forget(self::OAUTH);

        return is_array($value) && ! $this->expired($value) ? $value : null;
    }

    /** @param array<string, mixed> $pending */
    public function putPendingLink(array $pending): void
    {
        $this->session->put(self::PENDING_LINK, [...$pending, 'expires_at' => time() + self::TTL_SECONDS]);
    }

    /** @return array<string, mixed>|null */
    public function pendingLink(): ?array
    {
        $value = $this->session->get(self::PENDING_LINK);
        if (! is_array($value) || $this->expired($value)) {
            $this->forgetPendingLink();

            return null;
        }

        return $value;
    }

    public function forgetPendingLink(): void
    {
        $this->session->forget(self::PENDING_LINK);
    }

    public function setCheckpointIntent(string $intent, ?string $redirect = null): void
    {
        $this->session->put(self::CHECKPOINT_INTENT, $intent === 'link' ? 'link' : 'login');
        $this->session->put(self::CHECKPOINT_REDIRECT, $redirect === null ? null : SafeRedirect::local($redirect));
    }

    public function checkpointIntent(): string
    {
        return $this->session->get(self::CHECKPOINT_INTENT) === 'link' ? 'link' : 'login';
    }

    public function checkpointRedirect(): ?string
    {
        $value = $this->session->get(self::CHECKPOINT_REDIRECT);

        return SafeRedirect::local($value);
    }

    public function forgetCheckpointIntent(): void
    {
        $this->session->forget(self::CHECKPOINT_INTENT);
        $this->session->forget(self::CHECKPOINT_REDIRECT);
    }

    /** @param array<string, mixed> $value */
    private function expired(array $value): bool
    {
        $expiresAt = $value['expires_at'] ?? null;

        return ! is_int($expiresAt) || $expiresAt < time();
    }
}
