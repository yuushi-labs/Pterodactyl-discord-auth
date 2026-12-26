<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Support;

/**
 * Only accepts same-site absolute paths as a post-login redirect target, so a crafted
 * `redirect` parameter can never send a user to another host.
 */
final class SafeRedirect
{
    public static function local(mixed $candidate): ?string
    {
        if (! is_string($candidate)) {
            return null;
        }

        $candidate = trim($candidate);
        if ($candidate === '' || strlen($candidate) > 2048) {
            return null;
        }

        if ($candidate[0] !== '/' || str_starts_with($candidate, '//')) {
            return null;
        }

        if (str_contains($candidate, '\\') || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1) {
            return null;
        }

        if (preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $candidate) === 1) {
            return null;
        }

        $parts = parse_url($candidate);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if ($path === '' || $path[0] !== '/') {
            return null;
        }

        if ($path === '/discord-auth' || str_starts_with($path, '/discord-auth/')) {
            return null;
        }

        if ($path === '/auth/logout') {
            return null;
        }

        return $candidate;
    }
}
