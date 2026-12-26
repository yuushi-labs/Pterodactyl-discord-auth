<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Pterodactyl\Contracts\Users\CompletesLogins;
use YuushiLabs\DiscordAuth\Services\DiscordSession;

/**
 * Shows the two-factor challenge after a Discord sign-in for an account with 2FA.
 *
 * The page posts the code to the panel's own /auth/login/checkpoint endpoint (with the
 * checkpoint token issued by CompletesLogins::complete), so TOTP verification, recovery
 * tokens, replay protection and activity logging stay in the panel's core code.
 */
final class DiscordCheckpointController extends DiscordController
{
    public function __construct(
        private readonly CompletesLogins $logins,
        private readonly DiscordSession $discordSession,
    ) {}

    public function show(Request $request): View|RedirectResponse|Response
    {
        if ($request->user() !== null) {
            return redirect('/');
        }

        $checkpoint = $this->logins->pendingCheckpoint();
        if ($checkpoint === null) {
            return $this->messageView(
                '二要素認証の有効期限が切れました',
                '時間内に二要素認証が完了しませんでした。もう一度ログインしてください。',
            );
        }

        $successRedirect = $this->discordSession->checkpointIntent() === 'link'
            ? '/discord-auth/link/finish'
            : ($this->discordSession->checkpointRedirect() ?? '/');

        return view('ext-discord-auth::checkpoint', [
            'confirmationToken' => $checkpoint->token,
            'successRedirect' => $successRedirect,
        ]);
    }
}
