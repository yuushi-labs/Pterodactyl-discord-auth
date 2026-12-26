<?php

declare(strict_types=1);

namespace YuushiLabs\DiscordAuth\Services;

use Illuminate\Support\Facades\Http;
use Throwable;
use YuushiLabs\DiscordAuth\Data\DiscordProfile;
use YuushiLabs\DiscordAuth\Exceptions\DiscordAuthException;
use YuushiLabs\DiscordAuth\Support\DiscordConfig;
use YuushiLabs\DiscordAuth\Support\Snowflake;

/**
 * Thin client for the three Discord OAuth2 endpoints the extension uses.
 *
 * The access token and client secret are only ever sent to Discord over HTTPS and are
 * never logged, stored or returned to the browser.
 */
final class DiscordOAuthClient
{
    public const AUTHORIZE_ENDPOINT = 'https://discord.com/oauth2/authorize';

    public const TOKEN_ENDPOINT = 'https://discord.com/api/v10/oauth2/token';

    public const CURRENT_USER_ENDPOINT = 'https://discord.com/api/v10/users/@me';

    public const CURRENT_USER_GUILDS_ENDPOINT = 'https://discord.com/api/v10/users/@me/guilds';

    private const USER_AGENT = 'Pterodactyl-Discord-Auth/1.0';

    private const TIMEOUT_SECONDS = 15;

    public function __construct(private readonly DiscordConfig $config) {}

    /**
     * @param  list<string>  $scopes
     */
    public function authorizeUrl(string $state, string $redirectUri, array $scopes): string
    {
        $query = http_build_query([
            'client_id' => $this->config->clientId(),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return self::AUTHORIZE_ENDPOINT.'?'.$query;
    }

    /**
     * Exchange an authorization code for an access token.
     *
     * @throws DiscordAuthException
     */
    public function exchangeCode(string $code, string $redirectUri): string
    {
        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withUserAgent(self::USER_AGENT)
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(self::TOKEN_ENDPOINT, [
                    'client_id' => $this->config->clientId(),
                    'client_secret' => $this->config->clientSecret(),
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => $redirectUri,
                ]);
        } catch (Throwable) {
            throw new DiscordAuthException('token_exchange_failed');
        }

        if (! $response->successful()) {
            throw new DiscordAuthException('token_exchange_failed');
        }

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new DiscordAuthException('token_missing');
        }

        return $token;
    }

    /**
     * Fetch the connected Discord account.
     *
     * @throws DiscordAuthException
     */
    public function fetchProfile(string $accessToken): DiscordProfile
    {
        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->withUserAgent(self::USER_AGENT)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::CURRENT_USER_ENDPOINT);
        } catch (Throwable) {
            throw new DiscordAuthException('profile_fetch_failed');
        }

        if (! $response->successful()) {
            throw new DiscordAuthException('profile_fetch_failed');
        }

        $data = $response->json();
        $profile = is_array($data) ? DiscordProfile::fromApiResponse($data) : null;
        if ($profile === null) {
            throw new DiscordAuthException('profile_invalid');
        }

        return $profile;
    }

    /**
     * The IDs of the Discord servers the account is a member of (at most 200; Discord caps
     * normal users at 200 servers, so a single page is complete). Requires `guilds` scope.
     *
     * @return list<string>
     *
     * @throws DiscordAuthException
     */
    public function fetchGuildIds(string $accessToken): array
    {
        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->withUserAgent(self::USER_AGENT)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::CURRENT_USER_GUILDS_ENDPOINT, ['limit' => 200]);
        } catch (Throwable) {
            throw new DiscordAuthException('guild_fetch_failed');
        }

        if (! $response->successful()) {
            throw new DiscordAuthException('guild_fetch_failed');
        }

        $guilds = $response->json();
        if (! is_array($guilds)) {
            return [];
        }

        $ids = [];
        foreach ($guilds as $guild) {
            $id = is_array($guild) ? ($guild['id'] ?? null) : null;
            if (Snowflake::valid($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
