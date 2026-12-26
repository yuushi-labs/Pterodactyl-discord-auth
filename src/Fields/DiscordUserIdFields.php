<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Fields;

use Illuminate\Validation\Rule;
use Pterodactyl\Extensions\Fields;
use Pterodactyl\Models\User;
use YuushiLabs\DiscordAuth\Models\DiscordAuthLink;
use YuushiLabs\DiscordAuth\Support\Snowflake;

/**
 * Adds a "Discord ID" field to the admin user create/edit forms. An administrator can
 * register a Discord user ID for any Pterodactyl user so that the user can sign in with
 * that Discord account right away, even before the user links it themselves.
 */
final class DiscordUserIdFields extends Fields
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(?User $user = null): array
    {
        $unique = Rule::unique(DiscordAuthLink::TABLE, 'discord_id');
        if ($user !== null) {
            $unique->ignore($user->id, 'user_id');
        }

        return [
            'discord_id' => [
                'nullable',
                'string',
                'max:20',
                'regex:'.Snowflake::PATTERN,
                $unique,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'discord_id.string' => 'Discord ID は数字で入力してください。',
            'discord_id.max' => 'Discord ID は20桁以内で入力してください。',
            'discord_id.regex' => 'Discord ID は17〜20桁の数字（Snowflake）で入力してください。',
            'discord_id.unique' => 'この Discord ID は既に別のユーザーに登録されています。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'discord_id' => 'Discord ID',
        ];
    }

    /**
     * @return array{discord_id: string|null}
     */
    public function values(User $user): array
    {
        $link = DiscordAuthLink::query()->where('user_id', $user->id)->first();

        return ['discord_id' => $link?->discord_id];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(User $user, array $values): void
    {
        $discordId = $values['discord_id'] ?? null;
        $discordId = is_string($discordId) ? trim($discordId) : null;

        $existing = DiscordAuthLink::query()->where('user_id', $user->id)->first();

        if ($discordId === null || $discordId === '') {
            $existing?->delete();

            return;
        }

        if ($existing !== null && $existing->discord_id === $discordId) {
            return;
        }

        // An ID entered by an administrator has no Discord username or avatar yet; the
        // user's next Discord login will not overwrite it unless they re-link themselves.
        DiscordAuthLink::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'discord_id' => $discordId,
                'discord_username' => null,
                'discord_avatar' => null,
            ],
        );
    }
}
