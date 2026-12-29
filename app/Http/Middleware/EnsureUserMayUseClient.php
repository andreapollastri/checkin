<?php

namespace App\Http\Middleware;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\Client;
use App\Oidc\IdTokenBuilder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On /oauth/authorize: the signed-in person must be allowed to use the application.
 * Guests pass through (Passport sends them to the login page and back).
 */
class EnsureUserMayUseClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $clientId = $request->query('client_id');

        if ($user === null || ! is_string($clientId) || $clientId === '') {
            return $next($request);
        }

        $client = Client::query()->find($clientId);

        // Unknown or disabled applications get Passport's own "invalid_client" answer.
        if ($client === null || $client->revoked) {
            return $next($request);
        }

        // An address nobody confirmed is not handed to an application: first the link in the email, then
        // back here.
        if (! $user->isBarred() && ! $user->hasVerifiedEmail()) {
            AccessLog::record(AccessEvent::AppDenied, $user, $client, ['reason' => 'unverified']);
            redirect()->setIntendedUrl($request->fullUrl());

            return redirect()->route('verification.notice');
        }

        if (! $user->canAccessClient($client)) {
            // Why, in the order a person can do something about it: the account, the address, the list.
            $reason = $user->barredFor() ?? ($client->admitsEmail($user->email) ? 'not_assigned' : 'app_domain');

            AccessLog::record(AccessEvent::AppDenied, $user, $client, ['reason' => $reason]);

            return response()->view('pages.oauth.denied', [
                'client' => $client,
                'user' => $user,
                'reason' => $reason,
                'redirectUri' => $this->redirectUriFor($request, $client),
            ], 403);
        }

        return $next($request);
    }

    /**
     * A safe "Back to the app" link: the error redirect the OAuth client expects, when valid.
     */
    protected function redirectUriFor(Request $request, Client $client): ?string
    {
        $redirectUri = $request->query('redirect_uri');

        if (! is_string($redirectUri) || ! in_array($redirectUri, $client->redirect_uris, true)) {
            return null;
        }

        $query = http_build_query(array_filter([
            'error' => 'access_denied',
            'error_description' => 'You do not have access to '.$client->name.'.',
            'state' => $request->query('state'),
            'iss' => IdTokenBuilder::issuer(),
        ]), '', '&', PHP_QUERY_RFC3986);

        return $redirectUri.(str_contains($redirectUri, '?') ? '&' : '?').$query;
    }
}
