import test from 'node:test';
import assert from 'node:assert/strict';
import { parsePublicConfig, DEFAULT_PUBLIC_CONFIG } from '../src/client/config.js';
import { parseGuildIds, formatGuildIds, formatDateTime, formatDiscordId, SNOWFLAKE_PATTERN } from '../src/client/format.js';

test('parsePublicConfig defaults to disabled unless explicitly enabled', () => {
    assert.deepEqual(parsePublicConfig(undefined), { enabled: false, loginTrigger: 'button' });
    assert.deepEqual(parsePublicConfig(null), { enabled: false, loginTrigger: 'button' });
    assert.deepEqual(parsePublicConfig({}), { enabled: false, loginTrigger: 'button' });
    assert.deepEqual(parsePublicConfig({ enabled: 'yes', login_trigger: 'auto' }), { enabled: false, loginTrigger: 'auto' });
    assert.deepEqual(parsePublicConfig({ enabled: true, login_trigger: 'auto' }), { enabled: true, loginTrigger: 'auto' });
    assert.deepEqual(parsePublicConfig({ enabled: true, login_trigger: 'unexpected' }), { enabled: true, loginTrigger: 'button' });
    assert.deepEqual(DEFAULT_PUBLIC_CONFIG, { enabled: false, loginTrigger: 'button' });
});

test('parseGuildIds accepts blank lines, commas and whitespace and reports invalid tokens', () => {
    const validId = '123456789012345678';
    const otherId = '987654321098765432';
    const result = parseGuildIds(`  ${validId} \n\n${validId}, ${otherId}  \n12345\nabc\n123456789012345678901`);

    assert.deepEqual(result.valid, [validId, otherId]);
    assert.deepEqual(result.invalid, ['12345', 'abc', '123456789012345678901']);
    assert.deepEqual(parseGuildIds(''), { valid: [], invalid: [] });
    assert.deepEqual(parseGuildIds(null), { valid: [], invalid: [] });
});

test('guild IDs are formatted one per line and timestamps are guarded', () => {
    assert.equal(formatGuildIds(['1', '2']), '1\n2');
    assert.equal(formatGuildIds(null), '');
    assert.equal(formatDiscordId('123456789012345678'), '123456789012345678');
    assert.equal(formatDiscordId(null), '—');
    assert.equal(formatDateTime(null), '—');
    assert.equal(formatDateTime('not-a-date'), '—');
    assert.match(formatDateTime('2026-12-26T00:00:00+00:00'), /^(\d{4}\/\d{2}\/\d{2}|\d{4}-\d{2}-\d{2})/);
    assert.ok(SNOWFLAKE_PATTERN.test('123456789012345678'));
    assert.ok(!SNOWFLAKE_PATTERN.test('12345'));
});
