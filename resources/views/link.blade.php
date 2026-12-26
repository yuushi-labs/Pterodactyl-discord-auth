@extends('ext-discord-auth::layout')

@section('title', 'Discord アカウントを連携')
@section('back', '/auth/login')
@section('back-label', 'ログイン画面へ戻る')

@section('content')
    <div class="yuushi-discord">
        <svg class="yuushi-discord-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#5865F2" aria-hidden="true" focusable="false">
            <path d="M20.317 4.369A19.79 19.79 0 0 0 15.443 3a.07.07 0 0 0-.074.035c-.211.375-.445.864-.609 1.249a18.27 18.27 0 0 0-5.52 0 12.6 12.6 0 0 0-.617-1.249.072.072 0 0 0-.074-.035 19.735 19.735 0 0 0-4.874 1.37.066.066 0 0 0-.03.026C.533 9.045-.32 13.579.099 18.057a.083.083 0 0 0 .032.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.027 14.3 14.3 0 0 0 1.226-1.994.076.076 0 0 0-.042-.106 13.1 13.1 0 0 1-1.872-.892.077.077 0 0 1-.008-.128c.126-.094.252-.192.372-.291a.074.074 0 0 1 .077-.01c3.927 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.009c.12.099.246.198.373.292a.077.077 0 0 1-.006.127 12.3 12.3 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.84 19.84 0 0 0 6.002-3.03.077.077 0 0 0 .032-.056c.5-5.177-.838-9.673-3.548-13.663a.06.06 0 0 0-.03-.027zM8.02 15.331c-1.182 0-2.157-1.085-2.157-2.419 0-1.333.956-2.418 2.157-2.418 1.21 0 2.176 1.095 2.157 2.418 0 1.334-.956 2.419-2.157 2.419zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.418 2.157-2.418 1.21 0 2.176 1.095 2.157 2.418 0 1.334-.947 2.419-2.157 2.419z"/>
        </svg>
        <div>
            <div class="yuushi-discord-name">{{ $discordUsername }}</div>
            <div class="yuushi-discord-id">Discord ID: {{ $discordId }}</div>
        </div>
    </div>

    <p>この Discord アカウントはまだ Pterodactyl アカウントに連携されていません。</p>

    @if ($reason)
        <div class="yuushi-alert yuushi-alert-warning">{{ $reason }}</div>
    @endif

    @if ($errors->any())
        <div class="yuushi-alert yuushi-alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="/discord-auth/link" autocomplete="on">
        @csrf

        <div class="yuushi-mt-6">
            <label class="yuushi-label" for="discord-link-user">Pterodactyl のユーザー名またはメールアドレス</label>
            <input
                class="yuushi-input"
                id="discord-link-user"
                name="user"
                type="text"
                value="{{ old('user') }}"
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                maxlength="191"
                @if ($errors->has('user')) aria-invalid="true" @endif
                required
                autofocus
            >
        </div>

        <div class="yuushi-mt-6">
            <label class="yuushi-label" for="discord-link-password">パスワード</label>
            <input
                class="yuushi-input"
                id="discord-link-password"
                name="password"
                type="password"
                autocomplete="current-password"
                maxlength="255"
                @if ($errors->has('password')) aria-invalid="true" @endif
                required
            >
        </div>

        <div class="yuushi-mt-6">
            <button type="submit" class="yuushi-button yuushi-button-primary">ログインして連携する</button>
        </div>

        <p class="yuushi-input-help" style="margin-top: 0.85rem;">
            ログインすると、この Discord アカウントがお持ちの Pterodactyl アカウントに紐づき、次回から Discord でログインできるようになります。
            二要素認証を設定しているアカウントでは、認証コードの入力も求められます。
        </p>
    </form>

    <form method="POST" action="/discord-auth/link/cancel" class="yuushi-mt-3">
        @csrf
        <button type="submit" class="yuushi-button yuushi-button-secondary">キャンセル</button>
    </form>
@endsection
