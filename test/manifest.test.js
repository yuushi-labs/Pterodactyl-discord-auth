import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const manifest = JSON.parse(readFileSync(new URL('../extension.json', import.meta.url), 'utf8'));
const pkg = JSON.parse(readFileSync(new URL('../package.json', import.meta.url), 'utf8'));

// First path segments of the core screens in Pterodactyl Panel v2.0.0
// (resources/scripts/router/routeTree.ts at tag v2.0.0). Panel mounts extension screens under
// /panel (admin), /account and /server/<id>, and rejects any screen whose first segment
// matches one of these with: screen "<path>" collides with core in <area>
// (resources/scripts/extensions/registry.ts, assertNoCoreCollision).
const RESERVED_CORE_SEGMENTS = {
    account: ['activity', 'api', 'ssh'],
    server: ['activity', 'backups', 'databases', 'files', 'network', 'schedules', 'settings', 'startup', 'users'],
    admin: [
        'activity',
        'api',
        'databases',
        'eggs',
        'extensions',
        'locations',
        'mounts',
        'nodes',
        'servers',
        'settings',
        'tags',
        'themes',
        'users',
    ],
};

// Same shape Panel accepts for screen paths (registry.ts normalizeScreenPath / manifest validator).
const SCREEN_PATH_PATTERN = /^[a-z][a-z0-9-]*(?:\/(?:[a-z][a-z0-9-]*|\$[a-zA-Z][a-zA-Z0-9_]*))*$/;

test('extension.json and package.json versions match', () => {
    assert.equal(manifest.version, pkg.version);
    assert.match(manifest.version, /^\d+\.\d+\.\d+$/);
});

test('ui.screens use valid paths that do not collide with Panel v2.0.0 core screens', () => {
    const ids = new Set();

    for (const screen of manifest.ui.screens) {
        assert.ok(!ids.has(screen.id), `duplicate screen id "${screen.id}"`);
        ids.add(screen.id);

        assert.match(screen.path, SCREEN_PATH_PATTERN, `invalid screen path "${screen.path}"`);

        const first = screen.path.replace(/\/+$/, '').split('/')[0];
        assert.ok(
            !RESERVED_CORE_SEGMENTS[screen.area].includes(first),
            `screen "${screen.path}" collides with core in ${screen.area}`
        );
    }
});

test('admin settings screen is /panel/discord-auth and account screen is /account/discord', () => {
    assert.deepEqual(
        manifest.ui.screens.map((screen) => `${screen.area}:${screen.path}`).sort(),
        ['account:discord', 'admin:discord-auth']
    );
});
