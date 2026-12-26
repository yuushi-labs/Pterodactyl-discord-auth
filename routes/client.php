<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use YuushiLabs\DiscordAuth\Http\Controllers\DiscordAccountController;

/*
|--------------------------------------------------------------------------
| Discord Auth client API routes (prefix: /api/client/extensions/discord-auth)
|--------------------------------------------------------------------------
*/

Route::get('/status', [DiscordAccountController::class, 'status'])->name('status');
