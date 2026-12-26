@php
    $authYear = (int) date('Y');
    $yuushiLabsYears = $authYear >= 2027 ? '2026-'.$authYear : '2026';
    $brandLogoUrl = (isset($siteConfiguration) && is_array($siteConfiguration) && ! empty($siteConfiguration['logo']))
        ? (string) $siteConfiguration['logo']
        : null;
    $hasTheme = isset($theme) && is_object($theme) && method_exists($theme, 'htmlAttributes') && method_exists($theme, 'style');
    $appName = config('app.name', 'Pterodactyl');
@endphp
@if ($hasTheme)
<html lang="ja"@foreach ($theme->htmlAttributes() as $attribute => $value) {{ $attribute }}="{{ $value }}"@endforeach>
@else
<html lang="ja" class="dark">
@endif
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0e4688">
    <title>@yield('title', 'Discord 認証') · {{ $appName }}</title>
@if ($hasTheme)
    {{-- Theme setting tokens (already escaped by the panel's ThemeSetting::tokenValue). --}}
    <style id="theme-settings">{!! $theme->style() !!}</style>
@else
    {{-- No panel theme document (for example a standalone render): follow the OS colour scheme. --}}
    <script>
        (function () {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) {
                document.documentElement.className = 'light';
            }
        })();
    </script>
@endif
    <style>
        /*
         * Pterodactyl Panel v2.0.0 classic theme tokens (packages/sdk/panel.css).
         * :root = the light scaffold, .dark = Pterodactyl's shipping dark theme, so the
         * page follows the panel's scheme class (html.dark / html.light) when it is set.
         */
        @font-face {
            font-family: 'IBM Plex Sans';
            font-style: normal;
            font-display: swap;
            font-weight: 100 700;
            src: url('/assets/fonts/ibm-plex-sans-latin-wght-normal.woff2') format('woff2-variations');
            unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329,
                U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
        }
        :root {
            color-scheme: light;
            --radius: 0.5rem;
            --background: oklch(0.975 0.005 258.3);
            --foreground: oklch(0.275 0.023 248.7);
            --card: oklch(0.975 0.005 258.3);
            --card-foreground: oklch(0.275 0.023 248.7);
            --popover: oklch(0.975 0.005 258.3);
            --popover-foreground: oklch(0.275 0.023 248.7);
            --primary: oklch(0.55 0.188 259.8);
            --primary-foreground: oklch(0.975 0.005 258.3);
            --secondary: oklch(0.929 0.006 255);
            --secondary-foreground: oklch(0.275 0.023 248.7);
            --muted: oklch(0.929 0.006 255);
            --muted-foreground: oklch(0.53 0.026 250.1);
            --accent: oklch(0.609 0.111 221.7);
            --accent-foreground: oklch(0.975 0.005 258.3);
            --destructive: oklch(0.637 0.237 25.331);
            --destructive-foreground: oklch(0.975 0.005 258.3);
            --border: oklch(0.858 0.013 248);
            --input: var(--border);
            --input-border: var(--input);
            --ring: oklch(0.714 0.143 254.6);
            --success: oklch(0.723 0.219 149.579);
            --warning: oklch(0.852 0.199 91.936);
            --sunken: color-mix(in oklab, var(--card) 85%, black);
        }
        .dark {
            color-scheme: dark;
            --background: oklch(0.366 0.027 246.8);
            --foreground: oklch(0.858 0.013 248);
            --card: oklch(0.413 0.029 246.8);
            --card-foreground: oklch(0.858 0.013 248);
            --popover: oklch(0.478 0.027 246.6);
            --popover-foreground: oklch(0.858 0.013 248);
            --primary: oklch(0.55 0.188 259.8);
            --primary-foreground: oklch(0.975 0.005 258.3);
            --secondary: oklch(0.478 0.027 246.6);
            --secondary-foreground: oklch(0.929 0.006 255);
            --muted: oklch(0.413 0.029 246.8);
            --muted-foreground: oklch(0.617 0.023 250);
            --accent: oklch(0.715 0.126 215.2);
            --accent-foreground: oklch(0.975 0.005 258.3);
            --destructive: oklch(0.637 0.237 25.331);
            --destructive-foreground: oklch(0.975 0.005 258.3);
            --border: oklch(0.478 0.027 246.6);
            --input: var(--border);
            --input-border: var(--input);
            --ring: oklch(0.714 0.143 254.6);
            --success: oklch(0.723 0.219 149.579);
            --warning: oklch(0.852 0.199 91.936);
            --sunken: color-mix(in oklab, var(--card) 85%, black);
        }

        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            min-height: 100vh;
            background-color: var(--background);
            color: var(--foreground);
            font-family: 'IBM Plex Sans', 'Roboto', system-ui, -apple-system, 'Segoe UI', 'Hiragino Sans', 'Noto Sans JP', sans-serif;
            font-size: 1rem;
            line-height: 1.5;
            letter-spacing: 0.015em;
            -webkit-font-smoothing: antialiased;
        }
        a[href], button, [tabindex]:not([tabindex="-1"]):focus-visible { outline-offset: 2px; }
        a[href]:focus-visible, button:focus-visible { outline: 2px solid var(--ring); }

        /* AuthLayout: <div class="pt-8 xl:pt-32"><Main>… */
        .yuushi-auth-page { padding: 2rem 0 3rem; }
        @media (min-width: 1280px) { .yuushi-auth-page { padding-top: 8rem; } }
        .yuushi-auth-main { outline: none; }

        /* AuthCard wrapper: sm:mx-auto sm:w-4/5 md:p-10 lg:w-3/5 xl:w-full xl:max-w-auth */
        .yuushi-auth-wrap { width: 100%; margin: 0 auto; max-width: 43.75rem; }
        @media (min-width: 640px) { .yuushi-auth-wrap { width: 80%; } }
        @media (min-width: 768px) { .yuushi-auth-wrap { padding: 2.5rem; } }
        @media (min-width: 1024px) { .yuushi-auth-wrap { width: 60%; } }
        @media (min-width: 1280px) { .yuushi-auth-wrap { width: 100%; } }

        /* h2.text-3xl.text-center.text-foreground.font-medium.py-4 */
        .yuushi-auth-title {
            margin: 0;
            padding: 1rem 0;
            text-align: center;
            font-size: 1.875rem;
            line-height: 1.2;
            font-weight: 500;
            letter-spacing: 0;
            color: var(--foreground);
        }

        /* md:flex w-full bg-card text-card-foreground shadow-lg rounded-lg p-6 md:pl-0 mx-1 */
        .yuushi-auth-card {
            display: flex;
            flex-direction: column;
            width: 100%;
            margin: 0 0.25rem;
            padding: 1.5rem;
            background-color: var(--card);
            color: var(--card-foreground);
            border-radius: var(--radius);
            box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        }
        @media (min-width: 768px) {
            .yuushi-auth-card { flex-direction: row; padding-left: 0; }
        }

        /* Brand column: flex-none select-none mb-6 md:mb-0 self-center; img/svg w-32 md:w-56 max-h-56 mx-auto md:px-12 */
        .yuushi-auth-brand {
            flex: none;
            align-self: center;
            margin-bottom: 1.5rem;
            user-select: none;
            color: var(--primary);
        }
        @media (min-width: 768px) { .yuushi-auth-brand { margin-bottom: 0; } }
        .yuushi-auth-brand img,
        .yuushi-auth-brand svg {
            display: block;
            width: 8rem;
            max-height: 14rem;
            height: auto;
            margin: 0 auto;
            object-fit: contain;
        }
        @media (min-width: 768px) {
            .yuushi-auth-brand img,
            .yuushi-auth-brand svg { width: 14rem; padding: 0 3rem; }
        }

        .yuushi-auth-content { flex: 1 1 0%; min-width: 0; }
        .yuushi-auth-content p { line-height: 1.375; }
        .yuushi-auth-muted { color: color-mix(in oklab, var(--foreground) 70%, transparent); font-size: 0.75rem; line-height: 1.625; }

        /* Label (light): block text-sm font-medium uppercase text-muted-foreground mb-1 */
        .yuushi-label {
            display: block;
            margin-bottom: 0.25rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            font-weight: 500;
            text-transform: uppercase;
            color: var(--muted-foreground);
        }

        /* Input (light, classic skin): p-3 border-2 rounded-sm text-sm bg-background border-border text-foreground */
        .yuushi-input {
            display: block;
            width: 100%;
            min-width: 0;
            appearance: none;
            padding: 0.75rem;
            border: 2px solid var(--border);
            border-radius: calc(var(--radius) * 0.6);
            background-color: var(--background);
            color: var(--foreground);
            font-family: inherit;
            font-size: 0.875rem;
            line-height: 1.25rem;
            transition: background-color 150ms, border-color 150ms, color 150ms, box-shadow 150ms;
        }
        .yuushi-input::placeholder { color: var(--muted-foreground); opacity: 1; }
        .yuushi-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1),
                0 0 0 2px color-mix(in oklab, var(--ring) 50%, transparent);
        }
        .yuushi-input[aria-invalid="true"] {
            border-color: var(--destructive);
        }
        .yuushi-input[aria-invalid="true"]:focus {
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1),
                0 0 0 2px var(--destructive);
        }
        .yuushi-input:disabled { opacity: 0.75; cursor: default; }

        /* .input-help: mt-1 text-xs leading-relaxed text-foreground/70; .error: text-destructive */
        .yuushi-input-help {
            margin: 0.25rem 0 0;
            font-size: 0.75rem;
            line-height: 1.625;
            color: color-mix(in oklab, var(--foreground) 70%, transparent);
        }
        .yuushi-input-help.error { color: var(--destructive); }

        /* Button (classic skin): rounded-sm border p-4 text-sm uppercase tracking-wide; xlarge: p-4 w-full */
        .yuushi-button {
            position: relative;
            display: inline-block;
            width: 100%;
            padding: 1rem;
            border: 1px solid transparent;
            border-radius: calc(var(--radius) * 0.6);
            font-family: inherit;
            font-size: 0.875rem;
            line-height: 1.25rem;
            font-weight: 400;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            text-align: center;
            cursor: pointer;
            transition: background-color 150ms, border-color 150ms, color 150ms;
        }
        .yuushi-button:disabled { opacity: 0.5; cursor: default; }
        .yuushi-button-primary {
            background-color: var(--primary);
            border-color: var(--primary);
            color: var(--primary-foreground);
        }
        .yuushi-button-primary:hover:not(:disabled) {
            background-color: color-mix(in oklab, var(--primary) 80%, transparent);
            border-color: var(--primary);
        }
        .yuushi-button-primary:active:not(:disabled) {
            background-color: color-mix(in oklab, var(--primary) 70%, transparent);
        }
        .yuushi-button-secondary {
            background-color: transparent;
            border-color: var(--border);
            color: var(--foreground);
        }
        .yuushi-button-secondary:hover:not(:disabled) {
            background-color: var(--popover);
            border-color: var(--popover);
            color: var(--foreground);
        }

        .yuushi-mt-6 { margin-top: 1.5rem; }
        .yuushi-mt-4 { margin-top: 1rem; }
        .yuushi-mt-3 { margin-top: 0.75rem; }

        /* Alerts follow the panel's role tokens in both schemes. */
        .yuushi-alert {
            margin-bottom: 1rem;
            padding: 0.75rem 0.9rem;
            border: 1px solid;
            border-radius: calc(var(--radius) * 0.6);
            font-size: 0.875rem;
            line-height: 1.5;
        }
        .yuushi-alert:last-child { margin-bottom: 0; }
        .yuushi-alert-warning {
            background-color: color-mix(in oklab, var(--warning) 16%, var(--card));
            border-color: color-mix(in oklab, var(--warning) 55%, var(--border));
            color: var(--foreground);
        }
        .yuushi-alert-danger {
            background-color: color-mix(in oklab, var(--destructive) 14%, var(--card));
            border-color: color-mix(in oklab, var(--destructive) 55%, var(--border));
            color: color-mix(in oklab, var(--destructive) 88%, var(--foreground));
        }
        .yuushi-alert-info {
            background-color: color-mix(in oklab, var(--accent) 14%, var(--card));
            border-color: color-mix(in oklab, var(--accent) 50%, var(--border));
            color: var(--foreground);
        }

        /* Discord account chip shown on the link page. */
        .yuushi-discord {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
            padding: 0.75rem 0.9rem;
            border: 1px solid var(--border);
            border-radius: calc(var(--radius) * 0.6);
            background-color: var(--sunken);
        }
        .yuushi-discord-icon { flex: none; width: 1.5rem; height: 1.5rem; }
        .yuushi-discord-name { font-size: 0.95rem; font-weight: 600; color: var(--foreground); line-height: 1.3; }
        .yuushi-discord-id {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.75rem;
            color: var(--muted-foreground);
            word-break: break-all;
        }

        /* Checkbox row (checkpoint page). */
        .yuushi-checkbox {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            width: fit-content;
            margin-top: 1.25rem;
            font-size: 0.875rem;
            color: var(--muted-foreground);
            cursor: pointer;
            user-select: none;
        }
        .yuushi-checkbox input[type="checkbox"] {
            width: 1rem;
            height: 1rem;
            margin: 0;
            accent-color: var(--primary);
            cursor: pointer;
        }

        /* authLinkClass: text-xs text-muted-foreground tracking-wide uppercase no-underline hover:text-foreground */
        .yuushi-auth-links { margin-top: 1.5rem; text-align: center; }
        .yuushi-auth-link {
            display: inline-block;
            border: 0;
            padding: 0;
            background: transparent;
            font-family: inherit;
            font-size: 0.75rem;
            line-height: 1rem;
            color: var(--muted-foreground);
            letter-spacing: 0.025em;
            text-transform: uppercase;
            text-decoration: none;
            cursor: pointer;
        }
        .yuushi-auth-link:hover { color: var(--foreground); }

        /* AuthCard footer: text-center text-muted-foreground text-xs mt-4 (+ Yuushi-Labs line) */
        .yuushi-auth-copyright {
            margin: 1rem 0 0;
            text-align: center;
            font-size: 0.75rem;
            line-height: 1.4;
            color: var(--muted-foreground);
        }
        .yuushi-auth-copyright a {
            color: var(--muted-foreground);
            text-decoration: none;
        }
        .yuushi-auth-copyright a:hover { color: var(--muted-foreground); }
        .yuushi-auth-yuushi {
            margin: 0.35rem 0 0;
            text-align: center;
            font-size: 0.75rem;
            line-height: 1.4;
            color: var(--muted-foreground);
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; }
        }
    </style>
</head>
<body>
    <div class="yuushi-auth-page">
        <main id="main" tabindex="-1" class="yuushi-auth-main">
            <div class="yuushi-auth-wrap">
                <h2 class="yuushi-auth-title">@yield('title', 'Discord 認証')</h2>

                <div class="yuushi-auth-card">
                    <div class="yuushi-auth-brand">
                        @if ($brandLogoUrl)
                            <img src="{{ $brandLogoUrl }}" alt="{{ $appName }}">
                        @else
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="1115 4684.52 122.47 110.97" role="img" aria-label="Pterodactyl" focusable="false">
                                <path fill="currentColor" d="M 1153.300781 4732.21875 C 1153.179688 4734.238281 1151.378906 4735.730469 1149.371094 4735.480469 L 1146.621094 4735.128906 L 1153.441406 4729.921875 Z M 1237.460938 4684.519531 L 1192.5 4705.878906 L 1175.949219 4744.699219 L 1168.179688 4741.171875 L 1180.960938 4711.328125 L 1150.378906 4725.78125 L 1115 4754.519531 L 1152.21875 4744.488281 L 1160.941406 4771.191406 L 1228.769531 4795.480469 L 1198.730469 4768.601562 Z M 1237.460938 4684.519531"/>
                            </svg>
                        @endif
                    </div>

                    <div class="yuushi-auth-content">
                        @yield('content')

                        <div class="yuushi-auth-links">
                            <a class="yuushi-auth-link" href="@yield('back', '/auth/login')">@yield('back-label', 'ログイン画面へ戻る')</a>
                        </div>
                    </div>
                </div>

                <p class="yuushi-auth-copyright">
                    &copy; 2015 - {{ $authYear }}
                    &nbsp;
                    <a rel="noopener nofollow noreferrer" href="https://pterodactyl.io" target="_blank">Pterodactyl Software</a>
                </p>
                <p class="yuushi-auth-yuushi" data-yuushi-labs-footer="1" data-owner="discord-auth">Yuushi-Labs {{ $yuushiLabsYears }}</p>
            </div>
        </main>
    </div>
</body>
</html>
