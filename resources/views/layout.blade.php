<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Discord 認証') · {{ config('app.name', 'Pterodactyl') }}</title>
    <style>
        :root {
            color-scheme: dark light;
            --dca-bg: #0f131c;
            --dca-card: #1a2030;
            --dca-fg: #eef2f8;
            --dca-muted: #9aa6bc;
            --dca-border: #2b3550;
            --dca-input: #111827;
            --dca-primary: #5865f2;
            --dca-primary-hover: #4752c4;
            --dca-danger: #f87171;
            --dca-warning-bg: #3b2f14;
            --dca-warning-border: #8a6d1f;
            --dca-warning-fg: #fde68a;
        }
        @media (prefers-color-scheme: light) {
            :root {
                --dca-bg: #f3f5f9;
                --dca-card: #ffffff;
                --dca-fg: #111827;
                --dca-muted: #5b6474;
                --dca-border: #d8dee9;
                --dca-input: #ffffff;
            }
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: var(--dca-bg);
            color: var(--dca-fg);
            font-family: system-ui, -apple-system, "Segoe UI", "Hiragino Sans", "Noto Sans JP", sans-serif;
            line-height: 1.6;
        }
        .dca-card {
            width: 100%;
            max-width: 28rem;
            background: var(--dca-card);
            border: 1px solid var(--dca-border);
            border-radius: 12px;
            padding: 1.75rem;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.25);
        }
        .dca-brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
            font-size: 0.8rem;
            color: var(--dca-muted);
            letter-spacing: 0.02em;
        }
        h1 { font-size: 1.35rem; margin: 0 0 0.75rem; line-height: 1.35; }
        p { margin: 0 0 0.9rem; }
        .dca-muted { color: var(--dca-muted); font-size: 0.9rem; }
        .dca-discord {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 0.9rem;
            border: 1px solid var(--dca-border);
            border-radius: 8px;
            margin-bottom: 1rem;
            background: rgba(88, 101, 242, 0.08);
        }
        .dca-discord-name { font-weight: 700; }
        .dca-discord-id { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.8rem; color: var(--dca-muted); }
        .dca-alert {
            padding: 0.75rem 0.9rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            background: var(--dca-warning-bg);
            border: 1px solid var(--dca-warning-border);
            color: var(--dca-warning-fg);
        }
        .dca-error {
            padding: 0.75rem 0.9rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            background: rgba(248, 113, 113, 0.12);
            border: 1px solid rgba(248, 113, 113, 0.45);
            color: var(--dca-danger);
        }
        label { display: block; font-size: 0.85rem; font-weight: 600; margin: 0.85rem 0 0.35rem; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 0.7rem 0.8rem;
            border-radius: 8px;
            border: 1px solid var(--dca-border);
            background: var(--dca-input);
            color: var(--dca-fg);
            font-size: 1rem;
        }
        input[type="text"]:focus, input[type="password"]:focus {
            outline: 2px solid var(--dca-primary);
            outline-offset: 1px;
        }
        .dca-checkbox { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.9rem; font-size: 0.9rem; color: var(--dca-muted); }
        .dca-checkbox input { width: 1rem; height: 1rem; }
        button {
            cursor: pointer;
            border: 0;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 700;
            padding: 0.75rem 1rem;
            width: 100%;
            margin-top: 1rem;
        }
        button:disabled { opacity: 0.6; cursor: not-allowed; }
        .dca-primary { background: var(--dca-primary); color: #fff; }
        .dca-primary:hover:not(:disabled) { background: var(--dca-primary-hover); }
        .dca-secondary { background: transparent; color: var(--dca-muted); border: 1px solid var(--dca-border); }
        .dca-secondary:hover:not(:disabled) { color: var(--dca-fg); }
        .dca-footer { margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid var(--dca-border); text-align: center; font-size: 0.85rem; }
        .dca-footer a { color: var(--dca-muted); text-decoration: none; }
        .dca-footer a:hover { color: var(--dca-fg); text-decoration: underline; }
    </style>
</head>
<body>
    <main class="dca-card">
        <div class="dca-brand">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="#5865F2" aria-hidden="true"><path d="M20.317 4.369A19.79 19.79 0 0 0 15.443 3a.07.07 0 0 0-.074.035c-.211.375-.445.864-.609 1.249a18.27 18.27 0 0 0-5.52 0 12.6 12.6 0 0 0-.617-1.249.072.072 0 0 0-.074-.035 19.735 19.735 0 0 0-4.874 1.37.066.066 0 0 0-.03.026C.533 9.045-.32 13.579.099 18.057a.083.083 0 0 0 .032.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.027 14.3 14.3 0 0 0 1.226-1.994.076.076 0 0 0-.042-.106 13.1 13.1 0 0 1-1.872-.892.077.077 0 0 1-.008-.128c.126-.094.252-.192.372-.291a.074.074 0 0 1 .077-.01c3.927 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.009c.12.099.246.198.373.292a.077.077 0 0 1-.006.127 12.3 12.3 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.84 19.84 0 0 0 6.002-3.03.077.077 0 0 0 .032-.056c.5-5.177-.838-9.673-3.548-13.663a.06.06 0 0 0-.03-.027zM8.02 15.331c-1.182 0-2.157-1.085-2.157-2.419 0-1.333.956-2.418 2.157-2.418 1.21 0 2.176 1.095 2.157 2.418 0 1.334-.956 2.419-2.157 2.419zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.418 2.157-2.418 1.21 0 2.176 1.095 2.157 2.418 0 1.334-.947 2.419-2.157 2.419z"/></svg>
            <span>Discord 認証 · {{ config('app.name', 'Pterodactyl') }}</span>
        </div>

        <h1>@yield('title', 'Discord 認証')</h1>

        @yield('content')

        <div class="dca-footer">
            <a href="@yield('back', '/auth/login')">@yield('back-label', 'ログイン画面へ戻る')</a>
        </div>
    </main>
</body>
</html>
