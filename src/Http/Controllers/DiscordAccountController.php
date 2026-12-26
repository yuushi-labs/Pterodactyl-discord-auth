<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use YuushiLabs\DiscordAuth\Services\DiscordAccountLinker;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;

/**
 * Account API used by the user's /account/discord screen.
 */
final class DiscordAccountController extends DiscordController
{
    public function __construct(
        private readonly DiscordSettings $settings,
        private readonly DiscordConfig $config,
        private readonly DiscordAccountLinker $linker,
    ) {}

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $link = $this->linker->linkForUser($user->id);

        return response()->json([
            'linked' => $link !== null,
            'discord_id' => $link?->discord_id,
            'discord_username' => $link?->discord_username,
            'discord_avatar' => $link?->discord_avatar,
            'linked_at' => $link?->created_at?->toIso8601String(),
            'enabled' => $this->settings->enabled(),
            'configured' => $this->config->isConfigured(),
        ]);
    }
}
