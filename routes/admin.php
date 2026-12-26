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
*/

Route::get('/overview', [DiscordAdminController::class, 'overview'])->name('overview');

Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
    Route::delete('/links/{discordId}', [DiscordAdminController::class, 'deleteLink'])
        ->where('discordId', '[0-9]{17,20}')
        ->name('links.delete');
});
