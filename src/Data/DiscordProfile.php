<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Data;

use YuushiLabs\DiscordAuth\Support\Snowflake;

/**
 * The public profile of a Discord account from `GET /users/@me`.
 */
final readonly class DiscordProfile
{
    public const AVATAR_BASE_URL = 'https://cdn.discordapp.com/avatars/';

    public function __construct(
        public string $id,
        public string $username,
        public ?string $globalName,
        public ?string $email,
        public bool $verified,
        public ?string $avatarUrl,
    ) {}

    /**
     * Build a profile from the Discord API response, validating the fields we rely on.
     *
     * @param  array<mixed>  $data
     */
    public static function fromApiResponse(array $data): ?self
    {
        $id = $data['id'] ?? null;
        $username = $data['username'] ?? null;
        if (! Snowflake::valid($id) || ! is_string($username) || trim($username) === '') {
            return null;
        }

        $globalName = $data['global_name'] ?? null;
        $email = $data['email'] ?? null;
        $avatar = $data['avatar'] ?? null;
        $cleanEmail = is_string($email) ? mb_strtolower(trim($email)) : null;

        return new self(
            id: $id,
            username: self::clean($username, 100) ?? $username,
            globalName: is_string($globalName) ? self::clean($globalName, 100) : null,
            email: $cleanEmail !== null && filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) !== false ? $cleanEmail : null,
            verified: ($data['verified'] ?? false) === true,
            avatarUrl: is_string($avatar) && preg_match('/^[a-zA-Z0-9_]+$/', $avatar) === 1 ? self::avatarUrl($id, $avatar) : null,
        );
    }

    /**
     * Rebuild a profile from the pending-link session entry (no email verification flag
     * or access token is kept there).
     *
     * @param  array<string, mixed>  $pending
     */
    public static function fromPending(array $pending): ?self
    {
        $id = $pending['discord_id'] ?? null;
        $username = $pending['discord_username'] ?? null;
        if (! Snowflake::valid($id) || ! is_string($username) || trim($username) === '') {
            return null;
        }

        $avatarUrl = $pending['discord_avatar'] ?? null;

        return new self(
            id: $id,
            username: $username,
            globalName: null,
            email: null,
            verified: false,
            avatarUrl: is_string($avatarUrl) && str_starts_with($avatarUrl, self::AVATAR_BASE_URL) ? $avatarUrl : null,
        );
    }

    public static function avatarUrl(string $id, string $hash): string
    {
        return self::AVATAR_BASE_URL.$id.'/'.$hash.'.png?size=128';
    }

    /** What to show as the user's display name (Discord's global name, else username). */
    public function displayName(): string
    {
        $name = $this->globalName !== null && trim($this->globalName) !== '' ? $this->globalName : $this->username;

        return self::clean($name, 191) ?? $this->username;
    }

    /** @return array{discord_id: string, discord_username: string, discord_email: string|null, discord_avatar: string|null} */
    public function toPendingArray(): array
    {
        return [
            'discord_id' => $this->id,
            'discord_username' => $this->username,
            'discord_email' => $this->email,
            'discord_avatar' => $this->avatarUrl,
        ];
    }

    private static function clean(string $value, int $maxLength): ?string
    {
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $value) ?? '');
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxLength);
    }
}
