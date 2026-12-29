<?php

namespace App\Http\Controllers\Auth;

use App\Auth\SecondFactor;
use App\Enums\AccessEvent;
use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use LogicException;
use Symfony\Component\HttpFoundation\RedirectResponse as ProviderRedirect;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sign-in with Google, GitHub and Microsoft, and connecting those identities
 * to an account from Security settings.
 *
 * An external identity is a way into an existing account, never a new one.
 * It replaces the password, not the second factor: people with TOTP still
 * get Fortify's two-factor challenge.
 */
class SocialLoginController extends Controller
{
    /** Session key: the provider being connected from Security settings. */
    private const LINKING = 'social.linking';

    /** Session key read by the access log: how this sign-in started. */
    public const VIA = 'login.via';

    /**
     * Send a guest to the provider to sign in.
     */
    public function redirect(Request $request, SocialProvider $provider): ProviderRedirect
    {
        abort_unless($provider->isEnabled(), 404);

        $request->session()->forget(self::LINKING);

        return $this->driver($provider)->redirect();
    }

    /**
     * Send a signed-in person to the provider to connect it to their account.
     */
    public function link(Request $request, SocialProvider $provider): ProviderRedirect
    {
        abort_unless($provider->isEnabled(), 404);

        $request->session()->put(self::LINKING, $provider->value);

        return $this->driver($provider)->redirect();
    }

    /**
     * The provider sends the person back here, for both sign-in and connection.
     */
    public function callback(Request $request, SocialProvider $provider): Response
    {
        abort_unless($provider->isEnabled(), 404);

        $user = $request->user();
        $linking = $request->session()->pull(self::LINKING) === $provider->value && $user instanceof User;
        $back = $linking ? route('security.edit') : route('login');

        // The person cancelled, or the provider refused (e.g. a tenant that does not allow the app).
        if ($request->filled('error')) {
            return redirect($back)->with('social.error', __('Sign-in with :provider was cancelled.', ['provider' => $provider->label()]));
        }

        try {
            $identity = $this->driver($provider)->user();
        } catch (InvalidStateException) {
            return redirect($back)->with('social.error', __('The :provider sign-in expired. Please try again.', ['provider' => $provider->label()]));
        } catch (Throwable $exception) {
            report($exception);

            return redirect($back)->with('social.error', __('Sign-in with :provider could not be completed. Please try again.', ['provider' => $provider->label()]));
        }

        if (! $identity instanceof AbstractUser || blank($identity->getId())) {
            return redirect($back)->with('social.error', __('Sign-in with :provider could not be completed. Please try again.', ['provider' => $provider->label()]));
        }

        return $linking
            ? $this->connect($user, $provider, $identity)
            : $this->signIn($request, $provider, $identity);
    }

    /**
     * Sign in the person the identity is connected to.
     */
    private function signIn(Request $request, SocialProvider $provider, AbstractUser $identity): Response
    {
        $account = SocialAccount::findFor($provider, $identity) ?? $this->connectByEmail($provider, $identity);

        if ($account === null) {
            AccessLog::record(AccessEvent::Failed, email: $identity->getEmail(), context: [
                'method' => $provider->value,
                'reason' => 'not_connected',
            ]);

            return redirect()->route('login')->with('social.error', __('No account is connected to this :provider account. Sign in with your e-mail, then connect :provider from Settings → Security.', ['provider' => $provider->label()]));
        }

        $user = $account->user;

        if ($user->isSuspended()) {
            AccessLog::record(AccessEvent::Failed, $user, context: ['method' => $provider->value, 'reason' => 'suspended']);

            return redirect()->route('login')->with('social.error', __('Your account is suspended. Contact an administrator.'));
        }

        $account->forceFill(SocialAccount::profileOf($identity) + ['last_used_at' => now()])->save();
        $request->session()->put(self::VIA, $provider->value);

        // The same second step as after a password: the authenticator app, a passkey or a code by email.
        if (($challenge = SecondFactor::handOver($request, $user, remember: false)) !== null) {
            return $challenge;
        }

        Auth::guard(config('fortify.guard'))->login($user);

        $request->session()->regenerate();

        // Back to where the person was going (often /oauth/authorize), like a password sign-in.
        return app(LoginResponse::class)->toResponse($request);
    }

    /**
     * First sign-in with a provider that verified the address of an existing account.
     */
    private function connectByEmail(SocialProvider $provider, AbstractUser $identity): ?SocialAccount
    {
        if (! config('checkin.social.link_by_email') || ($email = $provider->verifiedEmail($identity)) === null) {
            return null;
        }

        $user = User::query()->where('email', $email)->first();

        // The person already connected another identity of this provider: do not replace it silently.
        if ($user === null || $user->socialAccounts()->where('provider', $provider->value)->exists()) {
            return null;
        }

        $account = $user->socialAccounts()->create(['provider' => $provider] + SocialAccount::profileOf($identity));

        AccessLog::record(AccessEvent::SocialConnected, $user, context: ['provider' => $provider->value, 'by' => 'email']);

        return $account->setRelation('user', $user);
    }

    /**
     * Connect the identity to the signed-in account (from Security settings).
     */
    private function connect(User $user, SocialProvider $provider, AbstractUser $identity): RedirectResponse
    {
        $existing = SocialAccount::findFor($provider, $identity);

        if ($existing !== null && ! $existing->user->is($user)) {
            return redirect()->route('security.edit')->with('social.error', __('This :provider account is already connected to another person.', ['provider' => $provider->label()]));
        }

        $user->socialAccounts()->updateOrCreate(['provider' => $provider->value], SocialAccount::profileOf($identity));

        AccessLog::record(AccessEvent::SocialConnected, $user, context: ['provider' => $provider->value]);

        return redirect()->route('security.edit')->with('social.status', __(':provider connected. You can now use it to sign in.', ['provider' => $provider->label()]));
    }

    /**
     * The OAuth 2.0 driver, sending people back to our callback whatever APP_URL is.
     */
    private function driver(SocialProvider $provider): AbstractProvider
    {
        $driver = Socialite::driver($provider->value);

        if (! $driver instanceof AbstractProvider) {
            throw new LogicException("The {$provider->value} Socialite driver is not an OAuth 2.0 provider.");
        }

        return $driver->redirectUrl(route('social.callback', $provider));
    }
}
