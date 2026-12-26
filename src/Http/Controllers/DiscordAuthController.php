<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Models\User;
use Throwable;
use YuushiLabs\DiscordAuth\Data\DiscordProfile;
use YuushiLabs\DiscordAuth\Exceptions\DiscordAuthException;
use YuushiLabs\DiscordAuth\Exceptions\DiscordLinkConflictException;
use YuushiLabs\DiscordAuth\Models\DiscordAuthLink;
use YuushiLabs\DiscordAuth\Services\DiscordAccountLinker;
use YuushiLabs\DiscordAuth\Services\DiscordOAuthClient;
use YuushiLabs\DiscordAuth\Services\DiscordSession;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;
use YuushiLabs\DiscordAuth\Support\SafeRedirect;
use YuushiLabs\DiscordAuth\Support\Snowflake;
use YuushiLabs\DiscordAuth\Support\UsernameGenerator;

/**
 * Starts the Discord OAuth2 authorization and handles its callback:
 *  - already signed in  -> link mode (attach the Discord account to the current user)
 *  - guest, linked      -> sign in through the panel's CompletesLogins contract
 *  - guest, unlinked    -> auto-register (when allowed) or the pending-link flow
 */
final class DiscordAuthController extends DiscordController
{
    public const CALLBACK_PATH = '/discord-auth/callback';

    public function __construct(
        private readonly DiscordConfig $config,
        private readonly DiscordSettings $settings,
        private readonly DiscordOAuthClient $oauth,
        private readonly DiscordSession $discordSession,
        private readonly DiscordAccountLinker $linker,
        private readonly CompletesLogins $logins,
        private readonly CreatesUsers $users,
    ) {}

    public function redirectToDiscord(Request $request): RedirectResponse|Response
    {
        $user = $request->user();
        $mode = $user !== null ? 'link' : 'login';

        if (! $this->settings->enabled()) {
            return $this->messageView(
                'Discord 認証は無効です',
                '管理者が Discord 認証を無効にしているため、この操作は利用できません。',
                $mode === 'link' ? '/account/discord' : '/auth/login',
                $mode === 'link' ? 'アカウント画面へ戻る' : 'ログイン画面へ戻る',
            );
        }

        if (! $this->config->isConfigured()) {
            return $this->messageView(
                'Discord 認証が設定されていません',
                'パネルの .env に DISCORD_CLIENT_ID と DISCORD_CLIENT_SECRET を設定し、Discord Developer Portal に Redirect URI を登録してください。',
                $mode === 'link' ? '/account/discord' : '/auth/login',
                $mode === 'link' ? 'アカウント画面へ戻る' : 'ログイン画面へ戻る',
            );
        }

        $redirectUri = $this->config->redirectUri(url(self::CALLBACK_PATH));

        // 256-bit, one-time OAuth state stored in the session (10 minute lifetime).
        $state = bin2hex(random_bytes(32));

        $scopes = ['identify', 'email'];
        if ($this->settings->guildRestricted()) {
            $scopes[] = 'guilds';
        }

        $this->discordSession->putOAuth([
            'state' => $state,
            'mode' => $mode,
            'user_id' => $user?->id,
            'redirect_uri' => $redirectUri,
            'redirect' => $mode === 'login' ? SafeRedirect::local($request->query('redirect')) : null,
        ]);

        return redirect()->away($this->oauth->authorizeUrl($state, $redirectUri, $scopes));
    }

    public function handleCallback(Request $request): RedirectResponse|Response
    {
        $oauth = $this->discordSession->pullOAuth();
        if ($oauth === null) {
            return $this->messageView(
                '認証セッションの有効期限が切れました',
                'お手数ですが、もう一度 Discord ログインを開始してください。',
            );
        }

        $mode = ($oauth['mode'] ?? null) === 'link' ? 'link' : 'login';
        $backPath = $this->backPath($oauth);

        if (! $this->settings->enabled() || ! $this->config->isConfigured()) {
            return $this->messageView('Discord 認証は無効です', '現在、Discord 認証は利用できません。', $backPath);
        }

        $state = $request->query('state');
        $code = $request->query('code');
        $error = $request->query('error');

        if (is_string($error) && $error !== '') {
            $body = $error === 'access_denied'
                ? 'Discord での認証がキャンセルされました。'
                : 'Discord から認証が返されませんでした。もう一度お試しください。';

            return $this->messageView('Discord 認証が完了しませんでした', $body, $backPath);
        }

        if (! is_string($state) || ! is_string($oauth['state'] ?? null) || ! hash_equals($oauth['state'], $state)) {
            return $this->messageView(
                '認証リクエストを確認できませんでした',
                'セッションの不一致を検出しました。もう一度最初からやり直してください。',
                '/auth/login',
            );
        }

        if (! is_string($code) || $code === '') {
            return $this->messageView(
                'Discord 認証が完了しませんでした',
                'Discord から認証コードが返されませんでした。もう一度お試しください。',
                $backPath,
            );
        }

        $redirectUri = is_string($oauth['redirect_uri'] ?? null) ? $oauth['redirect_uri'] : '';

        try {
            $accessToken = $this->oauth->exchangeCode($code, $redirectUri);
            $profile = $this->oauth->fetchProfile($accessToken);

            $allowedGuildIds = $this->settings->allowedGuildIds();
            if ($allowedGuildIds !== []) {
                $memberGuildIds = $this->oauth->fetchGuildIds($accessToken);
                if (! Snowflake::allowsAny($memberGuildIds, $allowedGuildIds)) {
                    return $this->messageView(
                        '許可されていない Discord サーバーです',
                        'この Discord アカウントは、ログインが許可されている Discord サーバーに参加していません。',
                        $backPath,
                    );
                }
            }
        } catch (DiscordAuthException) {
            return $this->messageView(
                'Discord 認証に失敗しました',
                'Discord との通信中に問題が発生しました。時間をおいてもう一度お試しください。',
                $backPath,
            );
        }

        if ($mode === 'link') {
            return $this->completeLinkMode($request, $oauth, $profile);
        }

        return $this->completeLoginMode($oauth, $profile);
    }

    /**
     * @param  array<string, mixed>  $oauth
     */
    private function completeLinkMode(Request $request, array $oauth, DiscordProfile $profile): RedirectResponse|Response
    {
        $user = $request->user();
        if ($user === null || (int) $user->id !== (int) ($oauth['user_id'] ?? 0)) {
            return $this->messageView(
                'ログイン状態を確認できませんでした',
                'もう一度ログインしてから、アカウント画面より Discord 連携を開始してください。',
            );
        }

        try {
            $this->linker->link($user->id, $profile);
        } catch (DiscordLinkConflictException) {
            return $this->messageView(
                'この Discord アカウントは既に連携されています',
                'この Discord アカウントは別の Pterodactyl ユーザーに連携されています。先にそちらの連携を解除してください。',
                '/account/discord',
                'アカウント画面へ戻る',
            );
        }

        return redirect('/account/discord?linked=1');
    }

    /**
     * @param  array<string, mixed>  $oauth
     */
    private function completeLoginMode(array $oauth, DiscordProfile $profile): RedirectResponse|Response
    {
        $link = DiscordAuthLink::query()->where('discord_id', $profile->id)->first();
        if ($link !== null) {
            $user = User::query()->find($link->user_id);
            if ($user instanceof User) {
                return $this->beginLogin($user, $oauth);
            }
        }

        if (! $this->settings->allowRegistration()) {
            return $this->pendingLinkRedirect($profile, 'registration_disabled');
        }

        if (! $this->canAutoRegister($profile)) {
            $reason = $profile->email === null || $profile->email === '' ? 'no_email' : 'email_unverified';

            return $this->pendingLinkRedirect($profile, $reason);
        }

        $email = (string) $profile->email;
        if (User::query()->where('email', $email)->exists()) {
            return $this->pendingLinkRedirect($profile, 'email_conflict');
        }

        $user = $this->tryAutoRegister($profile);
        if ($user !== null) {
            return $this->beginLogin($user, $oauth);
        }

        return $this->pendingLinkRedirect($profile, 'registration_failed');
    }

    private function canAutoRegister(DiscordProfile $profile): bool
    {
        if ($profile->email === null || $profile->email === '') {
            return false;
        }

        if ($this->settings->requireVerifiedEmail() && ! $profile->verified) {
            return false;
        }

        return true;
    }

    /**
     * Create a plain (non-admin) Pterodactyl account for the Discord profile and link it
     * in the same transaction. The account gets a random password and the panel's normal
     * "account created" email so the user can set a password if they want one.
     */
    private function tryAutoRegister(DiscordProfile $profile): ?User
    {
        $email = $profile->email;
        if ($email === null || $email === '') {
            return null;
        }

        try {
            $username = UsernameGenerator::suggest(
                $profile->username,
                $profile->id,
                static fn (string $candidate): bool => User::query()->where('username', $candidate)->exists(),
            );

            return DB::transaction(function () use ($profile, $email, $username): User {
                $user = $this->users->create([
                    'email' => $email,
                    'username' => $username,
                    'name_first' => $profile->displayName(),
                    'name_last' => 'Discord',
                    'root_admin' => false,
                ]);

                DiscordAuthLink::query()->create([
                    'user_id' => $user->id,
                    'discord_id' => $profile->id,
                    'discord_username' => $profile->username,
                    'discord_avatar' => $profile->avatarUrl,
                ]);

                return $user;
            });
        } catch (Throwable) {
            // Validation failure, a concurrent request taking the email/username/Discord ID,
            // or a mail queue problem after the write. Fall back to the link flow.
            return null;
        }
    }

    /**
     * Sign in through the panel's own login completion, which issues a two-factor
     * checkpoint when the account has 2FA enabled and logs the activity entry.
     *
     * @param  array<string, mixed>  $oauth
     */
    private function beginLogin(User $user, array $oauth): RedirectResponse
    {
        $intended = SafeRedirect::local($oauth['redirect'] ?? null);
        $result = $this->logins->complete($user);

        if ($result->complete) {
            return redirect($intended ?? '/');
        }

        $this->discordSession->setCheckpointIntent('login', $intended);

        return redirect('/discord-auth/checkpoint');
    }

    private function pendingLinkRedirect(DiscordProfile $profile, string $reason): RedirectResponse|Response
    {
        if (! $this->settings->allowLinkFlow()) {
            return $this->messageView(
                'Pterodactyl アカウントに連携されていません',
                'この Discord アカウントは Pterodactyl アカウントに連携されていません。管理者にユーザー設定での Discord ID 登録を依頼してください。',
            );
        }

        $this->discordSession->putPendingLink([
            ...$profile->toPendingArray(),
            'reason' => $reason,
        ]);

        return redirect('/discord-auth/link');
    }

    /**
     * @param  array<string, mixed>  $oauth
     */
    private function backPath(array $oauth): string
    {
        if (($oauth['mode'] ?? null) === 'link') {
            return '/account/discord';
        }

        return SafeRedirect::local($oauth['redirect'] ?? null) ?? '/auth/login';
    }
}
