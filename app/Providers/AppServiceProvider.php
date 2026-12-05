<?php

namespace App\Providers;

use App\Listeners\AccessLogSubscriber;
use App\Models\Client;
use App\Oidc\AccessToken;
use App\Oidc\IdTokenBuilder;
use App\Oidc\IdTokenResponse;
use App\Updates\Updater;
use App\Updates\UpdateState;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\Passport;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configurePassport();
        $this->configureRateLimiting();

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

        Password::defaults(fn (): ?Password => app()->isProduction()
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

        Passport::tokensExpireIn(CarbonImmutable::now()->addHour());
        Passport::refreshTokensExpireIn(CarbonImmutable::now()->addDays(14));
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
