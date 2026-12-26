# Pterodactyl Discord Auth

Pterodactyl Panel **v2.0.0**（Extension SDK 2.0）向けの **Discord OAuth2 ログイン拡張**です。
Discord アカウントでのログイン、既存 Pterodactyl アカウントとの連携、管理者画面でのユーザー選択による Discord ID の連携・更新・解除、管理者専用の設定ページ／ユーザー用の連携ページを追加します。v1.1.0 で **GitHub Releases 連携の自動アップデート**、**全ページの Yuushi-Labs フッター**、**Pterodactyl のログイン画面に合わせた連携ページ** を追加しました。Panel 本体のファイルは変更しません。

- 拡張 ID: `discord-auth`
- 対応: Panel `^2.0.0` / `@pterodactyl/sdk >=2.0.0 <3.0` / PHP `^8.3`
- 必須の追加 Composer パッケージ: なし（Panel 本体のクラスと契約のみ使用）

---

## 1. 機能一覧

| 機能 | 場所 | 説明 |
| --- | --- | --- |
| Discord でログイン | `/discord-auth/login` → `/discord-auth/callback` | OAuth2 Authorization Code フロー。`state`（256-bit・10分・1回限り）で CSRF 対策。 |
| 未連携時の連携画面 | `/discord-auth/link`（GET/POST） | 「この Discord アカウントはまだ Pterodactyl アカウントに連携されていません」を表示し、ユーザー名/メール＋パスワードで認証して紐づけ＆ログイン。 |
| 新規アカウント自動作成 | コールバック内 | 管理者が許可した場合のみ。**常に一般ユーザー（`root_admin = false`）**、Discord のメール確認済み（`verified`）を既定で必須。 |
| 二要素認証（2FA）対応 | `/discord-auth/checkpoint` | 2FA 有効アカウントは Panel 標準の `CompletesLogins` でチェックポイントを発行し、Panel 本体の `POST /auth/login/checkpoint`（TOTP／リカバリコード）で完了。 |
| 連携解除（本人） | `POST /discord-auth/unlink` ／ `/account/discord` | ログイン中のユーザーが自分の連携を解除（CSRF・要ログイン・確認ダイアログあり）。 |
| 管理者設定ページ | `/panel/discord-auth` | `.env` の設定有無（boolean のみ）、Redirect URI のコピー、ON/OFF・新規登録許可・許可 Guild ID・ログイントリガー、ユーザーを選んで Discord ID を連携・更新・解除する「ユーザー連携」、連携済みユーザー一覧と解除。 |
| 管理者画面からのユーザー連携 | `/panel/discord-auth` の「ユーザー連携」 | Pterodactyl ユーザーをユーザー名・メール・名前で検索して選び、Discord ユーザー ID（17〜20桁）を入力して「連携する」／「連携を更新する」。既存の連携は確認のうえ上書き。選択中のユーザーの連携解除も可能。 |
| ユーザー連携ページ | `/account/discord` | 自分の連携状態（Discord ユーザー名・ID・連携日時）、「Discord と連携する」「連携解除」。 |
| 管理者による Discord ID 登録 | 管理画面 → Users → ユーザー編集 | `forms.extend('admin.user', …)` で「Discord ID」欄を追加。17〜20桁 Snowflake・ユニーク検証。登録した ID ですぐ Discord ログイン可能。 |
| ログイン画面のボタン | `/auth/login` | スロット `auth.login.form.after` に「Discord でログイン」を描画。ゲストページでも確実に 1 つだけ表示されるよう、スロット未描画時の DOM フォールバック注入（多重挿入防止・クリーンアップ付き）を併用。 |
| 自動アップデート | `/panel/discord-auth` の「アップデート」／毎日のスケジュール | GitHub Releases の最新バージョンを確認し、新しければ管理画面に通知＋「今すぐ更新」ボタンを表示。設定「自動アップデートを有効にする」を ON にすると毎日1回自動で取得・SHA-256 検証・上書き更新します（既定 OFF）。 |
| 全ページフッター | パネルの全ページ（ログイン済み・ゲスト両方） | Pterodactyl の著作権表記（© 2015 - YYYY）の直下に `Yuushi-Labs 2026`（サーバー時刻が 2027 年以降なら `Yuushi-Labs 2026-YYYY`）を表示。`Pterodactyl-ja`・`self-serve` と同じ担当プロトコルで、複数拡張が有効でも 1 つだけ表示されます。 |

---

## 2. ディレクトリ構成

```
Pterodactyl-discord-auth/
├── extension.json                  拡張マニフェスト（provider / autoload / routes.root / ui.screens）
├── composer.json                   PSR-4 と autoloader-suffix
├── package.json / tsconfig.json / vite.config.mjs
├── .github/workflows/release.yml   v* タグ／手動実行で検証→ビルド→.pteroext 生成→GitHub Release 公開
├── scripts/pack-pteroext.mjs       php artisan p:extension:pack と同仕様の .pteroext（ZIP）生成スクリプト
├── .env.example                    Panel の .env に追記するキーの見本
├── database/migrations/
│   └── 2026_12_26_000001_create_discord_auth_links_table.php   discord_auth_links テーブル
├── routes/
│   ├── root.php                    /discord-auth/*（OAuth、連携、2FA、解除）
│   ├── client.php                  /api/client/extensions/discord-auth/status
│   └── admin.php                   /api/admin/extensions/discord-auth/overview, users, users/{user:uuid}/link, links/{discordId}, updates/*
├── resources/views/
│   ├── layout.blade.php            Pterodactyl v2.0.0 のログイン画面（classic テーマ）に合わせた共通レイアウト（自己完結 CSS／ダーク・ライト対応）
│   ├── link.blade.php              Pterodactyl アカウント連携フォーム
│   ├── checkpoint.blade.php        2FA コード入力（Panel 本体の checkpoint API を fetch）
│   └── message.blade.php           エラー・案内ページ
├── src/
│   ├── DiscordAuthServiceProvider.php
│   ├── Data/DiscordProfile.php
│   ├── Exceptions/DiscordAuthException.php, DiscordLinkConflictException.php, UpdateException.php
│   ├── Fields/DiscordUserIdFields.php       管理者ユーザーフォームの Discord ID 欄
│   ├── Http/Controllers/
│   │   ├── DiscordAuthController.php        /login, /callback
│   │   ├── DiscordLinkController.php        /link, /link (POST), /link/cancel, /link/finish
│   │   ├── DiscordCheckpointController.php  /checkpoint
│   │   ├── DiscordUnlinkController.php      POST /unlink
│   │   ├── DiscordAccountController.php     client API /status
│   │   ├── DiscordAdminController.php       admin API /overview, /users, PUT・DELETE /users/{user:uuid}/link, DELETE /links/{discordId}
│   │   └── DiscordUpdateController.php      admin API /updates/status, /updates/check, /updates/apply, /updates/auto
│   ├── Models/DiscordAuthLink.php
│   ├── Services/DiscordOAuthClient.php      Discord OAuth2 3 エンドポイント
│   ├── Services/DiscordAccountLinker.php    連携の作成・置換・解除
│   ├── Services/DiscordSession.php          state / pending link / 2FA intent のセッション管理
│   ├── Services/GitHubReleaseClient.php     GitHub Releases API／アセットダウンロード（リダイレクト検証付き）
│   ├── Services/ExtensionUpdater.php        更新チェック・適用・毎日の自動更新
│   ├── Services/UpdateStateStore.php        最終チェック／更新結果の保存（extension_settings の内部キー）
│   └── Support/
│       ├── DiscordConfig.php                .env 読み取り（.env パースのフォールバック付き）
│       ├── DiscordSettings.php              拡張設定の型付きアクセス
│       ├── ReleasePayload.php               リリース JSON の検証（下書き・プレリリース除外、SemVer、アセット検証）
│       ├── ReleaseUrlPolicy.php             許可する GitHub URL（SSRF・リダイレクト先検証）
│       ├── SafeRedirect.php                 オープンリダイレクト防止
│       ├── SemVer.php                       X.Y.Z の厳密比較
│       ├── Sha256Sums.php                   SHA256SUMS.txt の解析と hash_equals 検証
│       ├── Snowflake.php                    Discord ID / Guild ID 検証
│       └── UsernameGenerator.php            Discord 名から Pterodactyl ユーザー名生成
├── src/client/                              フロントエンド（Extension SDK 2.0）
│   ├── index.tsx                            setup(): slots / screens / forms / guest fallback / footer
│   ├── config.js, format.js                 純粋関数（単体テスト対象）
│   ├── api.ts                               http 呼び出し
│   ├── login/DiscordLoginSlot.tsx           ログイン画面スロット
│   ├── login/guest-login-button.js          ゲストページ用フォールバック DOM 注入
│   ├── footer/yuushi-labs-footer.js         全ページフッター（Yuushi-Labs 2026 / 2026-YYYY、他拡張との担当連携）
│   ├── fields/DiscordUserIdField.tsx        管理画面のユーザーフォーム拡張
│   ├── account/AccountDiscordScreen.tsx     /account/discord
│   └── admin/AdminDiscordScreen.tsx         /panel/discord-auth
└── test/, tests/php/                        フロント（node --test）／PHP 純粋関数チェック
```

---

## 3. セットアップ

### 3.1 Discord Developer Portal

1. [Discord Developer Portal](https://discord.com/developers/applications) で **New Application** を作成します。
2. **OAuth2** ページで Client ID と Client Secret を確認します（Client Secret は再表示できないので安全に保管）。
3. **OAuth2 → Redirects** に、下記の Redirect URI を **完全一致**で追加します。
   - 既定: `https://<パネルのドメイン>/discord-auth/callback`
   - 正確な値は、インストール後の管理者ページ `/panel/discord-auth`（後述）に表示される Redirect URI をコピーできます。
4. 要求するスコープは拡張側で指定するため、Portal 側でのスコープ設定は不要です。
   - 通常: `identify` `email`
   - 「許可する Discord サーバー」を 1 つ以上設定した場合: `guilds` も要求

### 3.2 `.env` の設定

Panel の `.env` に以下を追記します（`.env.example` も同梱）。

```dotenv
DISCORD_CLIENT_ID=ここにClient ID
DISCORD_CLIENT_SECRET=ここにClient Secret
# 任意。未指定なら https://<パネル>/discord-auth/callback を自動生成
# DISCORD_REDIRECT_URI=https://panel.example.com/discord-auth/callback
```

| キー | 必須 | 説明 |
| --- | --- | --- |
| `DISCORD_CLIENT_ID` | ○ | Discord アプリケーションの Client ID（数字）。15〜25 桁の数字のみ有効。 |
| `DISCORD_CLIENT_SECRET` | ○ | Client Secret。**DB にもフロントエンドにも保存・出力されません**（管理者ページは設定済みかどうかの boolean のみ表示）。 |
| `DISCORD_REDIRECT_URI` | 任意 | Redirect URI の上書き。`http(s)://…` 形式のみ受け付け、不正な値は無視して自動生成にフォールバック。 |

> 拡張はプロセスの環境変数（`$_ENV` / `$_SERVER` / `getenv`）を読み、Panel が設定キャッシュを使っていて `.env` が読み込まれない場合は `.env` ファイルを読み取り専用で解析して同じキーを探します。それでも反映されない場合は `php artisan config:clear`（または設定キャッシュの再生成）を行ってください。

### 3.3 リリース版（.pteroext）からのインストール

配布アーカイブは GitHub Releases に添付されています。

- リリース一覧: <https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases>
- 最新リリースの固定 URL: `https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/latest/download/pterodactyl-discord-auth.pteroext`

| 添付ファイル | 用途 |
| --- | --- |
| `pterodactyl-discord-auth-vX.Y.Z.pteroext` | バージョン固定の拡張パッケージ（このファイルを保存する） |
| `pterodactyl-discord-auth.pteroext` | 同じ中身の固定ファイル名版（常に最新リリースを指す URL で取得できる） |
| `SHA256SUMS.txt` | 上記 2 ファイルの SHA-256 チェックサム |

1. Releases ページから `pterodactyl-discord-auth-vX.Y.Z.pteroext` と `SHA256SUMS.txt` を同じフォルダにダウンロードし、チェックサムを確認します（同じ内容なので `OK` が 2 行出れば一致）。

   ```sh
   cd ~/Downloads
   sha256sum -c SHA256SUMS.txt
   ```

2. Panel の管理画面 **Admin → Extensions** から `.pteroext` をアップロードしてインストール・有効化するか、Panel のディレクトリで CLI を実行します。

   ```sh
   php artisan p:extension:install /path/to/pterodactyl-discord-auth-v1.1.0.pteroext --enable
   ```

3. Panel の `.env` に Discord の認証情報を追記し（3.2）、管理者ページ `/panel/discord-auth` で「Discord 認証」を有効にします（5章・6.1）。

有効化時に `database/migrations` のマイグレーションが自動実行され、`discord_auth_links` テーブルが作成されます。

アーカイブは `php artisan p:extension:pack` と同じ構成（ルート直下に `extension.json` と `composer.json`、`routes/` `database/` `resources/` `dist/` `src/` を収録、`.map`・テスト・隠しファイルは除外）の ZIP です。

### 3.4 更新

1. 新しいバージョンの `pterodactyl-discord-auth-vX.Y.Z.pteroext` を Releases からダウンロードし、必要なら 3.3 と同じくチェックサムを確認します。
2. `--replace` を付けて入れ替えます（**Admin → Extensions** から同じ ID の拡張を再インストールして置き換えることもできます）。有効な拡張は `--replace` だけで有効なまま移行も実行されます。無効にしていた拡張を入れ替えて有効にする場合は `--enable` を付けます。

   ```sh
   php artisan p:extension:install /path/to/pterodactyl-discord-auth-v1.1.0.pteroext --replace --enable
   ```

3. ブラウザをフルリロードすると新しいフロントエンドが読み込まれます。`.env`・拡張設定（`extension_settings`）・連携データ（`discord_auth_links`）はそのまま引き継がれます。

> v1.1.0 からは管理画面 `/panel/discord-auth` の「アップデート」カードからも更新できます（「今すぐ確認」→「今すぐ更新」、または「自動アップデートを有効にする」で毎日1回の自動更新）。

### 3.7 自動アップデート（GitHub Releases 連携）

- **既定 OFF（安全側）**: 拡張を有効にすると、1日1回のスケジュール（`registerSchedule` → `discord-auth:update-check`、`->name()` → `->withoutOverlapping()` → `->daily()`）が GitHub Releases の最新版を確認し、結果を保存します。新しいバージョンがあれば管理画面 `/panel/discord-auth` の上部に通知と **「今すぐ更新」** ボタンが表示されます。
- **手動**: 「今すぐ確認」ボタン（`POST /api/admin/extensions/discord-auth/updates/check`）でいつでも確認できます。
- **ワンクリック更新**: 「今すぐ更新」（`POST …/updates/apply`）は [releases/latest](https://api.github.com/repos/yuushi-labs/Pterodactyl-discord-auth/releases/latest) を取得して以下をすべて満たした場合だけ、Panel v2.0.0 公式契約 `Pterodactyl\Contracts\Extensions\InstallsExtensions::install($path, enable: true, replace: true)` で上書きします。
  1. 下書き・プレリリースでなく、タグが `vX.Y.Z`（`SemVer` の厳密な比較で現在版より新しい）であること
  2. パッケージ（`pterodactyl-discord-auth-vX.Y.Z.pteroext` または `pterodactyl-discord-auth.pteroext`）と `SHA256SUMS.txt` が、GitHub Releases の許可された URL（`https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/download/...`）にあること
  3. ダウンロードはリダイレクトを自動追従せず 1 ホップずつ検証（`github.com` のアセット URL と GitHub のアセット保存先 `objects.githubusercontent.com` / `release-assets.githubusercontent.com` の HTTPS のみ）。タイムアウト 30 秒、サイズ上限（パッケージ 20 MiB、チェックサム 64 KiB）
  4. `SHA256SUMS.txt` に記載された SHA-256 とダウンロードしたパッケージの SHA-256 が **`hash_equals` で完全一致** すること
  5. 一時ファイルは `finally` で必ず削除（成否を問わず）、更新処理は `Cache::lock` で二重実行を防止
- **設定トグル**: `/panel/discord-auth` の「自動アップデートを有効にする」を ON（`auto_update`）にすると、日次のスケジュールが確認だけでなく自動適用も行います。OFF のままでも日次の確認と通知・手動更新は行われます。
- **更新の実行**: 更新 API（`/updates/*`）はすべて admin API スタック＋ `RequireSessionAuthentication` の中にあり、コントローラでも `root_admin` を再確認します（403）。コア予約パス（`/settings`, `/icon`, `/enable`, `/disable`, `/forms`）は使いません。
- 更新後はブラウザをフルリロードしてください。拡張設定・連携データは引き継がれます。

### 3.5 アンインストール

```sh
# 止めるだけならこれ（拡張設定・連携データは残ります）
php artisan p:extension:disable discord-auth

# ファイル・公開アセット・インストール記録を削除
php artisan p:extension:remove discord-auth
```

管理画面の **Admin → Extensions** からも無効化・削除できます。Panel 標準の削除はデータを残す仕様で、`discord_auth_links` テーブルと拡張設定（`extension_settings` の `extension = 'discord-auth'` の行）はそのまま残ります。完全に消したい場合はデータベースで次を実行してください。

```sql
DROP TABLE discord_auth_links;
DELETE FROM extension_settings WHERE extension = 'discord-auth';
```

Panel の `.env` から `DISCORD_CLIENT_ID` / `DISCORD_CLIENT_SECRET` / `DISCORD_REDIRECT_URI` を削除し、必要なら Discord Developer Portal 側のアプリも整理してください。

### 3.6 自分でビルド・パッケージする場合

```sh
# 依存の取得（SDK 2.0.0。Panel チェックアウトの SDK をローカルで使う場合も package.json は改変しないこと）
npm install

# テスト（node --test）・型チェック（tsc）・ビルド（vite build → dist/client.js と画面チャンク）
npm run check

# 任意: PHP の純粋関数チェック
php tests/php/run.php

# 配布アーカイブ（release/ に discord-auth.pteroext と discord-auth-v1.1.0.pteroext。公開リリースでは
# pterodactyl-discord-auth.pteroext / pterodactyl-discord-auth-v1.1.0.pteroext に改名して添付）
npm run pack
```

Panel v2 の `p:extension:pack` でも同じ構成のアーカイブを作れます（既定の出力名は `discord-auth-1.1.0.pteroext`）。

```sh
php artisan p:extension:doctor /path/to/Pterodactyl-discord-auth
php artisan p:extension:pack   /path/to/Pterodactyl-discord-auth
```

> ローカル開発で Panel チェックアウト内の `packages/sdk` を参照する場合は `npm install --save-dev /path/to/panel/packages/sdk` のように一時的に入れ、`package.json` / lockfile に `file:` パスを**残さない**ようにしてください。`tsconfig.json` の `preserveSymlinks: true` はそのまま維持してください。
> `.github/workflows/release.yml` は `v*` タグ push（または手動実行）で、Panel `v2.0.0` の `packages/sdk` を一時チェックアウトして `npm test` → `npm run typecheck` → `npm run build` → `npm run pack` 相当を実行し、`pterodactyl-discord-auth.pteroext`・`pterodactyl-discord-auth-vX.Y.Z.pteroext`・`SHA256SUMS.txt` を GitHub Release に添付します。`extension.json` と `package.json` の `version`、タグ名がすべて一致しない場合は失敗します。

---

## 4. ルート一覧

### 4.1 ルートパス（マニフェストの `routes.root: ["discord-auth"]`、`web` ミドルウェア＋`throttle:extensions.root`）

| メソッド | パス | 認証 | レート制限 | 役割 |
| --- | --- | --- | --- | --- |
| GET | `/discord-auth/login` | ゲスト可（ログイン中は自動で連携モード） | 30/分 | `state` 生成→セッション保存→Discord Authorize URL へリダイレクト。任意で `?redirect=/内部パス`（安全検証あり）。 |
| GET | `/discord-auth/callback` | ゲスト可（連携モードはログイン中のみ） | 30/分 | `state` 検証→トークン交換→`/users/@me`（＋必要なら `/users/@me/guilds`）。ログイン／連携／自動作成／pending 保存を分岐。 |
| GET | `/discord-auth/link` | ゲスト | 既定（120/分） | 連携フォーム表示。pending が無い・期限切れは案内ページ。 |
| POST | `/discord-auth/link` | ゲスト | 10/分 | ユーザー名/メール＋パスワード検証→連携→ログイン（2FA 有効なら checkpoint 経由）。 |
| POST | `/discord-auth/link/cancel` | ゲスト | 既定 | pending 破棄→`/auth/login`。 |
| GET | `/discord-auth/link/finish` | 要ログイン（`auth`,`auth.session`,`RequireTwoFactorAuthentication`） | 既定 | 2FA 完了後の連携確定→`/account/discord?linked=1`。 |
| GET | `/discord-auth/checkpoint` | ゲスト（要 pending checkpoint） | 既定 | 2FA コード入力ページ。Panel 本体の `POST /auth/login/checkpoint` を fetch で呼ぶ。 |
| POST | `/discord-auth/unlink` | 要ログイン（`auth`,`auth.session`,`RequireTwoFactorAuthentication`） | 既定 | 自分の連携を解除（JSON またはリダイレクト）。 |

すべて `web` グループの CSRF 保護下にあります（POST は `@csrf` または `X-CSRF-TOKEN` 必須）。

### 4.2 クライアント API（`/api/client/extensions/discord-auth`）

| メソッド | パス | 役割 |
| --- | --- | --- |
| GET | `/status` | ログイン中ユーザーの連携状態（`linked`, `discord_id`, `discord_username`, `discord_avatar`, `linked_at`, `enabled`, `configured`）。 |

### 4.3 管理 API（`/api/admin/extensions/discord-auth`、管理者 API スタック＝root 管理者のみ）

| メソッド | パス | 役割 |
| --- | --- | --- |
| GET | `/overview` | `.env` 状態（boolean のみ）、Redirect URI、拡張設定、連携済みユーザー一覧（最新 500 件＋総数）。 |
| GET | `/users?search=…&limit=…` | 「ユーザー連携」用の Pterodactyl ユーザー検索（セッション認証必須）。ユーザー名・メール・名前・連携済み Discord ID で絞り込み、既定 50 件・最大 100 件。各ユーザーの現在の連携（`discord`）付き。 |
| PUT | `/users/{user:uuid}/link` | ボディ `{ "discord_id": "17〜20桁" }` でユーザーに Discord ID を連携、または現在の連携を上書き（セッション認証必須）。検証エラーは 422、別ユーザーが使っている Discord ID は 409。 |
| DELETE | `/users/{user:uuid}/link` | 指定ユーザーの連携を解除（セッション認証必須、未登録なら 404）。 |
| DELETE | `/links/{discordId}` | 指定 Discord ID の連携を解除（セッション認証必須）。 |
| GET | `/updates/status` | 現在のバージョン、確認済みの最新バージョン、更新可否、`auto_update`、最終確認／更新日時、エラー（セッション認証必須）。 |
| POST | `/updates/check` | GitHub Releases の最新版を今すぐ確認して結果を保存（セッション認証必須）。 |
| POST | `/updates/apply` | 最新版をダウンロード・SHA-256 検証して上書きインストール（セッション認証必須、新しい版がなければ 422）。 |
| POST | `/updates/auto` | ボディ `{ "enabled": true|false }` で「自動アップデートを有効にする」を保存（セッション認証必須）。 |
| PATCH | `/api/admin/extensions/discord-auth/settings` | **Panel 本体の拡張設定 API**。設定定義（後述）にもとづいて検証・保存。 |

`{user:uuid}` は Panel v2 の `User` モデルが `#[RouteKey('uuid')]` のためです（`{user}` だけでは数値 ID で解決されて 404 になる）。画面からは `user.uuid` を送ります。`/settings`・`/icon`・`/enable`・`/disable`・`/forms` は Panel が拡張用に予約しているパスなので使いません。

---

## 5. 設定項目（`extension_settings`）

拡張の設定は Panel の `extension_settings` テーブル（SDK の `registerSettings`）に保存されます。管理者ページ `/panel/discord-auth` と、Panel 標準の **Admin → Extensions** の拡張設定フォームの両方から変更できます。

| キー | 型 | 既定 | 公開先 | 説明 |
| --- | --- | --- | --- | --- |
| `enabled` | toggle | `false` | フロント・ゲスト | Discord 認証全体の ON/OFF。OFF で `/discord-auth/*` のログイン・連携・コールバックが停止。 |
| `login_trigger` | select (`button` / `auto`) | `button` | フロント・ゲスト | `button`: ログイン画面にボタン表示。`auto`: 加えて `/auth/login` を開くと自動で `/discord-auth/login` へ移動（`?local=1` で回避、30 秒クールダウンあり）。 |
| `allow_registration` | toggle | `false` | フロント設定（サインイン後のみ） | 未連携 Discord アカウントの新規 Pterodactyl アカウント自動作成を許可。作成されるのは常に一般ユーザー。 |
| `require_verified_email` | toggle | `true` | 同上 | 自動作成に Discord の `verified === true`（メール確認済み）を必須にする。 |
| `allow_link_flow` | toggle | `true` | 同上 | 未連携時に `/discord-auth/link` の「Pterodactyl ログインで連携」画面を許可する。 |
| `allowed_guild_ids` | list（17〜20桁の数字・最大10件） | `[]` | 同上 | 空なら全 Discord サーバーを許可。設定時は `guilds` スコープを要求し、いずれかのサーバーに参加しているアカウントのみ許可。 |
| `auto_update` | toggle | `false` | 管理画面・Admin → Extensions のみ | ON で毎日1回のスケジュールが確認に加えて自動適用も行う（SHA-256 検証必須）。OFF でも日次確認・通知・「今すぐ更新」での手動更新は使える。 |

`enabled` と `login_trigger` は `->frontend()->public()` のため、**ゲストのログイン画面にも `ctx.config` として届きます**（これが無いと Panel はゲストページに拡張バンドルを配信しません）。シークレットや `DISCORD_CLIENT_*` の値はフロントエンド構成に含まれません。

---

## 6. 画面

### 6.1 管理者ページ `/panel/discord-auth`

> **v1.0.1 での変更**: 管理者画面のパスを `/panel/settings/discord` から `/panel/discord-auth` に変更しました。Panel v2.0.0 のコア管理画面が先頭セグメント `settings` を使っているため、旧パスは `screen "settings/discord" collides with core in admin` で読み込みに失敗していました。v1.0.0 から更新する場合は `--replace` で入れ替えたあとブラウザをフルリロードしてください（旧 URL のブックマークは新しい URL に置き換えてください）。
>
> **v1.0.2 での変更**: 「ユーザー連携」カードを追加しました。ユーザーを検索して選び、Discord ユーザー ID を入力して連携・上書き更新・解除できます。
>
> **v1.1.0 での変更**: 「アップデート」カードを追加しました。GitHub Releases の確認、ワンクリック更新、自動アップデートの ON/OFF ができます。新しいバージョンがあるときは画面上部にも通知と「今すぐ更新」ボタンが表示されます。

- **アップデート**: 現在のバージョン、確認済みの最新バージョン（更新可能ならバッジ表示）、最終チェック日時、Release ページへのリンク、最終更新結果、確認中／更新中のエラー表示。「今すぐ確認」「今すぐ更新（vX.Y.Z）」、「自動アップデートを有効にする」スイッチ（即時保存）。更新中はボタンを無効化し二重実行を防止します。
- **環境変数の状態**: `DISCORD_CLIENT_ID` / `DISCORD_CLIENT_SECRET` が設定済みかどうか（設定済み／未設定の Badge のみ。値は返しません）、`DISCORD_REDIRECT_URI` 上書きの有無。
- **Redirect URI**: コピー可能な形で表示（Discord Developer Portal に登録する値）。
- **ログイン設定**: `enabled`（Switch）、`login_trigger`（Select）、`allow_registration`（Switch）、`require_verified_email`（Switch）、`allow_link_flow`（Switch）、`allowed_guild_ids`（TextArea、17〜20桁を検証してから保存）。保存は Panel 本体の `PATCH /api/admin/extensions/discord-auth/settings`。
- **ユーザー連携**: Pterodactyl ユーザーを検索付きドロップダウン（ユーザー名・メール・名前・連携済み Discord ID で検索。SDK の `Select` の `onSearchChange` を使い 250ms デバウンス）から選び、選択中ユーザーの現在の連携（Discord ユーザー名・ID・連携日時）を表示。Discord ユーザー ID を入力して「連携する」／「連携を更新する」（17〜20桁を入力時に検証）。既存の連携と異なる ID に差し替えるときのみ上書き確認を出し、同じ ID ならその旨を通知します。選択中ユーザーの「連携解除」も可能（確認付き）。
- **連携済みユーザー**: Pterodactyl ユーザー名・メール・管理者フラグ、Discord ユーザー名・ID、連携日時、行ごとの「このユーザーを選択」（「ユーザー連携」カードへ反映）と「連携解除」（確認ダイアログあり）。
- 権限: `area: admin` の画面は root 管理者のみ。API 側でも `root_admin` を再確認（不足時 403）。

### 6.2 ユーザー画面 `/account/discord`

- 連携状態: 連携済みなら Discord ユーザー名・ID・連携日時・アバター、「連携解除」（`window.confirm` 付き）。
- 未連携なら「Discord と連携する」（`/discord-auth/login?mode=link` へ遷移）。
- Discord 認証が無効／`.env` 未設定のときは理由を表示して連携ボタンを隠します。

### 6.3 管理画面のユーザーフォーム（Discord ID 欄）

- `registerFields(User::class, DiscordUserIdFields::class)` により、**Admin → Users** の作成・編集フォームに「Discord ID」欄が追加されます。
- 検証: `nullable` / `string` / `max:20` / 17〜20桁の数字 / `discord_auth_links.discord_id` のユニーク（編集時は自ユーザーを除外）。エラーメッセージは日本語。
- 保存: 入力 → `discord_auth_links` を `updateOrCreate`（ユーザー名・アバターは未取得のため null）。空欄 → 連携解除。管理者が登録した ID でもコールバックでそのままログインできます。

### 6.4 ログイン画面の「Discord でログイン」

- `slots.register('auth.login.form.after', …)` でフォーム下部（ログインボタンの直後）に描画。
- Panel v2.0.0 はゲストページに `ui.views` / `ui.screens` を渡しないため、スロットが描画されないケースに備えて `src/client/login/guest-login-button.js` が `/auth/login` のパスワード入力フォームを検出して同じボタンを DOM 注入します。
  - マーカー属性 `data-discord-auth-login-button` をスロット（`slot`）とフォールバック（`guest`）で共有し、**スロットが描画済みなら注入しない／後からスロットが描画されたらフォールバックを削除**します（常に最大 1 個）。
  - `MutationObserver` と `popstate` でページ遷移を監視し、`/auth/login` を離れるとボタンを除去。`installGuestLoginButton()` の戻り値／`uninstallGuestLoginButton()` で監視解除とボタン削除を行えます。
  - `login_trigger = auto` のときは、条件（ログインページ・未ログイン・`?local=1` なし・30 秒クールダウン外）を満たす場合のみ `/discord-auth/login` へ 1 回移動します。

### 6.5 未連携時の連携ページ（Pterodactyl ログイン画面デザイン）

- v1.1.0 で `resources/views/layout.blade.php` を Pterodactyl Panel v2.0.0 classic テーマのログイン画面（`AuthLayout` / `AuthCard`）に合わせて刷新しました。`/discord-auth/link`（未連携時の連携ページ）・`/discord-auth/checkpoint`（2FA）・案内ページ（`message`）が共通でこのレイアウトを使います。
- パネルと同じトークン（`--background` / `--card` / `--primary` / `--border` / `--muted-foreground` / `--destructive` / `--radius`、トークンは Panel 同梱の `packages/sdk/panel.css` と同値）を使い、`<html class="dark">`（Pterodactyl 既定のダーク）と `:root`（ライト）の両方に対応します。テーマ情報（`$theme->htmlAttributes()` / `$theme->style()`）が利用できるときはパネルの現在のテーマ・スキーム（ライト/ダーク）に追従し、無い場合は `prefers-color-scheme` に従います。
- ブランドロゴはパネルで設定されたロゴ（`$siteConfiguration['logo']`）があればそれを、無ければ Pterodactyl のマーク（SVG）を表示します。フォントはパネル同様 `IBM Plex Sans`（`/assets/fonts/ibm-plex-sans-latin-wght-normal.woff2`、無ければシステムフォント）。
- カード（`md:` 以上で ブランド＋フォームの横並び、`xl:` で最大幅 43.75rem）、入力欄（2px ボーダー・`--radius * 0.6` の角丸・フォーカス時に `--primary` 枠とリング）、ボタン（`--primary` の塗り／`--border` のアウトライン、大文字・`tracking-wide`）、エラーのアラートはパネルのスキンに合わせています。
- 画面下部に Pterodactyl の著作権表記（`© 2015 - YYYY Pterodactyl Software`）に続けて **`Yuushi-Labs 2026`**（サーバー時刻が 2027 年以降は `Yuushi-Labs 2026-YYYY`、PHP のサーバー年 `date('Y')` から算出）を表示します。
- 既存の送信先（`POST /discord-auth/link`）・フィールド名（`user` / `password`）・`@csrf`・キャンセル（`POST /discord-auth/link/cancel`）・2FA ページの ID と `POST /auth/login/checkpoint` への fetch は**変更していません**。２FA の fetch 用に `<meta name="csrf-token">` を共通レイアウトに追加しました。

### 6.6 全ページフッター（3 拡張連携プロトコル）

- `src/client/footer/yuushi-labs-footer.js` が、ログイン済みページ（`PageFooter`）とゲストのログイン画面（`AuthCard`）の Pterodactyl 著作権表記（`pterodactyl.io` へのリンクを含む `2015` の行）の直下に `Yuushi-Labs 2026`、を挿入します。
- **担当プロトコル**（`Pterodactyl-ja`・`self-serve` と共通）:
  - 担当フラグ: `window.__yuushiLabsFooterOwner`（この拡張は `"discord-auth"`）
  - DOM 属性: `data-yuushi-labs-footer="1"` と `data-owner="discord-auth"`
  - すでに他拡張が `window.__yuushiLabsFooterOwner` を宣言済み **かつ** `[data-yuushi-labs-footer="1"]` が存在していれば、何もしません（譲る）。
  - 未担当なら自分が担当を宣言し、**挿入直前にも** `[data-yuushi-labs-footer="1"]` が無いことを確認してから挿入します。
- **サーバー年**: 同一オリジンへの `HEAD` リクエストの `Date` レスポンスヘッダーから年を取り、取得に失敗した場合のみブラウザの `new Date().getFullYear()` を使います。`<= 2026` は `Yuushi-Labs 2026`、`>= 2027` は `Yuushi-Labs 2026-${year}`。
- SPA の画面遷移（フッターの再描画）に追従するため `MutationObserver` と `popstate` で監視し、`installYuushiLabsFooter(window, document)` の戻り値または `uninstallYuushiLabsFooter(document)` で後片付けできます。

---

## 7. 認証・連携フロー

### 7.1 ログイン（ゲストが `/discord-auth/login` → `/discord-auth/callback`）

1. `state = bin2hex(random_bytes(32))`（256-bit）を生成し、セッションに `state` / `mode` / `redirect_uri` / `redirect`（検証済みの内部パスのみ）/ 有効期限（10 分）を保存。
2. Discord の認可 URL へ外部リダイレクト（スコープ `identify email`、Guild 制限時は `guilds` 追加）。
3. コールバックでセッションの OAuth 情報を**取り出して即破棄**（1 回限り）。`hash_equals` で `state` を厳密比較。`error`・`code` 欠落・期限切れ・不一致は案内ページを表示。
4. `code` をトークンに交換（`client_secret` はサーバー間通信のみ・ログ出力なし）し、`/users/@me` を取得。Guild 制限がある場合は `/users/@me/guilds` と照合。
5. 分岐:
   - **`discord_id` が既に連携済み**（管理者が事前登録した ID を含む）→ `CompletesLogins::complete($user)`。2FA 無効ならそのままセッション確立（`session()` 再生成＋ログイン＋`auth:success` アクティビティ記録）、2FA 有効なら `/discord-auth/checkpoint` へ。
   - **未連携 & `allow_registration` ON & メール確認済み（設定依存）& メール重複なし** → `CreatesUsers` 契約（Panel 本体のユーザー作成処理）で一般ユーザーを作成し、同一トランザクションで連携行を作成 → `complete($user)` でログイン。メールアドレス・ユーザー名・Discord ID の衝突や検証失敗時は連携フローへフォールバック。
   - **それ以外**（新規登録 OFF、メール衝突、未確認メール、メール無し、登録失敗）→ セッションに **pending 情報（`discord_id` / `discord_username` / `discord_email` / `discord_avatar` と理由のみ。アクセストークンは保存しない）を 10 分間**置き、`/discord-auth/link` へ。

### 7.2 未連携時の連携画面（`/discord-auth/link`）

1. 「この Discord アカウント（ユーザー名・ID）はまだ Pterodactyl アカウントに連携されていません」と理由（登録無効／メール衝突／未確認メール等）を表示。
2. Pterodactyl のユーザー名またはメール＋パスワードを検証（`Hash::check`、失敗時はユーザー有無で応答を変えない汎用メッセージ、レート制限 10/分）。
3. 2FA 有効アカウント: `CompletesLogins::complete($user)` でチェックポイント発行 → `/discord-auth/checkpoint` → Panel 本体の `/auth/login/checkpoint` で認証完了 → `/discord-auth/link/finish` で連携確定。
4. 2FA 無効アカウント: 連携行を保存 → pending 破棄 → `CompletesLogins::establish($user)`（セッション再生成・ログイン・活動記録）→ `/` へ。
5. キャンセル: `POST /discord-auth/link/cancel` で pending 破棄 → `/auth/login`。
6. 既に別ユーザーに連携済みの Discord ID だった場合は案内ページ（連携は上書きしません）。

### 7.3 ログイン中の連携（`/account/discord` → `/discord-auth/login?mode=link`）

- ログイン中のユーザーは常に「連携モード」になり、`user_id` をセッションに控えてコールバック時に同一ユーザーであることを確認。
- 別ユーザーと重複しない場合のみ現在ユーザーの連携を作成・更新（既存の別 Discord ID は置き換え）し、`/account/discord?linked=1` へ。

### 7.4 2FA チェックポイント（`/discord-auth/checkpoint`）

- 表示時に `CompletesLogins::pendingCheckpoint()` を確認し、確認トークンと遷移先（`login` なら元のリダイレクト先または `/`、`link` なら `/discord-auth/link/finish`）をページに埋め込みます。
- コードは Panel 本体の `POST /auth/login/checkpoint` に JSON で送信（`X-CSRF-TOKEN` ヘッダー）。TOTP 検証・リカバリコード消費・リプレイ防止・活動記録は Panel 本体の処理がそのまま使われます。

---

## 8. セキュリティ

- **シークレット**: `DISCORD_CLIENT_SECRET` はサーバー（`.env`）のみ。DB に保存せず、API は設定有無の boolean だけを返し、ログ・例外メッセージ・フロントエンドに値を出しません。Discord のアクセストークンも保存・ログ出力しません（コールバック処理中のメモリのみ）。
- **OAuth state**: 256-bit ランダム、セッション紐付け、10 分有効、コールバックで即破棄、`hash_equals` 比較。
- **セッション固定対策**: ログイン完了は Panel の `CompletesLogins`（`establish()` がセッションを再生成）を使用。
- **CSRF**: すべての POST は `web` ミドルウェアの CSRF 保護。フォームは `@csrf`、fetch/axios は `X-CSRF-TOKEN` ヘッダー（`meta[name="csrf-token"]`）を送信。
- **オープンリダイレクト防止**: `redirect` は `SafeRedirect::local()` が同一サイトの絶対パスのみ許可（`//`・スキーム・バックスラッシュ・制御文字・エンコードされた `\` 等を拒否、`/discord-auth/*` と `/auth/logout` も拒否）。外部リダイレクトは Discord の固定 URL のみ。
- **レート制限**: `/login`・`/callback` 30/分、`POST /link` 10/分（加えて SDK の `throttle:extensions.root` 120/分）。
- **権限**: 管理 API は管理者 API スタック（root 管理者のみ、403）＋コントローラ内でも `root_admin` を再確認。`/overview` 以外の管理 API（`/users`、`PUT`・`DELETE /users/{user:uuid}/link`、`DELETE /links/{discordId}`）はセッション認証必須（API キー不可）。`/unlink`・`/link/finish` は `auth` + `auth.session` + `RequireTwoFactorAuthentication`。
- **管理者によるユーザー連携**: Discord ID は 17〜20桁の Snowflake のみ受け付け（422）、1 つの Discord アカウントを複数ユーザーに連携できないよう `discord_auth_links` のユニーク制約と事前チェックの両方で拒否（409、既存オーナー名を表示）。既存連携を別の ID に差し替えると古い Discord ユーザー名・アバターは消去され、新しい Discord アカウントの初回ログインで埋まります。
- **2FA**: 2FA 有効ユーザーは Discord ログイン・連携のどちらでも必ず Panel 標準の 2FA チェックポイントを通過してからログイン／連携されます。Panel が 2FA を必須にしている設定（`pterodactyl.auth.2fa_required`）もルートミドルウェアで尊重。
- **新規登録**: `root_admin = false` 固定。管理者が ON にした場合とメール確認済み（既定）の場合のみ。既存メールアドレスとは衝突させません。
- **ユーザー列挙対策**: 連携フォームの認証失敗は「ユーザー名・メールアドレスまたはパスワードが正しくありません」の単一メッセージ。ユーザー不在時も `Hash::make` で時間差を緩和。

---

## 9. 既知の制約・注意点

- **実画面での動作確認は未実施**: このリポジトリは Panel 実行環境なしで実装・静的検証（TS 型チェック／vite build／node 単体テスト／PHP 構文チェック／PHP 純粋関数テスト）を行っています。実際の Panel v2.0.0 上での OAuth ラウンドトリップ、Blade 表示、`p:extension:doctor` / `p:extension:pack` は環境側で確認してください。
- **2FA の扱い**: 2FA 有効ユーザーは `/discord-auth/checkpoint` でコード入力が必要です（TOTP・リカバリコード対応）。WebAuthn／パスキーなどの Panel 追加要素は Panel 本体の実装に依存します。
- **Guild 制限**: `/users/@me/guilds` は Discord の一般ユーザー上限（200 サーバー）を 1 ページで取得します。Discord 側で `guilds` スコープの同意が必要です。`allowed_guild_ids` は最大 10 件です。
- **Discord アカウント**: `email` スコープでメールアドレスが返らないアカウント（電話番号のみ等）は自動登録できず、連携フローになります。Discord の `global_name` を `name_first`、`Discord` を `name_last` として登録します。自動作成時のユーザー名は Discord ユーザー名から生成した 3〜24 文字（`[a-z0-9._-]`、先頭末尾は英数字）です。
- **メール送信**: 自動作成時は Panel 本体の `CreatesUsers` 契約を通すため、Panel 標準のアカウント作成通知メール（設定用リンク付き）がキュー経由で送られます。
- **管理者が登録した Discord ID**: 表示名は空欄（`discord_username` は null）。ログインは可能で、連携画面からの再連携や解除も可能です。
- **アバター画像**: フロントは Discord CDN（`cdn.discordapp.com`）の画像 URL を表示します。閉じたネットワークでは表示されない場合があります。
- **拡張の削除**: アンインストールしても `discord_auth_links` テーブルは残ります（必要に応じて手動で削除してください）。
- **設定変更の反映**: フロントエンド構成（ゲスト含む）は次のフルページロードから反映されます。

---

## 10. トラブルシュート

| 症状 | 確認・対処 |
| --- | --- |
| ログイン画面に「Discord でログイン」ボタンが出ない | 拡張が有効か（`php artisan p:extension:list`）、管理者ページ `/panel/discord-auth` の `enabled` が ON か、`login_trigger` の値、設定変更後はブラウザをフルリロードしたか。 |
| Discord 側で `invalid_redirect_uri` / Redirect URI の不一致と出る | Discord Developer Portal の **OAuth2 → Redirects** に、管理者ページに表示される Redirect URI を **完全一致**（スキーム・ホスト・パス・末尾スラッシュまで）で登録しているか。`DISCORD_REDIRECT_URI` を設定している場合はその値が使われます。リバースプロキシ配下なら Panel の `APP_URL` が外部 URL になっているか確認し、変更後は `php artisan config:clear`。 |
| 「state が一致しない／期限切れ」と出る | `state` は 256-bit・**10 分有効・1 回限り**です。ログイン画面を開き直した、コールバックを 2 回開いた、10 分を超えた場合は `/auth/login` からやり直してください。セッション Cookie が保存されること（`http`/`https` 混在やホスト名違いでないこと）も確認します。 |
| `.env` に書いたのに管理画面で「未設定」になる | キー名の綴り（`DISCORD_CLIENT_ID` / `DISCORD_CLIENT_SECRET`）、`php artisan config:clear` または設定キャッシュの再生成、Panel の実行ユーザーが `.env` を読めるかを確認します。拡張はプロセスの環境変数に無い場合 `.env` を読み取り専用で解析します。 |
| 2FA 有効アカウントで毎回コードを求められる | 仕様です。2FA を有効にしたユーザーは Discord ログイン・連携のどちらでも Panel 標準の `/discord-auth/checkpoint`（TOTP・リカバリコード）を通過します。 |
| `/discord-auth/link` で「連携するアカウントがありません」系の案内になる | 未連携情報（pending）の有効期限は 10 分です。期限切れ・キャンセル後は `/auth/login` からもう一度「Discord でログイン」を押してください。 |
| 新規ユーザーが自動作成されず連携画面に回る | `allow_registration` が ON か、`require_verified_email` が ON なら Discord のメールが確認済みか、Discord アカウントのメールが取得できるか（`email` スコープ・メール未登録でないか）、既存 Pterodactyl ユーザーとメールが重複していないかを確認します。 |
| 「許可する Discord サーバー」を設定したらログインできない | アカウントが設定した Guild ID（17〜20 桁・最大 10 件）のいずれかに参加しているか確認します。`guilds` スコープ同意画面が出るのは正常です。 |
| ログインしたのに「Pterodactyl アカウントに連携されていません」と出る／連携を頼まれる | その Discord ID がまだ `discord_auth_links` に無い状態です。連携画面で既存の Pterodactyl ユーザー名（またはメール）＋パスワードで紐づけるか、管理者が **Admin → Users** のユーザー編集にある「Discord ID」欄、または `/panel/discord-auth` の「ユーザー連携」から登録します。 |
| 「ユーザー連携」で「この Discord ID は既に〜に連携されています」と出る | その Discord ID は別の Pterodactyl ユーザーに連携済みです（1 つの Discord アカウントは 1 ユーザーにのみ連携可能）。先に元のユーザーの連携を解除するか、別の Discord ID を入力してください。 |
| 「ユーザー連携」でユーザーが見つからない | 検索対象はユーザー名・メールアドレス・名前（first/last）・連携済み Discord ID です。表示は先頭 50 件（最大 100 件）なので、絞り込んで検索してください。 |
| 管理画面 `/panel/discord-auth` が 403 になる | この画面は root 管理者専用です（API でも `root_admin` を再確認しています）。 |
| 設定や更新が画面に反映されない | フロントエンド構成は **次のフルページロード** から反映されます。更新後はブラウザをスーパーリロードしてください。 |
| アバター画像が表示されない | Discord CDN（`cdn.discordapp.com`）から取得できない閉じたネットワークでは表示されません。 |

---

## 11. 検証コマンドと結果

| 検証 | コマンド | 結果 |
| --- | --- | --- |
| フロント単体テスト | `npm test`（Node 22.20.0） | 40 tests / 全通過（管理 API と `api.ts` のルート一致・`{user:uuid}`・Discord ID 入力検証・SemVer/SHA-256/URL ポリシーは PHP 側・フッター 2026/2027・他拡張優先・重複防止・Blade の回帰テストを含む） |
| TypeScript 型チェック | `npm run typecheck` | エラーなし |
| ビルド | `npm run build`（`@pterodactyl/sdk/vite`、vite 6.4.6） | `dist/client.js` と画面チャンクを生成 |
| PHP 純粋関数テスト | `php tests/php/run.php` | 111 checks / 全通過（SemVer・SHA-256SUMS・URL ポリシー・リリース JSON 検証を含む） |
| PHP 構文チェック | `php -l`（全 `.php` と Blade テンプレート、PHP 8.4.8） | すべて構文エラーなし |

---

## 12. ライセンス

[LICENSE](LICENSE) の **カスタム非商用ライセンス（yuushi-labs Non-Commercial License 1.0）** です（MIT ではありません）。英語正文と日本語参考訳を収録しており、相違がある場合は英語正文が優先されます。

- **許可**: 個人・非商用目的での利用・閲覧・複製・学習・改変。著作権表示・作者名 `yuushi-labs`・本ライセンス表示を複製物にも保持し、改変した場合は改変した旨を明示することが条件です。
- **禁止**（著作権者の事前の書面による許可なし）:
  1. 商用利用（販売・収益化・有料サービス／有料ホスティング等への組み込みを含む）
  2. 売買・取引・有償での譲渡／再配布
  3. 自作発言（著作権表示・作者名 `yuushi-labs` の削除／改変、自身が作成したと偽る行為）
- **無保証・免責**: 本ソフトウェアは「現状のまま（AS IS）」提供され、明示・黙示を問わずいかなる保証もありません。
- マニフェスト上の表記: `package.json` の `license` は `SEE LICENSE IN LICENSE`、`composer.json` の `license` は Composer の慣例に従い `proprietary`（カスタムライセンスには SPDX 識別子がないため）。実体は常に `LICENSE` です。
