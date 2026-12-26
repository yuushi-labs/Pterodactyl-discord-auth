<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Exceptions;

use RuntimeException;

/** The Discord account is already linked to a different Pterodactyl user. */
final class DiscordLinkConflictException extends RuntimeException {}
