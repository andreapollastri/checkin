<?php

namespace App\Providers;

use App\Oidc\AuthCodeGrant;
use App\Oidc\RefreshTokenGrant;
use DateInterval;
use Laravel\Passport\Bridge;
use Laravel\Passport\Passport;
use Laravel\Passport\PassportServiceProvider as BaseServiceProvider;
use League\OAuth2\Server\Grant\AuthCodeGrant as BaseAuthCodeGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant as BaseRefreshTokenGrant;

/**
 * Passport, with the OpenID Connect aware authorization code grant and a refresh token
 * grant that checks the person again.
 *
 * Package discovery is disabled for laravel/passport in composer.json so
 * this provider is the only one registered.
 */
class PassportServiceProvider extends BaseServiceProvider
{
    protected function buildAuthCodeGrant(): BaseAuthCodeGrant
    {
        return new AuthCodeGrant(
            $this->app->make(Bridge\AuthCodeRepository::class),
            $this->app->make(Bridge\RefreshTokenRepository::class),
            new DateInterval('PT10M'),
        );
    }

    protected function makeRefreshTokenGrant(): BaseRefreshTokenGrant
    {
        return tap(new RefreshTokenGrant(
            $this->app->make(Bridge\RefreshTokenRepository::class),
        ), function (RefreshTokenGrant $grant): void {
            $grant->setRefreshTokenTTL(Passport::refreshTokensExpireIn());
        });
    }
}
