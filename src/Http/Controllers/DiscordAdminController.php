<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use YuushiLabs\DiscordAuth\Exceptions\DiscordLinkConflictException;
use YuushiLabs\DiscordAuth\Models\DiscordAuthLink;
use YuushiLabs\DiscordAuth\Services\DiscordAccountLinker;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;
use YuushiLabs\DiscordAuth\Support\Snowflake;

/**
 * Admin API used by the root-admin screen at /panel/discord-auth.
 *
 * Mounted under the admin API stack (root administrators only); the .env status is
 * reduced to booleans and the client secret is never returned. Settings themselves are
 * saved through the panel's own PATCH /api/admin/extensions/discord-auth/settings.
 *
 *   GET    /overview                    settings, environment and linked users
 *   GET    /users?search=…              Pterodactyl users with their current Discord link
 *   PUT    /users/{user:uuid}/link      link or replace a user's Discord ID
 *   DELETE /users/{user:uuid}/link      remove a user's Discord link
 *   DELETE /links/{discordId}           remove a link by Discord ID
 *
 * Panel v2 binds User by uuid (#[RouteKey('uuid')]), so the route parameter is
 * declared as {user:uuid} and the screen sends user.uuid.
 */
final class DiscordAdminController extends DiscordController
{
    private const MAX_LINKS = 500;

    private const USER_SEARCH_DEFAULT_LIMIT = 50;

    private const USER_SEARCH_MAX_LIMIT = 100;

    private const USER_SEARCH_MAX_QUERY = 100;

    public function __construct(
        private readonly DiscordSettings $settings,
        private readonly DiscordConfig $config,
        private readonly DiscordAccountLinker $linker,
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
            'links' => $links->map(fn (DiscordAuthLink $link): array => $this->linkPayload($link))->values(),
            'total_links' => DiscordAuthLink::query()->count(),
        ]);
    }

    /**
     * Pterodactyl users for the "ユーザー連携" picker, filtered by username, email,
     * name, or a linked Discord ID.
     */
    public function users(Request $request): JsonResponse
    {
        abort_unless($request->user()?->root_admin === true, 403);

        $search = $request->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        if (mb_strlen($search) > self::USER_SEARCH_MAX_QUERY) {
            $search = mb_substr($search, 0, self::USER_SEARCH_MAX_QUERY);
        }

        $limit = self::USER_SEARCH_DEFAULT_LIMIT;
        $requestedLimit = $request->query('limit');
        if (is_numeric($requestedLimit)) {
            $limit = max(1, min(self::USER_SEARCH_MAX_LIMIT, (int) $requestedLimit));
        }

        $query = User::query()->select(['id', 'uuid', 'username', 'email', 'name_first', 'name_last', 'root_admin']);

        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder->where('username', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('name_first', 'like', $like)
                    ->orWhere('name_last', 'like', $like)
                    ->orWhereIn('id', DiscordAuthLink::query()->select('user_id')->where('discord_id', 'like', $like));
            });
        }

        $total = (clone $query)->toBase()->count();
        $users = $query->orderBy('username')->orderBy('id')->limit($limit)->get();

        $links = DiscordAuthLink::query()
            ->whereIn('user_id', $users->pluck('id')->all())
            ->get()
            ->keyBy('user_id');

        return response()->json([
            'users' => $users->map(function (User $user) use ($links): array {
                $link = $links->get($user->id);

                return [
                    'id' => $user->id,
                    'uuid' => $user->uuid,
                    'username' => $user->username,
                    'email' => $user->email,
                    'name' => trim(((string) $user->name_first).' '.((string) $user->name_last)),
                    'root_admin' => (bool) $user->root_admin,
                    'discord' => $link instanceof DiscordAuthLink ? $this->discordSummary($link) : null,
                ];
            })->values(),
            'total' => $total,
            'limit' => $limit,
        ]);
    }

    /**
     * Link a Pterodactyl user to the Discord user ID entered by the administrator, or
     * replace their current link. One Discord account can belong to only one user.
     */
    public function linkUser(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()?->root_admin === true, 403);

        $discordId = $request->input('discord_id');
        $discordId = is_string($discordId) ? trim($discordId) : '';

        if ($discordId === '') {
            return response()->json($this->errorBody('discord_id', 'Discord ID を入力してください。'), 422);
        }

        if (! Snowflake::valid($discordId)) {
            return response()->json($this->errorBody('discord_id', 'Discord ID は17〜20桁の数字で入力してください。'), 422);
        }

        $conflict = $this->conflictFor($user->id, $discordId);
        if ($conflict instanceof DiscordAuthLink) {
            return response()->json($this->conflictBody($conflict), 409);
        }

        try {
            $link = $this->linker->linkSnowflake($user->id, $discordId);
        } catch (DiscordLinkConflictException) {
            // A concurrent request linked the same Discord account first.
            $conflict = $this->conflictFor($user->id, $discordId);

            return response()->json(
                $conflict instanceof DiscordAuthLink
                    ? $this->conflictBody($conflict)
                    : $this->errorBody('discord_id', 'この Discord ID は別のユーザーに連携されています。'),
                409,
            );
        }

        $link->loadMissing('user');

        return response()->json([
            'linked' => true,
            'link' => $this->linkPayload($link),
        ]);
    }

    public function unlinkUser(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()?->root_admin === true, 403);

        if (! $this->linker->unlinkUser($user->id)) {
            return response()->json($this->errorBody('user', 'このユーザーには Discord 連携が登録されていません。'), 404);
        }

        return response()->json(['deleted' => true]);
    }

    public function deleteLink(Request $request, string $discordId): JsonResponse
    {
        abort_unless($request->user()?->root_admin === true, 403);
        abort_unless(Snowflake::valid($discordId), 404);

        $deleted = DiscordAuthLink::query()->where('discord_id', $discordId)->delete() > 0;
        abort_unless($deleted, 404, 'この Discord 連携は見つかりません。');

        return response()->json(['deleted' => true]);
    }

    private function conflictFor(int $userId, string $discordId): ?DiscordAuthLink
    {
        $conflict = DiscordAuthLink::query()
            ->where('discord_id', $discordId)
            ->where('user_id', '<>', $userId)
            ->with('user')
            ->first();

        return $conflict instanceof DiscordAuthLink ? $conflict : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function linkPayload(DiscordAuthLink $link): array
    {
        $user = $link->user;

        return [
            ...$this->discordSummary($link),
            'discord_avatar' => $link->discord_avatar,
            'user' => $user === null ? null : [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'username' => $user->username,
                'email' => $user->email,
                'root_admin' => (bool) $user->root_admin,
            ],
        ];
    }

    /**
     * @return array{discord_id: string, discord_username: string|null, linked_at: string|null, updated_at: string|null}
     */
    private function discordSummary(DiscordAuthLink $link): array
    {
        return [
            'discord_id' => $link->discord_id,
            'discord_username' => $link->discord_username,
            'linked_at' => $link->created_at?->toIso8601String(),
            'updated_at' => $link->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Laravel's validation shape plus an `error` string the SDK's httpErrorToHuman()
     * reads, so the screen can show the Japanese message as-is.
     *
     * @return array{message: string, error: string, errors: array<string, list<string>>}
     */
    private function errorBody(string $field, string $message): array
    {
        return [
            'message' => $message,
            'error' => $message,
            'errors' => [$field => [$message]],
        ];
    }

    /**
     * @return array{message: string, error: string, errors: array<string, list<string>>}
     */
    private function conflictBody(DiscordAuthLink $conflict): array
    {
        $owner = $conflict->user;
        $ownerLabel = $owner !== null
            ? sprintf('%s（%s）', $owner->username, $owner->email)
            : '別のユーザー';

        return $this->errorBody(
            'discord_id',
            sprintf('この Discord ID は既に %s に連携されています。先にそちらの連携を解除してください。', $ownerLabel),
        );
    }
}
