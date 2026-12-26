<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use YuushiLabs\DiscordAuth\Http\Controllers\DiscordAdminController;

/*
|--------------------------------------------------------------------------
| Discord Auth admin API routes (prefix: /api/admin/extensions/discord-auth)
|--------------------------------------------------------------------------
|
| Mounted in the admin API stack (root administrators only). Settings are updated
| through the panel's core PATCH /api/admin/extensions/discord-auth/settings endpoint,
| which validates against the definition registered by the provider.
|
| Panel v2 binds User by uuid (#[RouteKey('uuid')]), so the user parameter is
| declared as {user:uuid} and the screen sends user.uuid.
|
| Paths under /api/admin/extensions/<id>/ that the panel reserves for itself:
| /settings, /icon, /enable, /disable and /forms. These routes use /overview,
| /users and /links instead.
|
*/

// Read-only overview; the root_admin check is repeated in the controller.
Route::get('/overview', [DiscordAdminController::class, 'overview'])->name('overview');

// Everything that reads user details or changes links requires a panel session
// (an API key is refused by RequireSessionAuthentication).
Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
    Route::get('/users', [DiscordAdminController::class, 'users'])->name('users.index');

    Route::put('/users/{user:uuid}/link', [DiscordAdminController::class, 'linkUser'])->name('users.link.update');
    Route::delete('/users/{user:uuid}/link', [DiscordAdminController::class, 'unlinkUser'])->name('users.link.delete');

    Route::delete('/links/{discordId}', [DiscordAdminController::class, 'deleteLink'])
        ->where('discordId', '[0-9]{17,20}')
        ->name('links.delete');
});
