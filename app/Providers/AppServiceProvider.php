<?php

namespace App\Providers;

use App\Branding\Branding;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Listeners\AccessLogSubscriber;
use App\Models\Client;
use App\Models\User;
use App\Oidc\AccessToken;
use App\Oidc\IdTokenBuilder;
use App\Oidc\IdTokenResponse;
use App\Settings\Settings;
use App\Updates\Updater;
use App\Updates\UpdateState;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The OAuth routes live in routes/oauth.php, with the access check on /oauth/authorize.
        Passport::ignoreRoutes();

        $this->app->singleton(Updater::class, fn (): Updater => new Updater(new UpdateState((string) config('updates.state'))));

        // What the administrators chose in Administration → Branding, read once per request.
        $this->app->singleton(Settings::class);
        $this->app->singleton(Branding::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureNetwork();
        $this->configureBranding();
        $this->configurePassport();
        $this->configureRateLimiting();
        $this->configureLivewire();

        // A suspended account does not sign in with a passkey either.
        Passkeys::authorizeLoginUsing(fn (Request $request, PasskeyUser $user, Passkey $passkey): bool => ! ($user instanceof User && $user->isSuspended()));

        Event::subscribe(AccessLogSubscriber::class);

        // Google and GitHub ship with Socialite; Microsoft comes from SocialiteProviders.
        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Everywhere people really sign in: production, and a staging copy of it too.
        Password::defaults(fn (): ?Password => ! app()->environment('local', 'testing')
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Behind a reverse proxy or a load balancer, the address of the visitor and the scheme come from
     * its headers — but only from the proxies listed in CHECKIN_TRUSTED_PROXIES: anybody could write them.
     */
    protected function configureNetwork(): void
    {
        $proxies = config('checkin.security.trusted_proxies');

        if (is_string($proxies) && trim($proxies) !== '') {
            TrustProxies::at(trim($proxies) === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
        }
    }

    /**
     * The name and the domain chosen in Administration → Branding reach a request through
     * App\Http\Middleware\EnsureKnownHost. A command or a queued job has no request: they are
     * applied as it starts, so the links it writes and the name it signs with are the right ones.
     */
    protected function configureBranding(): void
    {
        Event::listen(function (CommandStarting $event): void {
            if (str_starts_with((string) $event->command, 'checkin:')) {
                rescue(fn () => $this->app->make(Branding::class)->apply(), report: false);
            }
        });

        Event::listen(fn (JobProcessing $event) => rescue(fn () => $this->app->make(Branding::class)->apply(), report: false));
    }

    /**
     * Livewire sends its updates to one address of its own: what guards the pages must guard those
     * too, or a page left open would keep working for somebody who may no longer use it. Uploads
     * are for the administrators alone (the picture of the sign-in page), and only pictures.
     */
    protected function configureLivewire(): void
    {
        // The "web" group already guards that address (the session, the second factor); the role is
        // a matter of the page, and has to be said.
        Livewire::addPersistentMiddleware([
            EnsureUserIsAdmin::class,
        ]);

        config([
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'livewire.temporary_file_upload.middleware' => ['throttle:20,1', 'auth', 'admin'],
            'livewire.temporary_file_upload.preview_mimes' => ['png', 'jpg', 'jpeg', 'webp'],
            'livewire.temporary_file_upload.disk' => Branding::DISK,
        ]);
    }

    /**
     * Passport as an OpenID Connect provider.
     */
    protected function configurePassport(): void
    {
        Passport::useClientModel(Client::class);
        Passport::useAccessTokenEntity(AccessToken::class);

        Passport::tokensCan([
            'openid' => 'Know who you are (a stable, anonymous identifier)',
            'profile' => 'Read your name and username',
            'email' => 'Read your e-mail address',
            'roles' => 'Know your roles in the application',
        ]);

        Passport::tokensExpireIn(CarbonImmutable::now()->addMinutes(max(1, (int) config('checkin.oauth.access_token_minutes', 60))));
        Passport::refreshTokensExpireIn(CarbonImmutable::now()->addDays(max(1, (int) config('checkin.oauth.refresh_token_days', 14))));
        Passport::personalAccessTokensExpireIn(CarbonImmutable::now()->addMonths(6));

        Passport::useAuthorizationServerResponseType(new IdTokenResponse($this->app->make(IdTokenBuilder::class)));

        Passport::authorizationView(fn (array $parameters): Response => response()->view('pages.oauth.authorize', $parameters));
    }

    /**
     * The token endpoint is called server-to-server by every application: generous, but bounded.
     * Social sign-in round trips are bounded per IP.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('oauth-token', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // Each round trip to Google, GitHub or Microsoft hits the redirect and the callback once.
        RateLimiter::for('social', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }
}
