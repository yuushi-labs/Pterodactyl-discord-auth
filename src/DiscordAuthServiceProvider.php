<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth;

use Illuminate\Console\Scheduling\Schedule;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;
use YuushiLabs\DiscordAuth\Fields\DiscordUserIdFields;
use YuushiLabs\DiscordAuth\Services\ExtensionUpdater;
use YuushiLabs\DiscordAuth\Support\DiscordSettings;

final class DiscordAuthServiceProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->bind(DiscordSettings::class, static fn (): DiscordSettings => DiscordSettings::make());
    }

    public function boot(): void
    {
        $this->loadExtensionViews();

        // /discord-auth/* (OAuth login, callback, account linking, two-factor page).
        $this->registerRootRoutes($this->extensionPath('routes', 'root.php'));

        // /api/client/extensions/discord-auth/* (linked status for the account screen).
        $this->registerClientApiRoutes($this->extensionPath('routes', 'client.php'));

        // /api/admin/extensions/discord-auth/* (overview and unlink for the admin screen).
        $this->registerAdminApiRoutes($this->extensionPath('routes', 'admin.php'));

        // "Discord ID" field on the admin user create/edit form.
        $this->registerFields(User::class, DiscordUserIdFields::class);

        // Daily GitHub Releases check (and automatic replace only while `auto_update` is ON).
        // The panel's scheduler keeps this task alive only while the extension is enabled.
        $this->registerSchedule(static function (Schedule $schedule): void {
            // name() must come before withoutOverlapping(): Laravel derives the mutex name
            // from it and throws when an unnamed event asks to prevent overlapping.
            $schedule->call(static function (): void {
                app(ExtensionUpdater::class)->runScheduled();
            })->name('discord-auth:update-check')->withoutOverlapping()->daily();
        });

        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            ExtensionSettingDefinition::make('enabled', 'enabled', false, ['boolean'])
                ->label('Discord ログインを有効にする')
                ->help('OFF にすると、Discord でのログイン・連携・コールバックがすべて停止します。')
                ->field('toggle')
                ->tab('ログイン')
                ->frontend()
                ->public()
                ->frontendType('boolean'),

            ExtensionSettingDefinition::make('login_trigger', 'login_trigger', DiscordSettings::TRIGGER_BUTTON, [
                'string',
                'in:'.DiscordSettings::TRIGGER_BUTTON.','.DiscordSettings::TRIGGER_AUTO,
            ])
                ->label('ログイン画面での表示方法')
                ->help('「自動で移動」を選ぶと、ログイン画面を開いたときにそのまま Discord 認証へ移動します（パスワードでログインしたい場合は ?local=1 を付けた URL へ）。')
                ->field('select', [
                    ['value' => DiscordSettings::TRIGGER_BUTTON, 'label' => 'ログイン画面に「Discord でログイン」ボタンを表示する'],
                    ['value' => DiscordSettings::TRIGGER_AUTO, 'label' => 'ログイン画面を開くと自動で Discord 認証へ移動する'],
                ])
                ->tab('ログイン')
                ->frontend()
                ->public()
                ->frontendType('string'),

            ExtensionSettingDefinition::make('allow_registration', 'allow_registration', false, ['boolean'])
                ->label('未連携の Discord アカウントの新規登録を許可する')
                ->help('ON の場合、Pterodactyl アカウントに連携されていない Discord アカウントでログインすると、新しい一般ユーザー（管理者権限なし）を自動作成します。')
                ->field('toggle')
                ->tab('新規登録'),

            ExtensionSettingDefinition::make('require_verified_email', 'require_verified_email', true, ['boolean'])
                ->label('新規登録には Discord のメール認証済みを必須にする')
                ->help('ON の場合、Discord 側でメールアドレスが認証済み（verified）のアカウントだけを自動登録します。')
                ->field('toggle')
                ->tab('新規登録'),

            ExtensionSettingDefinition::make('allow_link_flow', 'allow_link_flow', true, ['boolean'])
                ->label('未連携時の Pterodactyl アカウント連携画面を許可する')
                ->help('ON の場合、連携されていない Discord アカウントでログインしようとすると、既存の Pterodactyl アカウントでログインして連携する画面を表示します。')
                ->field('toggle')
                ->tab('連携'),

            ExtensionSettingDefinition::make('allowed_guild_ids', 'allowed_guild_ids', [])
                ->label('許可する Discord サーバー（Guild ID）')
                ->help('1行に1つ、17〜20桁の Guild ID を入力します。空ならすべての Discord サーバーを許可します。1つ以上入力すると、そのサーバーに参加している Discord アカウントだけがログインできます（guilds スコープを要求します）。')
                ->list(['regex:/^[0-9]{17,20}$/'], 10)
                ->tab('連携'),

            ExtensionSettingDefinition::make('auto_update', 'auto_update', false, ['boolean'])
                ->label('自動アップデートを有効にする')
                ->help('ON にすると、毎日1回 GitHub Releases の最新版を確認し、新しいバージョンがあれば SHA-256 を検証してから自動で上書き更新します（既定は OFF。OFF でも毎日の確認と管理画面の通知は行われ、ボタンから手動で更新できます）。')
                ->field('toggle')
                ->tab('アップデート'),
        ]));
    }
}
