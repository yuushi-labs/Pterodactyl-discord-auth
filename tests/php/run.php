<?php

declare(strict_types=1);

/**
 * Dependency-free checks for the pure PHP helpers (no Laravel, no database).
 *
 * Run:  php tests/php/run.php
 */

require __DIR__.'/../../src/Support/SafeRedirect.php';
require __DIR__.'/../../src/Support/Snowflake.php';
require __DIR__.'/../../src/Support/UsernameGenerator.php';
require __DIR__.'/../../src/Support/DiscordConfig.php';
require __DIR__.'/../../src/Data/DiscordProfile.php';
require __DIR__.'/../../src/Services/DiscordOAuthClient.php';

use YuushiLabs\DiscordAuth\Data\DiscordProfile;
use YuushiLabs\DiscordAuth\Services\DiscordOAuthClient;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\SafeRedirect;
use YuushiLabs\DiscordAuth\Support\Snowflake;
use YuushiLabs\DiscordAuth\Support\UsernameGenerator;

$tests = 0;
$failures = [];

function check(string $name, bool $condition): void
{
    global $tests, $failures;
    $tests++;
    if (! $condition) {
        $failures[] = $name;
        fwrite(STDERR, "FAIL: {$name}\n");
    }
}

// --- SafeRedirect ---------------------------------------------------------
check('safe redirect root', SafeRedirect::local('/') === '/');
check('safe redirect path with query and hash', SafeRedirect::local('/server/abc?tab=console#top') === '/server/abc?tab=console#top');
check('safe redirect account page', SafeRedirect::local('/account/discord?linked=1') === '/account/discord?linked=1');
check('reject null', SafeRedirect::local(null) === null);
check('reject array', SafeRedirect::local(['/']) === null);
check('reject absolute url', SafeRedirect::local('https://evil.example/x') === null);
check('reject protocol relative', SafeRedirect::local('//evil.example') === null);
check('reject backslash', SafeRedirect::local('/\\evil.example') === null);
check('reject control chars', SafeRedirect::local("/foo\nbar") === null);
check('reject encoded backslash', SafeRedirect::local('/%5cevil.example') === null);
check('reject self route', SafeRedirect::local('/discord-auth/login') === null);
check('reject logout', SafeRedirect::local('/auth/logout') === null);
check('reject relative without slash', SafeRedirect::local('dashboard') === null);

// --- Snowflake ------------------------------------------------------------
check('snowflake 17 digits', Snowflake::valid('12345678901234567'));
check('snowflake 20 digits', Snowflake::valid('12345678901234567890'));
check('snowflake rejects 16 digits', ! Snowflake::valid('1234567890123456'));
check('snowflake rejects 21 digits', ! Snowflake::valid('123456789012345678901'));
check('snowflake rejects letters', ! Snowflake::valid('12345678901234567a'));
check('snowflake rejects int', ! Snowflake::valid(123456789012345678));
check('normalize list dedupes', Snowflake::normalizeList(['123456789012345678', '123456789012345678', 'bad', 987654321098765432]) === ['123456789012345678', '987654321098765432']);
check('empty allow list allows everyone', Snowflake::allowsAny([], []));
check('empty member list allowed when unrestricted', Snowflake::allowsAny([], []));
check('member in allowed guild', Snowflake::allowsAny(['111111111111111111', '222222222222222222'], ['222222222222222222']));
check('member not in allowed guild', ! Snowflake::allowsAny(['111111111111111111'], ['222222222222222222']));
check('invalid allowed ids do not restrict', Snowflake::allowsAny([], ['not-a-snowflake']));

// --- UsernameGenerator ----------------------------------------------------
check('sanitize keeps allowed chars', UsernameGenerator::sanitize('  Yuushi.Dev_01-x  ') === 'yuushi.dev_01-x');
check('sanitize replaces spaces and symbols', UsernameGenerator::sanitize('Hello World!!') === 'hello_world');
check('sanitize strips edges', UsernameGenerator::sanitize('...name...') === 'name');

$suggest = UsernameGenerator::suggest('yuushi', '123456789012345678', static fn (string $candidate): bool => false);
check('suggest valid', UsernameGenerator::isValid($suggest) && $suggest === 'yuushi');

$suggestTaken = UsernameGenerator::suggest('yuushi', '123456789012345678', static fn (string $candidate): bool => $candidate === 'yuushi');
check('suggest avoids taken name', $suggestTaken !== 'yuushi' && UsernameGenerator::isValid($suggestTaken) && str_contains($suggestTaken, '5678'));

$suggestShort = UsernameGenerator::suggest('a', '123456789012345678', static fn (string $candidate): bool => false);
check('suggest pads short discord names', UsernameGenerator::isValid($suggestShort) && strlen($suggestShort) >= 3);

$suggestEmpty = UsernameGenerator::suggest('!!!', '123456789012345678', static fn (string $candidate): bool => false);
check('suggest falls back to discord tail', UsernameGenerator::isValid($suggestEmpty) && str_starts_with($suggestEmpty, 'discord'));

$suggestLong = UsernameGenerator::suggest(str_repeat('very_long_name_', 5), '123456789012345678', static fn (string $candidate): bool => false);
check('suggest truncates long names', UsernameGenerator::isValid($suggestLong) && strlen($suggestLong) <= UsernameGenerator::MAX_LENGTH);

$suggestLoop = UsernameGenerator::suggest('yuushi', '123456789012345678', static fn (string $candidate): bool => ! str_contains($candidate, '424242'), static fn (int $min, int $max): int => 424242);
check('suggest uses random fallback', UsernameGenerator::isValid($suggestLoop) && str_contains($suggestLoop, '424242'));

check('isValid mirrors panel regex', UsernameGenerator::isValid('abc') && ! UsernameGenerator::isValid('ab') && ! UsernameGenerator::isValid('-abc') && ! UsernameGenerator::isValid('abc-'));

// --- DiscordConfig --------------------------------------------------------
$parsed = DiscordConfig::parseEnvFile("APP_NAME=Panel\nDISCORD_CLIENT_ID=123456789012345678\nDISCORD_CLIENT_SECRET=\"secret value\"\n# comment\nDISCORD_REDIRECT_URI=https://panel.example.com/discord-auth/callback # trailing\nexport DISCORD_EXTRA='single'\nINVALID LINE\n");
check('env parser reads plain values', ($parsed['APP_NAME'] ?? null) === 'Panel');
check('env parser reads double quoted value', ($parsed['DISCORD_CLIENT_SECRET'] ?? null) === 'secret value');
check('env parser strips inline comment', ($parsed['DISCORD_REDIRECT_URI'] ?? null) === 'https://panel.example.com/discord-auth/callback');
check('env parser reads export', ($parsed['DISCORD_EXTRA'] ?? null) === 'single');

$_ENV['DISCORD_CLIENT_ID'] = '123456789012345678';
$_ENV['DISCORD_CLIENT_SECRET'] = 'super-secret';
unset($_ENV['DISCORD_REDIRECT_URI'], $_SERVER['DISCORD_REDIRECT_URI']);
putenv('DISCORD_REDIRECT_URI');
DiscordConfig::flushEnvFileCache();

$config = new DiscordConfig();
check('config detects credentials', $config->isConfigured() && $config->clientIdConfigured() && $config->clientSecretConfigured());
check('config client id is digits', $config->clientId() === '123456789012345678');
check('config redirect override absent', ! $config->redirectUriOverridden() && $config->redirectUri('https://panel.test/discord-auth/callback') === 'https://panel.test/discord-auth/callback');

$_ENV['DISCORD_REDIRECT_URI'] = 'https://panel.example.com/discord-auth/callback';
check('config redirect override used', $config->redirectUriOverridden() && $config->redirectUri('https://fallback') === 'https://panel.example.com/discord-auth/callback');
$_ENV['DISCORD_REDIRECT_URI'] = 'javascript:alert(1)';
check('config rejects invalid redirect override', ! $config->redirectUriOverridden() && $config->redirectUri('https://fallback') === 'https://fallback');
unset($_ENV['DISCORD_REDIRECT_URI']);

$_ENV['DISCORD_CLIENT_ID'] = 'not-a-number';
check('config rejects non-numeric client id', ! $config->clientIdConfigured() && ! $config->isConfigured());
$_ENV['DISCORD_CLIENT_ID'] = '123456789012345678';

// --- DiscordProfile -------------------------------------------------------
$profile = DiscordProfile::fromApiResponse([
    'id' => '123456789012345678',
    'username' => 'Yuushi',
    'global_name' => 'ゆうし',
    'email' => 'Someone@Example.COM ',
    'verified' => true,
    'avatar' => 'a_1234567890abcdef',
]);
check('profile parsed', $profile instanceof DiscordProfile);
check('profile id', $profile?->id === '123456789012345678');
check('profile username', $profile?->username === 'Yuushi');
check('profile email lowercased', $profile?->email === 'someone@example.com');
check('profile verified', $profile?->verified === true);
check('profile avatar url', $profile?->avatarUrl === 'https://cdn.discordapp.com/avatars/123456789012345678/a_1234567890abcdef.png?size=128');
check('profile display name prefers global name', $profile?->displayName() === 'ゆうし');

$a = $profile?->toPendingArray() ?? [];
check('pending array has only non-secret keys', array_keys($a) === ['discord_id', 'discord_username', 'discord_email', 'discord_avatar']);
$rebuilt = DiscordProfile::fromPending($a);
check('profile rebuilt from pending', $rebuilt !== null && $rebuilt->id === $profile?->id && $rebuilt->username === 'Yuushi' && $rebuilt->avatarUrl === $profile?->avatarUrl);
check('pending rejects foreign avatar url', DiscordProfile::fromPending(['discord_id' => '123456789012345678', 'discord_username' => 'x', 'discord_avatar' => 'https://evil.example/a.png'])?->avatarUrl === null);
check('pending rejects invalid id', DiscordProfile::fromPending(['discord_id' => '123', 'discord_username' => 'x']) === null);

check('invalid profile response rejected', DiscordProfile::fromApiResponse(['id' => '123', 'username' => 'x']) === null);
check('missing username rejected', DiscordProfile::fromApiResponse(['id' => '123456789012345678']) === null);
$noGlobal = DiscordProfile::fromApiResponse(['id' => '123456789012345678', 'username' => 'plain', 'email' => 'not-an-email', 'avatar' => 'bad/url']);
check('display name falls back to username', $noGlobal?->displayName() === 'plain');
check('invalid email becomes null', $noGlobal?->email === null);
check('invalid avatar hash becomes null', $noGlobal?->avatarUrl === null);
check('verified defaults false', $noGlobal?->verified === false);

// --- DiscordOAuthClient::authorizeUrl -------------------------------------
$client = new DiscordOAuthClient($config);
$url = $client->authorizeUrl('abc123', 'https://panel.example.com/discord-auth/callback', ['identify', 'email', 'guilds']);
$parts = parse_url($url);
parse_str($parts['query'] ?? '', $query);
check('authorize url host', str_starts_with($url, 'https://discord.com/oauth2/authorize?'));
check('authorize url client id', ($query['client_id'] ?? null) === '123456789012345678');
check('authorize url redirect', ($query['redirect_uri'] ?? null) === 'https://panel.example.com/discord-auth/callback');
check('authorize url response type', ($query['response_type'] ?? null) === 'code');
check('authorize url scopes', ($query['scope'] ?? null) === 'identify email guilds');
check('authorize url state', ($query['state'] ?? null) === 'abc123');
check('authorize url encodes scope space', str_contains($url, 'scope=identify%20email%20guilds'));
check('authorize url never contains secret', ! str_contains($url, 'super-secret'));

// --- Result --------------------------------------------------------------
if ($failures !== []) {
    fwrite(STDERR, sprintf("\n%d of %d PHP checks failed.\n", count($failures), $tests));
    exit(1);
}

echo sprintf("All %d PHP checks passed.\n", $tests);
