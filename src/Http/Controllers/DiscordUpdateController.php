<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use YuushiLabs\DiscordAuth\Exceptions\UpdateException;
use YuushiLabs\DiscordAuth\Services\ExtensionUpdater;

/**
 * Admin API used by the update card on /panel/discord-auth.
 *
 * Mounted under the admin API stack (root administrators only); every action repeats
 * the root_admin check. All routes are inside the RequireSessionAuthentication group,
 * so an API key cannot trigger an update.
 *
 *   GET  /updates/status   current/latest version, auto-update flag and last results
 *   POST /updates/check    check GitHub Releases now
 *   POST /updates/apply    download, verify SHA-256 and replace this extension
 *   POST /updates/auto     {"enabled": true|false} — the "自動アップデートを有効にする" toggle
 */
final class DiscordUpdateController extends DiscordController
{
    public function __construct(private readonly ExtensionUpdater $updater) {}

    public function status(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json($this->updater->status());
    }

    public function check(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        try {
            return response()->json($this->updater->check());
        } catch (UpdateException $exception) {
            return $this->errorResponse($exception, 502);
        }
    }

    public function apply(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        try {
            return response()->json([...$this->updater->apply(), 'updated' => true]);
        } catch (UpdateException $exception) {
            return $this->errorResponse($exception, 422);
        }
    }

    public function auto(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        try {
            return response()->json($this->updater->setAutoUpdate((bool) $validated['enabled']));
        } catch (UpdateException $exception) {
            return $this->errorResponse($exception, 422);
        }
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->root_admin === true, 403);
    }

    /**
     * Laravel's validation shape plus an `error` string the SDK's httpErrorToHuman()
     * reads, with the current updater status merged in so the screen stays in sync.
     */
    private function errorResponse(UpdateException $exception, int $status): JsonResponse
    {
        $message = $exception->getMessage();

        return response()->json([
            ...$this->updater->status(),
            'message' => $message,
            'error' => $message,
            'errors' => ['update' => [$message]],
        ], $status);
    }
}
