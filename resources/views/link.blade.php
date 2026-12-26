@extends('ext-discord-auth::layout')

@section('title', 'Discord アカウントを連携')
@section('back', '/auth/login')
@section('back-label', 'ログイン画面へ戻る')

@section('content')
    <div class="dca-discord">
        <div>
            <div class="dca-discord-name">{{ $discordUsername }}</div>
            <div class="dca-discord-id">Discord ID: {{ $discordId }}</div>
        </div>
    </div>

    <p>この Discord アカウントはまだ Pterodactyl アカウントに連携されていません。</p>

    @if ($reason)
        <div class="dca-alert">{{ $reason }}</div>
    @endif

    @if ($errors->any())
        <div class="dca-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="/discord-auth/link" autocomplete="on">
        @csrf

        <label for="discord-link-user">Pterodactyl のユーザー名またはメールアドレス</label>
        <input
            id="discord-link-user"
            name="user"
            type="text"
            value="{{ old('user') }}"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            maxlength="191"
            required
            autofocus
        >

        <label for="discord-link-password">パスワード</label>
        <input
            id="discord-link-password"
            name="password"
            type="password"
            autocomplete="current-password"
            maxlength="255"
            required
        >

        <button type="submit" class="dca-primary">ログインして連携する</button>

        <p class="dca-muted" style="margin-top: 0.9rem; font-size: 0.85rem;">
            ログインすると、この Discord アカウントがお持ちの Pterodactyl アカウントに紐づき、次回から Discord でログインできるようになります。
            二要素認証を設定しているアカウントでは、認証コードの入力も求められます。
        </p>
    </form>

    <form method="POST" action="/discord-auth/link/cancel">
        @csrf
        <button type="submit" class="dca-secondary">キャンセル</button>
    </form>
@endsection
