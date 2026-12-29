<?php

namespace App\Oidc;

use App\Branding\Branding;
use App\Models\Client;
use App\Models\User;
use Firebase\JWT\JWT;
use Laravel\Passport\Passport;

/**
 * Builds and signs ID tokens with Passport's private key.
 */
class IdTokenBuilder
{
    public function __construct(protected Keys $keys) {}

    /**
     * @param  list<string>  $scopes
     * @param  list<string>|null  $amr  how the person signed in (App\Auth\AuthenticationMethods); unknown on a refresh
     */
    public function build(string $userId, string $clientId, array $scopes, ?string $nonce = null, ?string $accessToken = null, ?array $amr = null, ?int $authTime = null): ?string
    {
        $user = User::query()->find($userId);

        if ($user === null) {
            return null;
        }

        $now = now();

        $claims = array_merge([
            'iss' => self::issuer(),
            'aud' => $clientId,
            'iat' => $now->getTimestamp(),
            'exp' => $now->add(Passport::tokensExpireIn())->getTimestamp(),
            'auth_time' => $authTime ?? ($user->last_login_at ?? $user->created_at)?->getTimestamp(),
        ], Claims::for($user, $scopes, Client::query()->find($clientId)));

        if ($amr !== null && $amr !== []) {
            $claims['amr'] = $amr;
            // "mfa" in the methods: the sign-in used two factors.
            $claims['acr'] = in_array('mfa', $amr, true) ? 'urn:checkin:mfa' : 'urn:checkin:single';
        }

        if ($nonce !== null) {
            $claims['nonce'] = $nonce;
        }

        if ($accessToken !== null) {
            $claims['at_hash'] = $this->accessTokenHash($accessToken);
        }

        return JWT::encode($claims, $this->keys->privateKey(), Keys::ALGORITHM, $this->keys->kid());
    }

    /**
     * The issuer identifier: the public address of this installation, without a trailing slash —
     * APP_URL, or the domain chosen in Administration → Branding.
     */
    public static function issuer(): string
    {
        return app(Branding::class)->url();
    }

    /**
     * Left half of the SHA-256 of the access token, base64url encoded (OIDC Core 3.1.3.6).
     */
    protected function accessTokenHash(string $accessToken): string
    {
        $hash = hash('sha256', $accessToken, true);

        return Keys::base64url(substr($hash, 0, 16));
    }
}
