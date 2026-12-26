<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\Response;
use Pterodactyl\Http\Controllers\Controller;

abstract class DiscordController extends Controller
{
    /** A small self-contained page telling the visitor what happened and where to go next. */
    protected function messageView(
        string $title,
        string $body,
        string $backPath = '/auth/login',
        string $backLabel = 'ログイン画面へ戻る',
        int $status = 200,
    ): Response {
        return response()->view('ext-discord-auth::message', [
            'title' => $title,
            'body' => $body,
            'backPath' => $backPath,
            'backLabel' => $backLabel,
        ], $status);
    }
}
