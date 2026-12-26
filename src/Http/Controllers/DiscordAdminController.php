<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use YuushiLabs\DiscordAuth\Models\DiscordAuthLink;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;
use YuushiLabs\DiscordAuth\Support\Snowflake;

/**
 * Admin API used by the root-admin screen at /panel/settings/discord.
 *
 * Mounted under the admin API stack (root administrators only); the .env status is
 * reduced to booleans and the client secret is never returned. Settings themselves are
 * saved through the panel's own PATCH /api/admin/extensions/discord-auth/settings.
 */
final class DiscordAdminController extends DiscordController
{
    private const MAX_LINKS = 500;

    public function __construct(
        private readonly DiscordSettings $settings,
        private readonly DiscordConfig $config,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        abort_unless($request->user()?->root_admin === true, 403);

        $links = DiscordAuthLink::query()
            ->with('user')
            ->orderByDesc('updated_at')
            ->limit(self::MAX_LINKS)
            ->get();

        return response()->json([
            'environment' => [
                'client_id' => $this->config->clientIdConfigured(),
                'client_secret' => $this->config->clientSecretConfigured(),
                'redirect_uri_override' => $this->config->redirectUriOverridden(),
                'configured' => $this->config->isConfigured(),
            ],
            'redirect_uri' => $this->config->redirectUri(url('/discord-auth/callback')),
            'settings' => $this->settings->toAdminArray(),
            'links' => $links->map(static function (DiscordAuthLink $link): array {
                $user = $link->user;

                return [
                    'discord_id' => $link->discord_id,
                    'discord_username' => $link->discord_username,
                    'discord_avatar' => $link->discord_avatar,
                    'linked_at' => $link->created_at?->toIso8601String(),
                    'user' => $user === null ? null : [
                        'id' => $user->id,
                        'uuid' => $user->uuid,
                        'username' => $user->username,
                        'email' => $user->email,
                        'root_admin' => (bool) $user->root_admin,
                    ],
                ];
            })->values(),
            'total_links' => DiscordAuthLink::query()->count(),
        ]);
    }

    public function deleteLink(Request $request, string $discordId): JsonResponse
    {
        abort_unless($request->user()?->root_admin === true, 403);
        abort_unless(Snowflake::valid($discordId), 404);

        $deleted = DiscordAuthLink::query()->where('discord_id', $discordId)->delete() > 0;
        abort_unless($deleted, 404, 'この Discord 連携は見つかりません。');

        return response()->json(['deleted' => true]);
    }
}
