<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Support;

/**
 * Reads the Discord OAuth2 credentials from the environment.
 *
 * `DISCORD_CLIENT_ID` and `DISCORD_CLIENT_SECRET` are configured in the panel's `.env`
 * (or real process environment) and are never stored in the database, never written to
 * logs and never returned to the browser. `DISCORD_REDIRECT_URI` is optional.
 *
 * Laravel skips loading the `.env` file when the configuration is cached, so as a
 * fallback the file is parsed read-only with phpdotenv (or a small parser).
 */
final class DiscordConfig
{
    public const CLIENT_ID = 'DISCORD_CLIENT_ID';

    public const CLIENT_SECRET = 'DISCORD_CLIENT_SECRET';

    public const REDIRECT_URI = 'DISCORD_REDIRECT_URI';

    /** @var array<string, string>|null */
    private static ?array $parsedEnvFile = null;

    public function clientId(): string
    {
        $value = $this->read(self::CLIENT_ID);

        return $value !== null && preg_match('/^[0-9]{15,25}$/', $value) === 1 ? $value : '';
    }

    public function clientSecret(): string
    {
        return $this->read(self::CLIENT_SECRET) ?? '';
    }

    public function redirectUriOverride(): ?string
    {
        $value = $this->read(self::REDIRECT_URI);
        if ($value === null || preg_match('~^https?://[^\s]+$~i', $value) !== 1) {
            return null;
        }

        return $value;
    }

    public function redirectUri(string $default): string
    {
        return $this->redirectUriOverride() ?? $default;
    }

    public function clientIdConfigured(): bool
    {
        return $this->clientId() !== '';
    }

    public function clientSecretConfigured(): bool
    {
        return $this->clientSecret() !== '';
    }

    public function redirectUriOverridden(): bool
    {
        return $this->redirectUriOverride() !== null;
    }

    public function isConfigured(): bool
    {
        return $this->clientIdConfigured() && $this->clientSecretConfigured();
    }

    /** Forget the read-only `.env` snapshot (used by long-running processes and tests). */
    public static function flushEnvFileCache(): void
    {
        self::$parsedEnvFile = null;
    }

    private function read(string $key): ?string
    {
        foreach ([$_ENV, $_SERVER] as $source) {
            $value = $source[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $value = getenv($key);
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        $value = $this->envFile()[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return array<string, string> */
    private function envFile(): array
    {
        if (self::$parsedEnvFile !== null) {
            return self::$parsedEnvFile;
        }

        self::$parsedEnvFile = [];
        if (! function_exists('base_path')) {
            return self::$parsedEnvFile;
        }

        $path = base_path('.env');
        if (! is_file($path) || ! is_readable($path)) {
            return self::$parsedEnvFile;
        }

        $contents = @file_get_contents($path);
        if (! is_string($contents) || $contents === '') {
            return self::$parsedEnvFile;
        }

        if (class_exists(\Dotenv\Dotenv::class) && method_exists(\Dotenv\Dotenv::class, 'parse')) {
            try {
                /** @var array<string, string|null> $parsed */
                $parsed = \Dotenv\Dotenv::parse($contents);
                foreach ($parsed as $name => $value) {
                    if (is_string($name) && is_string($value)) {
                        self::$parsedEnvFile[$name] = $value;
                    }
                }

                return self::$parsedEnvFile;
            } catch (\Throwable) {
                // Fall through to the small parser below.
            }
        }

        self::$parsedEnvFile = self::parseEnvFile($contents);

        return self::$parsedEnvFile;
    }

    /**
     * Minimal KEY=VALUE parser used only when phpdotenv is unavailable.
     *
     * @return array<string, string>
     */
    public static function parseEnvFile(string $contents): array
    {
        $values = [];
        foreach (preg_split('/\r\n|\r|\n/', $contents) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $position = strpos($line, '=');
            if ($position === false) {
                continue;
            }

            $key = trim(substr($line, 0, $position));
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }

            $value = trim(substr($line, $position + 1));
            if ($value !== '' && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $quote = $value[0];
                $value = substr($value, 1, -1);
                if ($quote === '"') {
                    $value = stripcslashes($value);
                }
            } else {
                $comment = strpos($value, ' #');
                if ($comment !== false) {
                    $value = rtrim(substr($value, 0, $comment));
                }
            }

            $values[$key] = $value;
        }

        return $values;
    }
}
