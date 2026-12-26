import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { formatUserLabel, parseDiscordIdInput } from '../src/client/format.js';

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');

const ADMIN_BASE = '/api/admin/extensions/discord-auth';
// Paths under /api/admin/extensions/<id>/ that the panel reserves for itself.
const RESERVED_EXTENSION_PATHS = ['settings', 'icon', 'enable', 'disable', 'forms'];

/** `Route::get('/users/{user:uuid}/link', …)` → `{ method: 'GET', path: '/users/{}/link', raw: '/users/{user:uuid}/link', index }` */
function parseAdminRoutes(source) {
    const routes = [];
    const pattern = /Route::(get|post|put|patch|delete)\(\s*'([^']+)'/g;
    let match;
    while ((match = pattern.exec(source)) !== null) {
        routes.push({
            method: match[1].toUpperCase(),
            path: match[2].replace(/\{[^}]+\}/g, '{}'),
            raw: match[2],
            index: match.index,
        });
    }
    return routes;
}

/** Admin API calls made from src/client/api.ts, as `METHOD path` with params normalised to `{}`. */
function parseClientAdminRequests(source) {
    const base = /const ADMIN_BASE = '([^']+)'/.exec(source);
    assert.ok(base, 'api.ts declares ADMIN_BASE');
    assert.equal(base[1], ADMIN_BASE);

    const requests = [];
    const pattern = /http\.(get|post|put|patch|delete)(?:<[^>]*>)?\s*\(\s*(['"`])(.*?)\2/gs;
    let match;
    while ((match = pattern.exec(source)) !== null) {
        const method = match[1].toUpperCase();
        let path = match[3];

        if (path.startsWith('${ADMIN_BASE}')) {
            path = ADMIN_BASE + path.slice('${ADMIN_BASE}'.length);
        }
        if (!path.startsWith(`${ADMIN_BASE}/`)) continue;

        requests.push({
            method,
            path: path.slice(ADMIN_BASE.length).replace(/\$\{[^}]*\}/g, '{}').split('?')[0],
        });
    }
    return requests;
}

const routesSource = read('routes/admin.php');
const routes = parseAdminRoutes(routesSource);
const clientRequests = parseClientAdminRequests(read('src/client/api.ts'));

test('admin link routes bind the panel User model by uuid ({user:uuid})', () => {
    const userRoutes = routes.filter((route) => route.raw.includes('{user'));
    assert.ok(userRoutes.length >= 2, 'expected link update and delete routes with a user parameter');

    for (const route of userRoutes) {
        assert.match(route.raw, /\{user:uuid\}/, `${route.method} ${route.raw} must use {user:uuid}, not {user}`);
    }
});

test('admin routes stay off the paths the panel reserves for extensions', () => {
    for (const route of routes) {
        const first = route.path.replace(/^\//, '').split('/')[0];
        assert.ok(!RESERVED_EXTENSION_PATHS.includes(first), `${route.method} ${route.raw} collides with a reserved path`);
    }
});

test('routes that read user details or change links require a panel session', () => {
    const groupIndex = routesSource.indexOf('RequireSessionAuthentication::class)->group(');
    assert.ok(groupIndex >= 0, 'admin.php wraps session-only routes in RequireSessionAuthentication');

    for (const route of routes) {
        if (route.method === 'GET' && route.path === '/overview') continue;
        assert.ok(
            route.index > groupIndex,
            `${route.method} ${route.raw} must be inside the RequireSessionAuthentication group`,
        );
    }

    const usersRoute = routes.find((route) => route.method === 'GET' && route.path === '/users');
    assert.ok(usersRoute, 'GET /users route exists for the user picker');
    assert.ok(usersRoute.index > groupIndex, 'GET /users must be inside the RequireSessionAuthentication group');
});

test('every admin API call in api.ts maps to a route in routes/admin.php and vice versa', () => {
    // PATCH /settings is the panel's own extension-settings endpoint, not defined in admin.php.
    const clientSet = new Set(
        clientRequests
            .filter((request) => request.path !== '/settings')
            .map((request) => `${request.method} ${request.path}`),
    );
    const serverSet = new Set(routes.map((route) => `${route.method} ${route.path}`));

    for (const key of [
        'GET /overview',
        'GET /users',
        'PUT /users/{}/link',
        'DELETE /users/{}/link',
        'DELETE /links/{}',
        'GET /updates/status',
        'POST /updates/check',
        'POST /updates/apply',
        'POST /updates/auto',
    ]) {
        assert.ok(clientSet.has(key), `api.ts calls ${key}`);
        assert.ok(serverSet.has(key), `routes/admin.php defines ${key}`);
    }

    assert.deepEqual([...clientSet].sort(), [...serverSet].sort());
});

test('updater routes are session-only and re-check root_admin', () => {
    const controller = read('src/Http/Controllers/DiscordUpdateController.php');
    const updateRoutes = routes.filter((route) => route.path.startsWith('/updates/'));
    assert.equal(updateRoutes.length, 4);
    assert.match(controller, /abort_unless\(\$request->user\(\)\?->root_admin === true, 403\)/);
    assert.match(controller, /\$this->updater->apply\(\)/);
    assert.match(controller, /\$this->updater->check\(\)/);
    assert.match(controller, /setAutoUpdate\(/);

    const updater = read('src/Services/ExtensionUpdater.php');
    assert.match(updater, /InstallsExtensions/);
    assert.match(updater, /->install\(\$packagePath, true, true\)/);
    assert.match(updater, /Sha256Sums::matches\(/);
    assert.match(updater, /Cache::lock\(/);
    assert.match(updater, /is_dir\(\$directory\)/);
});

test('the daily update schedule is named before withoutOverlapping and registers auto_update', () => {
    const provider = read('src/DiscordAuthServiceProvider.php');
    const nameIndex = provider.indexOf("->name('discord-auth:update-check')");
    const overlapIndex = provider.indexOf('->withoutOverlapping(');
    assert.ok(nameIndex > 0, 'schedule event is named');
    assert.ok(overlapIndex > nameIndex, '->name() must come before ->withoutOverlapping()');
    assert.match(provider, /->daily\(\)/);
    assert.match(provider, /ExtensionSettingDefinition::make\('auto_update', 'auto_update', false/);
    assert.match(provider, /registerSchedule\(/);
});

test('the admin screen sends the selected user uuid to the link endpoints', () => {
    const screen = read('src/client/admin/AdminDiscordScreen.tsx');
    assert.match(screen, /linkAdminUser\(\s*selectedUser\.uuid\s*,/);
    assert.match(screen, /unlinkAdminUser\(\s*selectedUser\.uuid\s*\)/);
    assert.match(screen, /fetchAdminUsers\(/);
});

test('the controller validates the Discord ID and rejects duplicates owned by another user', () => {
    const controller = read('src/Http/Controllers/DiscordAdminController.php');
    assert.match(controller, /Snowflake::valid\(\$discordId\)/);
    assert.match(controller, /->linkSnowflake\(\$user->id, \$discordId\)/);
    assert.match(controller, /->where\('user_id', '<>', \$userId\)/);
    assert.match(controller, /\), 422\)/);
    assert.match(controller, /\), 409\)/);
});

test('parseDiscordIdInput trims and accepts 17-20 digit snowflakes only', () => {
    assert.deepEqual(parseDiscordIdInput('12345678901234567'), { valid: true, value: '12345678901234567', error: null });
    assert.deepEqual(parseDiscordIdInput(' 12345678901234567890 '), {
        valid: true,
        value: '12345678901234567890',
        error: null,
    });

    for (const bad of ['', '   ', null, undefined, 123, '1234567890123456', '123456789012345678901', '12345678901234567a', '1234 5678']) {
        const result = parseDiscordIdInput(bad);
        const text = typeof bad === 'string' ? bad.trim() : '';
        assert.equal(result.valid, false, `${String(bad)} must be rejected`);
        assert.equal(result.error, text === '' ? 'Discord ID を入力してください。' : 'Discord ID は17〜20桁の数字で入力してください。');
    }
});

test('formatUserLabel shows the username with the email when available', () => {
    assert.equal(formatUserLabel({ username: 'yuushi', email: 'yuushi@example.com' }), 'yuushi（yuushi@example.com）');
    assert.equal(formatUserLabel({ username: 'yuushi', email: '' }), 'yuushi');
    assert.equal(formatUserLabel({ username: 'yuushi' }), 'yuushi');
    assert.equal(formatUserLabel(null), '（不明なユーザー）');
});
