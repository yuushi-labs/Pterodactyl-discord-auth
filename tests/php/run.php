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
require __DIR__.'/../../src/Support/SemVer.php';
require __DIR__.'/../../src/Support/Sha256Sums.php';
require __DIR__.'/../../src/Support/ReleaseUrlPolicy.php';
require __DIR__.'/../../src/Support/ReleasePayload.php';
require __DIR__.'/../../src/Data/DiscordProfile.php';
require __DIR__.'/../../src/Services/DiscordOAuthClient.php';

use YuushiLabs\DiscordAuth\Data\DiscordProfile;
use YuushiLabs\DiscordAuth\Services\DiscordOAuthClient;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\ReleasePayload;
use YuushiLabs\DiscordAuth\Support\ReleaseUrlPolicy;
use YuushiLabs\DiscordAuth\Support\SafeRedirect;
use YuushiLabs\DiscordAuth\Support\SemVer;
use YuushiLabs\DiscordAuth\Support\Sha256Sums;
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

// --- SemVer ----------------------------------------------------------------
check('semver accepts plain x.y.z', SemVer::valid('1.2.3') && SemVer::valid('0.0.1') && SemVer::valid('10.20.30'));
check('semver rejects pre-release, v prefix, leading zero and partial versions', ! SemVer::valid('1.2') && ! SemVer::valid('v1.2.3') && ! SemVer::valid('01.2.3') && ! SemVer::valid('1.2.3-beta.1') && ! SemVer::valid('1.2.3+build') && ! SemVer::valid('1.2.3.4') && ! SemVer::valid(''));
check('semver fromTag only accepts stable vX.Y.Z tags', SemVer::fromTag('v1.1.0') === '1.1.0' && SemVer::fromTag('1.1.0') === null && SemVer::fromTag('v1.1.0-rc.1') === null && SemVer::fromTag('v01.1.0') === null);
check('semver isNewer compares numerically', SemVer::isNewer('1.1.0', '1.0.2') && SemVer::isNewer('1.0.10', '1.0.2') && SemVer::isNewer('2.0.0', '1.99.99'));
check('semver isNewer is false for same, older and invalid versions', ! SemVer::isNewer('1.0.2', '1.0.2') && ! SemVer::isNewer('1.0.2', '1.1.0') && ! SemVer::isNewer('1.0.2-beta', '1.0.0') && ! SemVer::isNewer('x', '1.0.0'));
check('semver compare', SemVer::compare('1.10.0', '1.9.9') === 1 && SemVer::compare('1.0.0', '1.0.0') === 0 && SemVer::compare('bad', '1.0.0') === null);

// --- Sha256Sums ------------------------------------------------------------
$hashA = hash('sha256', 'package-a');
$hashB = strtoupper(hash('sha256', 'package-b'));
$sums = Sha256Sums::parse("# comment\n{$hashA}  pterodactyl-discord-auth-v1.1.0.pteroext\n{$hashB} *pterodactyl-discord-auth.pteroext\n" . str_repeat('a', 64) . "  ../evil.pteroext\nnot a checksum line\n");
check('sha256 sums parse sha256sum lines', count($sums) === 2 && ($sums['pterodactyl-discord-auth-v1.1.0.pteroext'] ?? null) === $hashA);
check('sha256 sums lowercase binary marker lines', ($sums['pterodactyl-discord-auth.pteroext'] ?? null) === strtolower($hashB));
check('sha256 sums reject path names', ! isset($sums['../evil.pteroext']));
check('sha256 sums expected returns only valid hashes', Sha256Sums::expected($sums, 'pterodactyl-discord-auth-v1.1.0.pteroext') === $hashA && Sha256Sums::expected($sums, 'missing.pteroext') === null && Sha256Sums::expected(['x' => 'zz'], 'x') === null);
check('sha256 isValidHash', Sha256Sums::isValidHash($hashA) && ! Sha256Sums::isValidHash('abc') && ! Sha256Sums::isValidHash(str_repeat('g', 64)));
$tmpPackage = tempnam(sys_get_temp_dir(), 'dca-sha-');
file_put_contents($tmpPackage, 'package-a');
check('sha256 matches real file with hash_equals', Sha256Sums::matches($hashA, $tmpPackage) && Sha256Sums::matches(strtoupper($hashA), $tmpPackage));
check('sha256 rejects tampered file', ! Sha256Sums::matches(hash('sha256', 'package-tampered'), $tmpPackage));
file_put_contents($tmpPackage, 'package-a-tampered');
check('sha256 rejects changed contents', ! Sha256Sums::matches($hashA, $tmpPackage));
check('sha256 rejects missing file and bad expected hash', ! Sha256Sums::matches($hashA, $tmpPackage.'.missing') && ! Sha256Sums::matches('not-a-hash', $tmpPackage));
check('sha256 matchesContents', Sha256Sums::matchesContents($hashA, 'package-a') && ! Sha256Sums::matchesContents($hashA, 'package-b'));
@unlink($tmpPackage);

// --- ReleaseUrlPolicy ------------------------------------------------------
$download = 'https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/download/v1.1.0/pterodactyl-discord-auth-v1.1.0.pteroext';
$checksumsUrl = 'https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/download/v1.1.0/SHA256SUMS.txt';
check('url policy accepts the fixed release API URL', ReleaseUrlPolicy::isReleaseApiUrl(ReleaseUrlPolicy::RELEASE_API_URL));
check('url policy rejects other release API URLs', ! ReleaseUrlPolicy::isReleaseApiUrl('https://api.github.com/repos/other/repo/releases/latest') && ! ReleaseUrlPolicy::isReleaseApiUrl(ReleaseUrlPolicy::RELEASE_API_URL.'?x=1') && ! ReleaseUrlPolicy::isReleaseApiUrl('http://api.github.com/repos/yuushi-labs/Pterodactyl-discord-auth/releases/latest'));
check('url policy accepts repository release asset URLs', ReleaseUrlPolicy::isAllowedDownloadUrl($download) && ReleaseUrlPolicy::isAllowedDownloadUrl($checksumsUrl));
check('url policy rejects foreign hosts and repos', ! ReleaseUrlPolicy::isAllowedDownloadUrl('https://evil.example/yuushi-labs/Pterodactyl-discord-auth/releases/download/v1.1.0/pterodactyl-discord-auth.pteroext') && ! ReleaseUrlPolicy::isAllowedDownloadUrl('https://github.com/other/repo/releases/download/v1.1.0/pterodactyl-discord-auth.pteroext') && ! ReleaseUrlPolicy::isAllowedDownloadUrl('https://github.com.evil.example/yuushi-labs/Pterodactyl-discord-auth/releases/download/v1.1.0/pterodactyl-discord-auth.pteroext'));
check('url policy rejects http and extra path segments', ! ReleaseUrlPolicy::isAllowedDownloadUrl('http://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/download/v1.1.0/pterodactyl-discord-auth.pteroext') && ! ReleaseUrlPolicy::isAllowedDownloadUrl($download.'/extra') && ! ReleaseUrlPolicy::isAllowedDownloadUrl($download.'?token=1'));
check('url policy accepts GitHub asset storage redirect hosts', ReleaseUrlPolicy::isAllowedRedirectUrl('https://objects.githubusercontent.com/github-production-release-asset-2e65be/123/456?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Expires=300') && ReleaseUrlPolicy::isAllowedRedirectUrl('https://release-assets.githubusercontent.com/github-production-release-asset/123/456'));
check('url policy accepts the asset URL itself as a redirect target', ReleaseUrlPolicy::isAllowedRedirectUrl($download));
check('url policy rejects redirects outside https GitHub storage', ! ReleaseUrlPolicy::isAllowedRedirectUrl('https://evil.example/asset') && ! ReleaseUrlPolicy::isAllowedRedirectUrl('http://objects.githubusercontent.com/asset') && ! ReleaseUrlPolicy::isAllowedRedirectUrl('https://objects.githubusercontent.com:8443/asset') && ! ReleaseUrlPolicy::isAllowedRedirectUrl('https://user:pass@objects.githubusercontent.com/asset') && ! ReleaseUrlPolicy::isAllowedRedirectUrl('https://objects.githubusercontent.com/../asset') && ! ReleaseUrlPolicy::isAllowedRedirectUrl('https://objects.githubusercontent.com\\@evil.example/asset'));
check('url policy accepts only this repository release pages', ReleaseUrlPolicy::isAllowedReleasePageUrl(ReleaseUrlPolicy::RELEASES_PAGE_URL) && ReleaseUrlPolicy::isAllowedReleasePageUrl('https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/tag/v1.1.0') && ! ReleaseUrlPolicy::isAllowedReleasePageUrl('https://evil.example/yuushi-labs/Pterodactyl-discord-auth/releases/tag/v1.1.0'));

// --- ReleasePayload --------------------------------------------------------
$releaseAsset = static fn (string $name, string $url, int $size = 1234): array => ['name' => $name, 'browser_download_url' => $url, 'size' => $size];
$release = static function (array $assets, array $overrides = []) use ($checksumsUrl, $releaseAsset, $download): array {
    return array_merge([
        'tag_name' => 'v1.1.0',
        'draft' => false,
        'prerelease' => false,
        'html_url' => 'https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/tag/v1.1.0',
        'published_at' => '2026-12-26T00:00:00Z',
        'assets' => $assets,
    ], $overrides);
};
$validAssets = [
    $releaseAsset('pterodactyl-discord-auth-v1.1.0.pteroext', $download),
    $releaseAsset('pterodactyl-discord-auth.pteroext', 'https://github.com/yuushi-labs/Pterodactyl-discord-auth/releases/download/v1.1.0/pterodactyl-discord-auth.pteroext'),
    $releaseAsset('SHA256SUMS.txt', $checksumsUrl, 200),
];
$parsedRelease = ReleasePayload::parse($release($validAssets));
check('release payload picks the versioned package', ($parsedRelease['version'] ?? null) === '1.1.0' && ($parsedRelease['asset_name'] ?? null) === 'pterodactyl-discord-auth-v1.1.0.pteroext' && ($parsedRelease['asset_url'] ?? null) === $download);
check('release payload reads checksum asset', ($parsedRelease['checksums_url'] ?? null) === $checksumsUrl && ($parsedRelease['checksums_size'] ?? null) === 200);
$plainOnly = ReleasePayload::parse($release([$validAssets[1], $validAssets[2]]));
check('release payload falls back to the fixed package name', ($plainOnly['asset_name'] ?? null) === 'pterodactyl-discord-auth.pteroext');
$evilHtml = ReleasePayload::parse($release($validAssets, ['html_url' => 'https://evil.example/phish']));
check('release payload ignores foreign release page links', ($evilHtml['html_url'] ?? null) === ReleaseUrlPolicy::RELEASES_PAGE_URL);

$refusals = [
    'draft release refused' => $release($validAssets, ['draft' => true]),
    'pre-release refused' => $release($validAssets, ['prerelease' => true]),
    'non-semver tag refused' => $release($validAssets, ['tag_name' => 'nightly']),
    'pre-release tag refused' => $release($validAssets, ['tag_name' => 'v1.1.0-rc.1']),
    'missing package refused' => $release([$validAssets[2]]),
    'missing checksums refused' => $release([$validAssets[0], $validAssets[1]]),
    'foreign package host refused' => $release([$releaseAsset('pterodactyl-discord-auth-v1.1.0.pteroext', 'https://evil.example/pterodactyl-discord-auth-v1.1.0.pteroext'), $validAssets[2]]),
    'foreign checksum host refused' => $release([$validAssets[0], $releaseAsset('SHA256SUMS.txt', 'https://evil.example/SHA256SUMS.txt')]),
    'oversized package refused' => $release([$releaseAsset('pterodactyl-discord-auth-v1.1.0.pteroext', $download, ReleasePayload::MAX_PACKAGE_BYTES + 1), $validAssets[2]]),
    'zero size package refused' => $release([$releaseAsset('pterodactyl-discord-auth-v1.1.0.pteroext', $download, 0), $validAssets[2]]),
    'oversized checksums refused' => $release([$validAssets[0], $releaseAsset('SHA256SUMS.txt', $checksumsUrl, ReleasePayload::MAX_CHECKSUMS_BYTES + 1)]),
    'missing assets list refused' => $release([], ['assets' => null]),
];
foreach ($refusals as $label => $payload) {
    $threw = false;
    try {
        ReleasePayload::parse($payload);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    check($label, $threw);
}

// --- Result --------------------------------------------------------------
if ($failures !== []) {
    fwrite(STDERR, sprintf("\n%d of %d PHP checks failed.\n", count($failures), $tests));
    exit(1);
}

echo sprintf("All %d PHP checks passed.\n", $tests);
