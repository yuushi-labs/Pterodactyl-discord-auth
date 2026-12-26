<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Exceptions;

use RuntimeException;

/**
 * A failure that is safe to show to the administrator as-is (Japanese message).
 */
final class UpdateException extends RuntimeException {}
