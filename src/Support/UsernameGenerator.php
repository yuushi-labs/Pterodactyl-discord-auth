<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Support;

/**
 * Builds a Pterodactyl-safe username from a Discord username.
 *
 * Pterodactyl's Username rule accepts `^[a-z0-9]([\w\.-]+)[a-z0-9]$` (lower-case), so the
 * result always starts and ends with a letter or digit and is at least three characters.
 */
final class UsernameGenerator
{
    public const MAX_LENGTH = 24;

    public static function isValid(string $username): bool
    {
        return strlen($username) <= 191
            && preg_match('/^[a-z0-9][a-z0-9._-]+[a-z0-9]$/', $username) === 1;
    }

    /** Turn arbitrary text into the allowed character set. */
    public static function sanitize(string $value): string
    {
        $value = mb_strtolower(mb_trim($value));
        $value = preg_replace('/[^a-z0-9._-]+/', '_', $value) ?? '';
        $value = preg_replace('/^[^a-z0-9]+|[^a-z0-9]+$/', '', $value) ?? '';

        return self::trimLength($value, self::MAX_LENGTH);
    }

    /**
     * Pick a unique username for a new Discord-created account.
     *
     * @param  callable(string): bool  $exists  returns true when the username is already taken
     * @param  (callable(int, int): int)|null  $random  test seam for random_int
     */
    public static function suggest(string $discordUsername, string $discordId, callable $exists, ?callable $random = null): string
    {
        $digits = preg_replace('/\D/', '', $discordId) ?? '';
        $tail = $digits !== '' ? substr($digits, -6) : '';
        $fallback = 'discord'.($tail !== '' ? '_'.$tail : '');

        $base = self::sanitize($discordUsername);
        if ($base === '') {
            $base = $fallback;
        }
        if (strlen($base) < 3) {
            $base = self::sanitize($base.'_'.($tail !== '' ? $tail : 'user'));
        }
        if (! self::isValid($base)) {
            $base = $fallback;
        }

        $candidates = [$base];
        if ($digits !== '') {
            $candidates[] = self::fit($base.'_'.substr($digits, -4));
        }
        $candidates[] = self::fit($base.'_dc');

        foreach (array_unique($candidates) as $candidate) {
            if (self::isValid($candidate) && ! $exists($candidate)) {
                return $candidate;
            }
        }

        $generate = $random ?? static fn (int $min, int $max): int => random_int($min, $max);
        for ($attempt = 0; $attempt < 25; $attempt++) {
            $suffix = (string) $generate(1000, 999999);
            $candidate = self::fit(substr($base, 0, self::MAX_LENGTH - strlen($suffix) - 1).'_'.$suffix);
            if (self::isValid($candidate) && ! $exists($candidate)) {
                return $candidate;
            }
        }

        // Practically unreachable; keeps the return type total.
        return self::fit($fallback.'_'.(string) $generate(100000, 999999));
    }

    private static function fit(string $candidate): string
    {
        return self::trimLength($candidate, self::MAX_LENGTH);
    }

    private static function trimLength(string $value, int $max): string
    {
        if (strlen($value) > $max) {
            $value = substr($value, 0, $max);
        }
        $value = preg_replace('/^[^a-z0-9]+|[^a-z0-9]+$/', '', $value) ?? '';

        return $value;
    }
}
