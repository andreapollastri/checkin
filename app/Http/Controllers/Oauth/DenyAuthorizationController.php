<?php

namespace App\Http\Controllers\Oauth;

use App\Oidc\Concerns\RetrievesOidcAuthRequest;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController as BaseController;

class DenyAuthorizationController extends BaseController
{
    use RetrievesOidcAuthRequest;
}
