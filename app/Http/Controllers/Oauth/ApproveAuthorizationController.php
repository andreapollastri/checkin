<?php

namespace App\Http\Controllers\Oauth;

use App\Oidc\Concerns\RetrievesOidcAuthRequest;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController as BaseController;

class ApproveAuthorizationController extends BaseController
{
    use RetrievesOidcAuthRequest;
}
