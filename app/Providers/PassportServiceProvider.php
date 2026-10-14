<?php

namespace App\Providers;

use App\Oidc\AuthCodeGrant;
use DateInterval;
use Laravel\Passport\Bridge;
use Laravel\Passport\PassportServiceProvider as BaseServiceProvider;
use League\OAuth2\Server\Grant\AuthCodeGrant as BaseAuthCodeGrant;

/**
 * Passport, with the OpenID Connect aware authorization code grant.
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
}
