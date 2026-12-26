<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Services;

use Illuminate\Database\QueryException;
use Pterodactyl\Models\User;
use YuushiLabs\DiscordAuth\Data\DiscordProfile;
use YuushiLabs\DiscordAuth\Exceptions\DiscordLinkConflictException;
use YuushiLabs\DiscordAuth\Models\DiscordAuthLink;

/**
 * Creates, replaces and removes rows in `discord_auth_links`, enforcing the one Discord
 * account per Pterodactyl user and one Pterodactyl user per Discord account rules.
 */
final class DiscordAccountLinker
{
    /**
     * Link (or re-link) a Pterodactyl user to a Discord account.
     *
     * @throws DiscordLinkConflictException when the Discord account belongs to another user
     */
    public function link(int $userId, DiscordProfile $profile): DiscordAuthLink
    {
        if ($this->discordIdOwnedByAnotherUser($userId, $profile->id)) {
            throw new DiscordLinkConflictException();
        }

        try {
            return DiscordAuthLink::query()->updateOrCreate(
                ['user_id' => $userId],
                [
                    'discord_id' => $profile->id,
                    'discord_username' => $profile->username,
                    'discord_avatar' => $profile->avatarUrl,
                ],
            );
        } catch (QueryException $exception) {
            // A concurrent request linked the same Discord account first (unique index).
            if ($this->discordIdOwnedByAnotherUser($userId, $profile->id)) {
                throw new DiscordLinkConflictException();
            }

            throw $exception;
        }
    }

    /**
     * Link (or re-link) a Pterodactyl user to a Discord ID entered by an administrator.
     *
     * The Discord account has not signed in yet, so its username and avatar are cleared
     * when the ID changes; re-submitting the same ID keeps them as they are.
     *
     * @throws DiscordLinkConflictException when the Discord account belongs to another user
     */
    public function linkSnowflake(int $userId, string $discordId): DiscordAuthLink
    {
        if ($this->discordIdOwnedByAnotherUser($userId, $discordId)) {
            throw new DiscordLinkConflictException();
        }

        $existing = $this->linkForUser($userId);
        if ($existing !== null && $existing->discord_id === $discordId) {
            return $existing;
        }

        try {
            return DiscordAuthLink::query()->updateOrCreate(
                ['user_id' => $userId],
                [
                    'discord_id' => $discordId,
                    'discord_username' => null,
                    'discord_avatar' => null,
                ],
            );
        } catch (QueryException $exception) {
            // A concurrent request linked the same Discord account first (unique index).
            if ($this->discordIdOwnedByAnotherUser($userId, $discordId)) {
                throw new DiscordLinkConflictException();
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $pending
     *
     * @throws DiscordLinkConflictException
     */
    public function linkPending(int $userId, array $pending): DiscordAuthLink
    {
        $profile = DiscordProfile::fromPending($pending);
        if ($profile === null) {
            throw new DiscordLinkConflictException();
        }

        return $this->link($userId, $profile);
    }

    public function unlinkUser(int $userId): bool
    {
        return DiscordAuthLink::query()->where('user_id', $userId)->delete() > 0;
    }

    public function unlinkDiscordId(string $discordId): bool
    {
        return DiscordAuthLink::query()->where('discord_id', $discordId)->delete() > 0;
    }

    public function findUserByDiscordId(string $discordId): ?User
    {
        $link = DiscordAuthLink::query()->where('discord_id', $discordId)->first();
        if ($link === null) {
            return null;
        }

        $user = User::query()->find($link->user_id);

        return $user instanceof User ? $user : null;
    }

    public function linkForUser(int $userId): ?DiscordAuthLink
    {
        return DiscordAuthLink::query()->where('user_id', $userId)->first();
    }

    private function discordIdOwnedByAnotherUser(int $userId, string $discordId): bool
    {
        return DiscordAuthLink::query()
            ->where('discord_id', $discordId)
            ->where('user_id', '<>', $userId)
            ->exists();
    }
}
