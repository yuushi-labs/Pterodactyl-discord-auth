<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * A link between one Pterodactyl user and one Discord account.
 *
 * @property int $id
 * @property int $user_id
 * @property string $discord_id
 * @property string|null $discord_username
 * @property string|null $discord_avatar
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null $user
 */
final class DiscordAuthLink extends Model
{
    public const TABLE = 'discord_auth_links';

    protected $table = self::TABLE;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'discord_id',
        'discord_username',
        'discord_avatar',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
