<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Models\User;
use YuushiLabs\DiscordAuth\Exceptions\DiscordLinkConflictException;
use YuushiLabs\DiscordAuth\Services\DiscordAccountLinker;
use YuushiLabs\DiscordAuth\Services\DiscordSession;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;

/**
 * The guest "link this Discord account to an existing Pterodactyl account" screen.
 *
 * Reached after a Discord login that could not sign in directly (unlinked account and
 * no auto-registration). The visitor proves ownership of a Pterodactyl account with its
 * username/email and password; accounts with 2FA must complete the panel's two-factor
 * checkpoint before the link is written and the session is established.
 */
final class DiscordLinkController extends DiscordController
{
    private const CREDENTIALS_ERROR = 'ユーザー名・メールアドレスまたはパスワードが正しくありません。';

    public function __construct(
        private readonly DiscordSettings $settings,
        private readonly DiscordSession $discordSession,
        private readonly DiscordAccountLinker $linker,
        private readonly CompletesLogins $logins,
    ) {}

    public function show(Request $request): View|RedirectResponse|Response
    {
        if ($request->user() !== null) {
            return redirect('/account/discord');
        }

        $guard = $this->guard();
        if ($guard !== null) {
            return $guard;
        }

        $pending = $this->discordSession->pendingLink();
        if ($pending === null) {
            return $this->expiredMessage();
        }

        return view('ext-discord-auth::link', [
            'discordUsername' => (string) ($pending['discord_username'] ?? ''),
            'discordId' => (string) ($pending['discord_id'] ?? ''),
            'reason' => $this->reasonMessage((string) ($pending['reason'] ?? '')),
        ]);
    }

    public function store(Request $request): View|RedirectResponse|Response
    {
        if ($request->user() !== null) {
            return redirect('/account/discord');
        }

        $guard = $this->guard();
        if ($guard !== null) {
            return $guard;
        }

        $pending = $this->discordSession->pendingLink();
        if ($pending === null) {
            return $this->expiredMessage();
        }

        $validated = $request->validate([
            'user' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $identifier = trim((string) $validated['user']);
        $password = (string) $validated['password'];
        $field = str_contains($identifier, '@') ? 'email' : 'username';

        $user = User::query()->where($field, $identifier)->first();
        if ($user === null) {
            // Keep the response time similar to a wrong-password attempt.
            Hash::make($password);
            throw ValidationException::withMessages(['user' => self::CREDENTIALS_ERROR]);
        }

        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['user' => self::CREDENTIALS_ERROR]);
        }

        if ($user->use_totp) {
            $result = $this->logins->complete($user);
            if (! $result->complete) {
                $this->discordSession->setCheckpointIntent('link');

                return redirect('/discord-auth/checkpoint');
            }
        }

        try {
            $this->linker->linkPending($user->id, $pending);
        } catch (DiscordLinkConflictException) {
            $this->discordSession->forgetPendingLink();

            return $this->conflictMessage();
        }

        $this->discordSession->forgetPendingLink();
        $this->discordSession->forgetCheckpointIntent();
        $this->logins->establish($user);

        return redirect('/');
    }

    /** Cancels the link flow: throws away the pending Discord profile and returns to login. */
    public function cancel(): RedirectResponse
    {
        $this->discordSession->forgetPendingLink();
        $this->discordSession->forgetCheckpointIntent();

        return redirect('/auth/login');
    }

    /**
     * Finishes a link after the account's two-factor checkpoint succeeded on the panel's
     * own checkpoint endpoint (the user is signed in at this point).
     */
    public function finish(Request $request): RedirectResponse|Response
    {
        $user = $request->user();
        $this->discordSession->forgetCheckpointIntent();

        if ($user === null) {
            return redirect('/auth/login');
        }

        $pending = $this->discordSession->pendingLink();
        if ($pending === null) {
            return $this->expiredMessage('/account/discord', 'アカウント画面へ戻る');
        }

        try {
            $this->linker->linkPending($user->id, $pending);
        } catch (DiscordLinkConflictException) {
            $this->discordSession->forgetPendingLink();

            return $this->conflictMessage();
        }

        $this->discordSession->forgetPendingLink();

        return redirect('/account/discord?linked=1');
    }

    private function guard(): ?Response
    {
        if (! $this->settings->enabled()) {
            return $this->messageView(
                'Discord 認証は無効です',
                '管理者が Discord 認証を無効にしているため、この操作は利用できません。',
            );
        }

        if (! $this->settings->allowLinkFlow()) {
            return $this->messageView(
                'Pterodactyl アカウントとの連携は無効です',
                '未連携の Discord アカウントからの連携は、管理者によって無効にされています。',
            );
        }

        return null;
    }

    private function expiredMessage(string $backPath = '/auth/login', string $backLabel = 'ログイン画面へ戻る'): Response
    {
        return $this->messageView(
            '連携セッションの有効期限が切れました',
            '時間内に連携が完了しませんでした。もう一度 Discord ログインを開始してください。',
            $backPath,
            $backLabel,
        );
    }

    private function conflictMessage(): Response
    {
        return $this->messageView(
            'この Discord アカウントは既に連携されています',
            'この Discord アカウントは別の Pterodactyl ユーザーに連携されています。管理者に連携解除を依頼してください。',
            '/auth/login',
        );
    }

    private function reasonMessage(string $reason): ?string
    {
        return match ($reason) {
            'registration_disabled' => '新しい Pterodactyl アカウントの自動作成は無効になっています。既存の Pterodactyl アカウントでログインすると、この Discord アカウントを連携できます。',
            'email_conflict' => 'このメールアドレスの Pterodactyl アカウントが既に存在します。既存の Pterodactyl アカウントでログインして連携してください。',
            'email_unverified' => 'Discord のメールアドレスが認証されていないため、新しいアカウントを自動作成できません。既存の Pterodactyl アカウントでログインして連携してください。',
            'no_email' => 'Discord アカウントのメールアドレスを取得できなかったため、新しいアカウントを自動作成できません。既存の Pterodactyl アカウントでログインして連携してください。',
            'registration_failed' => '新しいアカウントの自動作成に失敗しました。既存の Pterodactyl アカウントでログインして連携してください。',
            default => null,
        };
    }
}
