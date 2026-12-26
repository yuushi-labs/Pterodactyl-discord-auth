@extends('ext-discord-auth::layout')

@section('title', '二要素認証')
@section('back', '/auth/login')
@section('back-label', 'ログイン画面へ戻る')

@section('content')
    <p>この Pterodactyl アカウントは二要素認証（2FA）が有効です。認証アプリに表示される6桁のコード、またはリカバリコードを入力してください。</p>

    <div id="discord-checkpoint-error" class="yuushi-alert yuushi-alert-danger" role="alert" hidden></div>

    <form id="discord-checkpoint-form"
          method="POST"
          action="/auth/login/checkpoint"
          data-confirmation-token="{{ $confirmationToken }}"
          data-success-redirect="{{ $successRedirect }}"
          novalidate>
        <div class="yuushi-mt-6">
            <label class="yuushi-label" for="discord-checkpoint-code" id="discord-checkpoint-label">認証コード（6桁）</label>
            <input
                class="yuushi-input"
                id="discord-checkpoint-code"
                name="authentication_code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                pattern="[0-9]{6}"
                maxlength="6"
                required
                autofocus
            >
        </div>

        <label class="yuushi-checkbox" for="discord-checkpoint-recovery">
            <input id="discord-checkpoint-recovery" type="checkbox">
            <span>リカバリコードを使う</span>
        </label>

        <div class="yuushi-mt-6">
            <button type="submit" id="discord-checkpoint-submit" class="yuushi-button yuushi-button-primary">認証してログイン</button>
        </div>
    </form>

    <noscript>
        <div class="yuushi-alert yuushi-alert-warning yuushi-mt-4">このページでは JavaScript を有効にしてください。</div>
    </noscript>

    <script>
        (function () {
            var form = document.getElementById('discord-checkpoint-form');
            var code = document.getElementById('discord-checkpoint-code');
            var recovery = document.getElementById('discord-checkpoint-recovery');
            var label = document.getElementById('discord-checkpoint-label');
            var submit = document.getElementById('discord-checkpoint-submit');
            var errorBox = document.getElementById('discord-checkpoint-error');
            if (!form || !code || !recovery || !submit || !errorBox) return;

            function showError(message) {
                errorBox.textContent = message;
                errorBox.hidden = false;
            }

            recovery.addEventListener('change', function () {
                if (recovery.checked) {
                    label.textContent = 'リカバリコード';
                    code.setAttribute('inputmode', 'text');
                    code.removeAttribute('pattern');
                    code.setAttribute('maxlength', '64');
                    code.setAttribute('autocomplete', 'off');
                } else {
                    label.textContent = '認証コード（6桁）';
                    code.setAttribute('inputmode', 'numeric');
                    code.setAttribute('pattern', '[0-9]{6}');
                    code.setAttribute('maxlength', '6');
                    code.setAttribute('autocomplete', 'one-time-code');
                }
                code.value = '';
                code.focus();
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                errorBox.hidden = true;

                var value = code.value.trim();
                if (value === '') {
                    showError(recovery.checked ? 'リカバリコードを入力してください。' : '認証コードを入力してください。');
                    return;
                }

                var body = { confirmation_token: form.dataset.confirmationToken };
                if (recovery.checked) {
                    body.recovery_token = value;
                } else {
                    body.authentication_code = value;
                }

                var meta = document.querySelector('meta[name="csrf-token"]');
                var csrf = meta ? (meta.getAttribute('content') || '') : '';
                var headers = {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf
                };

                submit.disabled = true;
                fetch(form.getAttribute('action'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: headers,
                    body: JSON.stringify(body)
                }).then(function (response) {
                    return response.json().catch(function () { return null; }).then(function (data) {
                        if (response.ok && data && data.data && data.data.complete === true) {
                            window.location.assign(form.dataset.successRedirect || '/');
                            return;
                        }
                        var detail = null;
                        if (data && Array.isArray(data.errors) && data.errors[0] && typeof data.errors[0].detail === 'string') {
                            detail = data.errors[0].detail;
                        }
                        showError(detail || '認証コードを確認できませんでした。もう一度お試しください。');
                        submit.disabled = false;
                    });
                }).catch(function () {
                    showError('通信エラーが発生しました。時間をおいてお試しください。');
                    submit.disabled = false;
                });
            });
        })();
    </script>
@endsection
