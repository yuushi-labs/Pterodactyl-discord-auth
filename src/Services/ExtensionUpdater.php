<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Services;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Contracts\Extensions\InstallsExtensions;
use Pterodactyl\Services\Extensions\ExtensionManifest;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;
use YuushiLabs\DiscordAuth\Exceptions\UpdateException;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;
use YuushiLabs\DiscordAuth\Support\ReleasePayload;
use YuushiLabs\DiscordAuth\Support\SemVer;
use YuushiLabs\DiscordAuth\Support\Sha256Sums;

/**
 * GitHub Releases backed updater for the Discord Auth extension.
 *
 * - Safe by default: `auto_update` is OFF, so only checks run; the administrator applies
 *   an available update from /panel/discord-auth with one click.
 * - When `auto_update` is ON the daily schedule (see DiscordAuthServiceProvider) checks
 *   GitHub and applies a newer release automatically.
 * - Nothing is installed unless the release is a stable vX.Y.Z release of this repository,
 *   its package and SHA256SUMS.txt come from the allow-listed github.com URLs, and the
 *   downloaded archive's SHA-256 matches the checksum (hash_equals).
 * - The panel's own Pterodactyl\Contracts\Extensions\InstallsExtensions::install() does
 *   the actual replace (enable=true, replace=true); temp files are always removed.
 */
final class ExtensionUpdater
{
    public const string EXTENSION_ID = 'discord-auth';

    public const string LOCK_KEY = 'pterodactyl-discord-auth:updates';

    public const int LOCK_SECONDS = 300;

    public function __construct(
        private readonly GitHubReleaseClient $client,
        private readonly UpdateStateStore $state,
        private readonly ExtensionRepository $extensions,
        private readonly InstallsExtensions $installer,
        private readonly DiscordSettings $settings,
    ) {}

    /**
     * The status payload shown on the admin screen (also the API response shape).
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $state = $this->state->state();
        $current = $this->currentVersion();
        $latest = $this->stringOrNull($state['latest_version'] ?? null);

        return [
            'current_version' => $current,
            'auto_update' => $this->settings->autoUpdate(),
            'latest_version' => $latest,
            'latest_tag' => $this->stringOrNull($state['latest_tag'] ?? null),
            'update_available' => $latest !== null && SemVer::isNewer($latest, $current),
            'release_url' => $this->stringOrNull($state['release_url'] ?? null),
            'published_at' => $this->stringOrNull($state['published_at'] ?? null),
            'checked_at' => $this->stringOrNull($state['checked_at'] ?? null),
            'check_error' => $this->stringOrNull($state['check_error'] ?? null),
            'last_update_at' => $this->stringOrNull($state['last_update_at'] ?? null),
            'last_update_attempt_at' => $this->stringOrNull($state['last_update_attempt_at'] ?? null),
            'last_update_version' => $this->stringOrNull($state['last_update_version'] ?? null),
            'last_update_error' => $this->stringOrNull($state['last_update_error'] ?? null),
            'last_auto_run_at' => $this->stringOrNull($state['last_auto_run_at'] ?? null),
        ];
    }

    /**
     * Ask GitHub Releases for the latest stable version and remember it.
     *
     * @return array<string, mixed> status after the check
     *
     * @throws UpdateException
     */
    public function check(): array
    {
        return $this->withLock(function (): array {
            $at = Carbon::now()->toIso8601String();

            try {
                $release = $this->client->latest();
            } catch (UpdateException $exception) {
                $this->state->merge(['checked_at' => $at, 'check_error' => $exception->getMessage()]);

                throw $exception;
            }

            $this->state->merge([
                'checked_at' => $at,
                'check_error' => null,
                'latest_version' => $release['version'],
                'latest_tag' => $release['tag'],
                'release_url' => $release['html_url'],
                'published_at' => $release['published_at'],
            ]);

            return $this->status();
        });
    }

    /**
     * Download the latest release, verify SHA-256 and replace this extension.
     *
     * @return array<string, mixed> status after the update
     *
     * @throws UpdateException
     */
    public function apply(): array
    {
        return $this->withLock(function (): array {
            $attemptAt = Carbon::now()->toIso8601String();
            $current = $this->currentVersion();
            $directory = null;

            try {
                $release = $this->client->latest();
                $this->state->merge([
                    'checked_at' => $attemptAt,
                    'check_error' => null,
                    'latest_version' => $release['version'],
                    'latest_tag' => $release['tag'],
                    'release_url' => $release['html_url'],
                    'published_at' => $release['published_at'],
                ]);

                if (! SemVer::isNewer($release['version'], $current)) {
                    throw new UpdateException(sprintf('現在のバージョン（v%s）より新しいリリースはありません。', $current));
                }

                $directory = storage_path('app'.DIRECTORY_SEPARATOR.'discord-auth-updates'.DIRECTORY_SEPARATOR.bin2hex(random_bytes(8)));
                if (! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
                    throw new UpdateException('更新用の一時フォルダーを作成できませんでした。');
                }

                $packagePath = $directory.DIRECTORY_SEPARATOR.$release['asset_name'];
                $checksumsPath = $directory.DIRECTORY_SEPARATOR.Sha256Sums::CHECKSUM_FILE;

                $this->client->download($release['checksums_url'], $checksumsPath, ReleasePayload::MAX_CHECKSUMS_BYTES);
                $this->client->download($release['asset_url'], $packagePath, ReleasePayload::MAX_PACKAGE_BYTES);

                $checksumContents = @file_get_contents($checksumsPath);
                if (! is_string($checksumContents)) {
                    throw new UpdateException('SHA256SUMS.txt を読み取れませんでした。');
                }

                $sums = Sha256Sums::parse($checksumContents);
                $expected = Sha256Sums::expected($sums, $release['asset_name']);
                if ($expected === null) {
                    throw new UpdateException(sprintf('SHA256SUMS.txt に %s のチェックサムが見つかりません。', $release['asset_name']));
                }

                if (! Sha256Sums::matches($expected, $packagePath)) {
                    throw new UpdateException('ダウンロードしたパッケージの SHA-256 が一致しないため、更新を中止しました。');
                }

                $manifest = $this->installer->install($packagePath, true, true);
                $installedVersion = $manifest->version;

                // Read the freshly installed manifest on the next status() call.
                $this->extensions->flushDiscovery();

                $this->state->merge([
                    'last_update_at' => Carbon::now()->toIso8601String(),
                    'last_update_attempt_at' => $attemptAt,
                    'last_update_version' => $installedVersion,
                    'last_update_error' => null,
                ]);

                return $this->status();
            } catch (UpdateException $exception) {
                $this->state->merge([
                    'last_update_attempt_at' => $attemptAt,
                    'last_update_error' => $exception->getMessage(),
                ]);

                throw $exception;
            } catch (Throwable $throwable) {
                $message = $throwable->getMessage() !== '' ? $throwable->getMessage() : 'アップデートに失敗しました。';
                $this->state->merge([
                    'last_update_attempt_at' => $attemptAt,
                    'last_update_error' => $message,
                ]);

                throw new UpdateException('アップデートに失敗しました: '.$message, 0, $throwable);
            } finally {
                if (is_string($directory) && is_dir($directory)) {
                    rescue(static fn () => File::deleteDirectory($directory));
                }
            }
        });
    }

    /**
     * Daily schedule entry point: always check (to light up the admin notification) and,
     * only while `auto_update` is ON, install a newer release.
     */
    public function runScheduled(): void
    {
        try {
            $status = $this->check();
        } catch (Throwable $throwable) {
            Log::warning('[discord-auth] update check failed: '.$throwable->getMessage());

            return;
        }

        $this->state->merge(['last_auto_run_at' => Carbon::now()->toIso8601String()]);

        if (($status['auto_update'] ?? false) !== true || ($status['update_available'] ?? false) !== true) {
            return;
        }

        try {
            $this->apply();
        } catch (Throwable $throwable) {
            Log::warning('[discord-auth] automatic update failed: '.$throwable->getMessage());
        }
    }

    /**
     * Persist the "自動アップデートを有効にする" toggle.
     *
     * @return array<string, mixed>
     */
    public function setAutoUpdate(bool $enabled): array
    {
        $this->settings->setAutoUpdate($enabled);

        return $this->status();
    }

    private function currentVersion(): string
    {
        $manifest = $this->extensions->discovered()->get(self::EXTENSION_ID);

        return $manifest instanceof ExtensionManifest ? $manifest->version : '0.0.0';
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws UpdateException when another update operation holds the lock
     */
    private function withLock(Closure $callback): mixed
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);
        if (! $lock->get()) {
            throw new UpdateException('別のアップデート処理が実行中です。少し待ってからもう一度お試しください。');
        }

        try {
            return $callback();
        } finally {
            rescue(static fn () => $lock->release());
        }
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
