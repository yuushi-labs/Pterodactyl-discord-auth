<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use YuushiLabs\DiscordAuth\Services\DiscordAccountLinker;

/**
 * POST /discord-auth/unlink — removes the signed-in user's own Discord link.
 */
final class DiscordUnlinkController extends DiscordController
{
    public function __construct(private readonly DiscordAccountLinker $linker) {}

    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $removed = $this->linker->unlinkUser($user->id);

        if ($request->expectsJson()) {
            if (! $removed) {
                return response()->json(['message' => 'Discord 連携は登録されていません。'], 404);
            }

            return response()->json(['unlinked' => true]);
        }

        return redirect('/account/discord');
    }
}
