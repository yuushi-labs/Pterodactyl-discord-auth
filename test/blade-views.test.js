import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');

const layout = read('resources/views/layout.blade.php');
const link = read('resources/views/link.blade.php');
const checkpoint = read('resources/views/checkpoint.blade.php');
const message = read('resources/views/message.blade.php');

function extractIds(source) {
    return [...source.matchAll(/\bid="([^"]+)"/g)].map((match) => match[1]);
}

test('auth layout uses the Pterodactyl v2 classic theme tokens for dark and light schemes', () => {
    // Token values copied from Panel v2.0.0 packages/sdk/panel.css (:root light, .dark shipping theme).
    assert.match(layout, /:root\s*\{[^}]*--background: oklch\(0\.975 0\.005 258\.3\)/s);
    assert.match(layout, /\.dark\s*\{[^}]*--background: oklch\(0\.366 0\.027 246\.8\)/s);
    assert.match(layout, /\.dark\s*\{[^}]*--card: oklch\(0\.413 0\.029 246\.8\)/s);
    assert.match(layout, /--primary: oklch\(0\.55 0\.188 259\.8\)/);
    assert.match(layout, /--radius: 0\.5rem/);
    assert.match(layout, /--muted-foreground: oklch\(0\.617 0\.023 250\)/);
    assert.match(layout, /prefers-color-scheme: light/);
    assert.match(layout, /htmlAttributes\(\)/);
    assert.match(layout, /theme-settings/);
    assert.match(layout, /@font-face[\s\S]*IBM Plex Sans/);
    assert.match(layout, /\/assets\/fonts\/ibm-plex-sans-latin-wght-normal\.woff2/);
});

test('auth layout mirrors AuthCard/AuthLayout structure and brand placement', () => {
    assert.match(layout, /class="yuushi-auth-page"/);
    assert.match(layout, /class="yuushi-auth-title"/);
    assert.match(layout, /class="yuushi-auth-card"/);
    assert.match(layout, /class="yuushi-auth-brand"/);
    assert.match(layout, /class="yuushi-auth-content"/);
    assert.match(layout, /@yield\('content'\)/);
    assert.match(layout, /@yield\('back', '\/auth\/login'\)/);
    assert.match(layout, /viewBox="1115 4684\.52 122\.47 110\.97"/); // PterodactylMark
    assert.match(layout, /\$siteConfiguration\['logo'\]/);
    assert.match(layout, /@media \(min-width: 768px\)/);
    assert.match(layout, /@media \(min-width: 1280px\)/);
    assert.match(layout, /yuushi-auth-card \{ flex-direction: row; padding-left: 0; \}/);
    assert.match(layout, /box-shadow: 0 10px 15px -3px rgb\(0 0 0 \/ 0\.1\), 0 4px 6px -4px rgb\(0 0 0 \/ 0\.1\)/);
    assert.match(layout, /calc\(var\(--radius\) \* 0\.6\)/);
});

test('auth layout prints the Pterodactyl copyright and the server-year Yuushi-Labs line', () => {
    assert.match(layout, /&copy; 2015 - \{\{ \$authYear \}\}/);
    assert.match(layout, /href="https:\/\/pterodactyl\.io"/);
    assert.match(layout, />Pterodactyl Software</);
    assert.match(layout, /\$authYear = \(int\) date\('Y'\);/);
    assert.match(layout, /\$yuushiLabsYears = \$authYear >= 2027 \? '2026-'\.\$authYear : '2026';/);
    assert.match(layout, /data-yuushi-labs-footer="1"/);
    assert.match(layout, /data-owner="discord-auth"/);
    assert.match(layout, />Yuushi-Labs \{\{ \$yuushiLabsYears \}\}</);

    // The rendered label for 2026 and 2027+ matches the footer protocol's wording.
    const label = (year) => `Yuushi-Labs ${year >= 2027 ? `2026-${year}` : '2026'}`;
    assert.equal(label(2026), 'Yuushi-Labs 2026');
    assert.equal(label(2027), 'Yuushi-Labs 2026-2027');
});

test('the layout exposes the CSRF token the checkpoint script reads and the link form keeps working', () => {
    assert.match(layout, /<meta name="csrf-token" content="\{\{ csrf_token\(\) \}\}">/);

    assert.match(link, /@extends\('ext-discord-auth::layout'\)/);
    assert.match(link, /<form method="POST" action="\/discord-auth\/link"/);
    assert.match(link, /@csrf/);
    assert.match(link, /id="discord-link-user"[\s\S]*?name="user"[\s\S]*?value="\{\{ old\('user'\) \}\}"/);
    assert.match(link, /id="discord-link-password"[\s\S]*?name="password"[\s\S]*?type="password"/);
    assert.match(link, /action="\/discord-auth\/link\/cancel"/);
    assert.match(link, /\{\{ \$discordUsername \}\}/);
    assert.match(link, /\{\{ \$discordId \}\}/);
    assert.match(link, /\{\{ \$reason \}\}/);
    assert.match(link, /\{\{ \$errors->first\(\) \}\}/);
    assert.match(link, /class="yuushi-input"/);
    assert.match(link, /class="yuushi-button yuushi-button-primary"/);
    assert.match(link, /class="yuushi-button yuushi-button-secondary"/);
});

test('checkpoint and message pages keep their ids, endpoints and behaviour', () => {
    assert.deepEqual(extractIds(checkpoint), [
        'discord-checkpoint-error',
        'discord-checkpoint-form',
        'discord-checkpoint-label',
        'discord-checkpoint-code',
        'discord-checkpoint-recovery',
        'discord-checkpoint-submit',
    ]);
    assert.match(checkpoint, /action="\/auth\/login\/checkpoint"/);
    assert.match(checkpoint, /data-confirmation-token="\{\{ \$confirmationToken \}\}"/);
    assert.match(checkpoint, /data-success-redirect="\{\{ \$successRedirect \}\}"/);
    assert.match(checkpoint, /name="authentication_code"/);
    assert.match(checkpoint, /id="discord-checkpoint-recovery" type="checkbox"/);
    assert.match(checkpoint, /X-CSRF-TOKEN/);
    assert.match(checkpoint, /body\.recovery_token = value/);
    assert.match(checkpoint, /body\.authentication_code = value/);

    assert.match(message, /@extends\('ext-discord-auth::layout'\)/);
    assert.match(message, /@section\('title', \$title\)/);
    assert.match(message, /@section\('back', \$backPath\)/);
    assert.match(message, /\{\{ \$body \}\}/);
});
