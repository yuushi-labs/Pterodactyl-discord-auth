<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use YuushiLabs\DiscordAuth\Http\Controllers\DiscordAuthController;
use YuushiLabs\DiscordAuth\Http\Controllers\DiscordCheckpointController;
use YuushiLabs\DiscordAuth\Http\Controllers\DiscordLinkController;
use YuushiLabs\DiscordAuth\Http\Controllers\DiscordUnlinkController;

/*
|--------------------------------------------------------------------------
| Discord Auth root routes (prefix: /discord-auth)
|--------------------------------------------------------------------------
|
| Mounted by registerRootRoutes() in the `web` group with `throttle:extensions.root`.
| All routes are public unless they add middleware; every state-changing route is
| CSRF-protected by the `web` group.
|
*/

Route::middleware('throttle:30,1')->group(function (): void {
    Route::get('/login', [DiscordAuthController::class, 'redirectToDiscord'])->name('login');
    Route::get('/callback', [DiscordAuthController::class, 'handleCallback'])->name('callback');
});

Route::get('/link', [DiscordLinkController::class, 'show'])->name('link.show');
Route::post('/link', [DiscordLinkController::class, 'store'])->name('link.store')->middleware('throttle:10,1');
Route::post('/link/cancel', [DiscordLinkController::class, 'cancel'])->name('link.cancel');
Route::get('/link/finish', [DiscordLinkController::class, 'finish'])
    ->middleware(['auth', 'auth.session', RequireTwoFactorAuthentication::class])
    ->name('link.finish');

Route::get('/checkpoint', [DiscordCheckpointController::class, 'show'])->name('checkpoint.show');

Route::post('/unlink', DiscordUnlinkController::class)
    ->middleware(['auth', 'auth.session', RequireTwoFactorAuthentication::class])
    ->name('unlink');
