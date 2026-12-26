<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Exceptions;

use RuntimeException;

/**
 * Raised when Discord's OAuth2 endpoints fail. The code is a short, non-sensitive
 * identifier; the message never contains tokens, secrets or raw API responses.
 */
final class DiscordAuthException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
