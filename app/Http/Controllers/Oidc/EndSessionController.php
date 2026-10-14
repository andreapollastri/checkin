<?php

namespace App\Http\Controllers\Oidc;

use App\Models\Client;
use App\Oidc\Keys;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * GET|POST /oauth/logout — RP-initiated logout (OpenID Connect RP-Initiated Logout 1.0).
 *
 * Ends the Checkin session, then sends the browser back to the application
 * when the requested URL belongs to a registered client.
 */
class EndSessionController
{
    public function __invoke(Request $request, Keys $keys): RedirectResponse
    {
        $client = $this->clientFrom($request, $keys);

        /** @var StatefulGuard $guard */
        $guard = Auth::guard(config('passport.guard', 'web'));

        if ($guard->check()) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $target = $request->input('post_logout_redirect_uri');

        if ($client !== null && is_string($target) && $client->allowsPostLogoutRedirect($target)) {
            if (($state = $request->input('state')) && is_string($state)) {
                $target .= (str_contains($target, '?') ? '&' : '?').http_build_query(['state' => $state]);
            }

            return redirect()->away($target);
        }

        return redirect()->route('login')->with('status', __('You have been signed out.'));
    }

    /**
     * The client named by id_token_hint (verified with our own key) or client_id.
     */
    protected function clientFrom(Request $request, Keys $keys): ?Client
    {
        $hint = $request->input('id_token_hint');

        if (is_string($hint) && $hint !== '') {
            try {
                $claims = JWT::decode($hint, new Key($keys->publicKey(), Keys::ALGORITHM));
                $audience = (array) ($claims->aud ?? []);

                if (count($audience) === 1 && is_string($audience[0]) && ($client = Client::query()->whereKey($audience[0])->first()) !== null) {
                    return $client;
                }
            } catch (Throwable) {
                // An expired or foreign hint is ignored: we still end the session.
            }
        }

        $clientId = $request->input('client_id');

        return is_string($clientId) && $clientId !== '' ? Client::query()->whereKey($clientId)->first() : null;
    }
}
