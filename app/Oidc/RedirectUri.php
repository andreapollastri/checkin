<?php

namespace App\Oidc;

/**
 * What a redirect URI must be before an application is registered with it. The authorization code
 * travels to that address: it has to be one address, of the application, that nobody else reads.
 */
final class RedirectUri
{
    /**
     * Null when the address may be registered, or what is wrong with it.
     */
    public static function problem(string $uri): ?string
    {
        $parts = filter_var($uri, FILTER_VALIDATE_URL) === false ? false : parse_url($uri);

        if ($parts === false || ! isset($parts['host']) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return __('":uri" is not a valid http(s) URL.', ['uri' => $uri]);
        }

        if (str_contains($uri, '*')) {
            return __('":uri" has a wildcard: a redirect URI is one exact address.', ['uri' => $uri]);
        }

        if (isset($parts['fragment']) || str_contains($uri, '#')) {
            return __('":uri" has a fragment (#…): a redirect URI cannot.', ['uri' => $uri]);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return __('":uri" carries a user name or a password: remove them.', ['uri' => $uri]);
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) === 'http' && app()->isProduction() && ! self::isLocal(strtolower($parts['host']))) {
            return __('":uri" is not HTTPS: the authorization code would cross the network in the clear. Only an address of this very machine (localhost, 127.0.0.1) may be http.', ['uri' => $uri]);
        }

        return null;
    }

    /**
     * The machine itself, or a name that never leaves a developer's computer.
     */
    private static function isLocal(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.test');
    }
}
