<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Support;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * Typed access to the extension's non-secret settings stored in `extension_settings`.
 */
final class DiscordSettings
{
    public const EXTENSION_ID = 'discord-auth';

    public const TRIGGER_BUTTON = 'button';

    public const TRIGGER_AUTO = 'auto';

    public function __construct(private readonly ExtensionSettings $settings) {}

    public static function make(): self
    {
        return new self(Extensions::settings(self::EXTENSION_ID));
    }

    /** Master switch for every Discord authentication route. */
    public function enabled(): bool
    {
        return $this->settings->get('enabled', false) === true;
    }

    /** `button` shows the login button, `auto` also redirects /auth/login to Discord. */
    public function loginTrigger(): string
    {
        $value = $this->settings->get('login_trigger', self::TRIGGER_BUTTON);

        return $value === self::TRIGGER_AUTO ? self::TRIGGER_AUTO : self::TRIGGER_BUTTON;
    }

    /** Whether an unlinked, verified Discord account may create a new panel account. */
    public function allowRegistration(): bool
    {
        return $this->settings->get('allow_registration', false) === true;
    }

    /** Whether auto-registration requires Discord's `verified` email flag. */
    public function requireVerifiedEmail(): bool
    {
        return $this->settings->get('require_verified_email', true) !== false;
    }

    /** Whether an unlinked Discord login may continue to the panel-account link page. */
    public function allowLinkFlow(): bool
    {
        return $this->settings->get('allow_link_flow', true) !== false;
    }

    /** Whether the daily schedule may download and install a newer release automatically. */
    public function autoUpdate(): bool
    {
        return $this->settings->get('auto_update', false) === true;
    }

    public function setAutoUpdate(bool $enabled): void
    {
        $this->settings->set('auto_update', $enabled);
    }

    /** @return list<string> */
    public function allowedGuildIds(): array
    {
        $value = $this->settings->get('allowed_guild_ids', []);

        return is_array($value) ? Snowflake::normalizeList($value) : [];
    }

    public function guildRestricted(): bool
    {
        return $this->allowedGuildIds() !== [];
    }

    /** @return array<string, mixed> */
    public function toAdminArray(): array
    {
        return [
            'enabled' => $this->enabled(),
            'login_trigger' => $this->loginTrigger(),
            'allow_registration' => $this->allowRegistration(),
            'require_verified_email' => $this->requireVerifiedEmail(),
            'allow_link_flow' => $this->allowLinkFlow(),
            'allowed_guild_ids' => $this->allowedGuildIds(),
            'auto_update' => $this->autoUpdate(),
        ];
    }
}
