<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /** @var array{private: string, public: string}|null */
    protected static ?array $oauthKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Passport signs tokens with an RSA key pair; tests use one generated once per process.
        self::$oauthKeys ??= self::generateOauthKeys();

        config([
            'passport.private_key' => self::$oauthKeys['private'],
            'passport.public_key' => self::$oauthKeys['public'],
        ]);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * @return array{private: string, public: string}
     */
    protected static function generateOauthKeys(): array
    {
        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($resource, $private);

        return ['private' => $private, 'public' => openssl_pkey_get_details($resource)['key']];
    }

    /**
     * A PKCE verifier and its S256 challenge.
     *
     * @return array{verifier: string, challenge: string}
     */
    protected function pkce(): array
    {
        $verifier = Str::random(64);

        return [
            'verifier' => $verifier,
            'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ];
    }
}
