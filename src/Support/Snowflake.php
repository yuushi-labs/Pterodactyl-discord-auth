<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Support;

/**
 * Validation helpers for Discord snowflake identifiers (user IDs and guild IDs).
 */
final class Snowflake
{
    public const PATTERN = '/^[0-9]{17,20}$/';

    public static function valid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    /**
     * Keep only well-formed, distinct snowflake strings in their original order.
     *
     * @param  array<mixed>  $values
     * @return list<string>
     */
    public static function normalizeList(array $values): array
    {
        $normalized = [];
        foreach ($values as $value) {
            if (is_int($value)) {
                $value = (string) $value;
            }
            if (self::valid($value) && ! in_array($value, $normalized, true)) {
                $normalized[] = $value;
            }
        }

        return $normalized;
    }

    /**
     * Whether a member of at least one allowed guild may proceed.
     *
     * An empty allow-list means "no guild restriction".
     *
     * @param  array<mixed>  $memberGuildIds
     * @param  array<mixed>  $allowedGuildIds
     */
    public static function allowsAny(array $memberGuildIds, array $allowedGuildIds): bool
    {
        $allowed = self::normalizeList($allowedGuildIds);
        if ($allowed === []) {
            return true;
        }

        foreach (self::normalizeList($memberGuildIds) as $memberGuildId) {
            if (in_array($memberGuildId, $allowed, true)) {
                return true;
            }
        }

        return false;
    }
}
