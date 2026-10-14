<?php

namespace App\Oidc;

use Laravel\Passport\Passport;
use RuntimeException;

/**
 * Passport's RSA key pair, exposed as the OpenID Connect signing key.
 */
class Keys
{
    public const ALGORITHM = 'RS256';

    public function privateKey(): string
    {
        return $this->read('private');
    }

    public function publicKey(): string
    {
        return $this->read('public');
    }

    /**
     * RFC 7638 thumbprint of the public key, used as the "kid".
     */
    public function kid(): string
    {
        $jwk = $this->publicJwk(withKid: false);

        $canonical = json_encode(['e' => $jwk['e'], 'kty' => $jwk['kty'], 'n' => $jwk['n']], JSON_UNESCAPED_SLASHES);

        return self::base64url(hash('sha256', (string) $canonical, true));
    }

    /**
     * @return array<string, string>
     */
    public function publicJwk(bool $withKid = true): array
    {
        $resource = openssl_pkey_get_public($this->publicKey());

        if ($resource === false) {
            throw new RuntimeException('The OAuth public key could not be read.');
        }

        $details = openssl_pkey_get_details($resource);

        if ($details === false || ! isset($details['rsa'])) {
            throw new RuntimeException('The OAuth public key is not an RSA key.');
        }

        $jwk = [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => self::ALGORITHM,
            'n' => self::base64url($details['rsa']['n']),
            'e' => self::base64url($details['rsa']['e']),
        ];

        if ($withKid) {
            $jwk['kid'] = $this->kid();
        }

        return $jwk;
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    public function jwks(): array
    {
        return ['keys' => [$this->publicJwk()]];
    }

    public static function base64url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    protected function read(string $type): string
    {
        $key = str_replace('\\n', "\n", (string) config("passport.{$type}_key"));

        if ($key !== '') {
            return $key;
        }

        $path = Passport::keyPath("oauth-{$type}.key");

        if (! is_readable($path)) {
            throw new RuntimeException("The OAuth {$type} key is missing: run `php artisan passport:keys`.");
        }

        return (string) file_get_contents($path);
    }
}
