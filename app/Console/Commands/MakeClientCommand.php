<?php

namespace App\Console\Commands;

use App\Enums\ClientAccess;
use App\Models\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;

class MakeClientCommand extends Command
{
    protected $signature = 'checkin:client
        {name? : The application name}
        {--redirect=* : Redirect URI(s), e.g. https://app.test/auth/checkin/callback}
        {--launch= : The launch URL shown on the dashboard}
        {--everyone : Open to every Checkin account (default: assigned people only)}
        {--untrusted : Show the consent screen (default: trusted, first-party)}
        {--description=}';

    protected $description = 'Register an application (OAuth 2.0 / OpenID Connect client) and print its credentials';

    public function handle(): int
    {
        $name = $this->argument('name');
        $name = is_string($name) && $name !== '' ? $name : text('Application name', required: true);

        $redirects = array_values(array_filter((array) $this->option('redirect')));

        if ($redirects === []) {
            $redirects = [text('Redirect URI', placeholder: 'https://app.test/auth/checkin/callback', required: true)];
        }

        $plainSecret = Str::random(40);

        $client = new Client;
        $client->forceFill([
            'name' => $name,
            'description' => is_string($description = $this->option('description')) && $description !== '' ? $description : null,
            'launch_url' => is_string($launch = $this->option('launch')) && $launch !== '' ? $launch : null,
            'secret' => $plainSecret,
            'provider' => 'users',
            'redirect_uris' => $redirects,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
            'trusted' => ! $this->option('untrusted'),
            'access' => $this->option('everyone') ? ClientAccess::Everyone : ClientAccess::Assigned,
        ])->save();

        $this->components->info("Application \"{$name}\" registered.");
        $this->newLine();
        $url = rtrim((string) config('app.url'), '/');
        $this->line('A product of the family (Boogle, Hackly, IndieStats, Johnny, Newsletter, Studio) — Single sign-on → Checkin, or its .env:');
        $this->newLine();
        $this->line('SSO_OIDC_ISSUER='.$url);
        $this->line('SSO_OIDC_CLIENT_ID='.$client->getKey());
        $this->line('SSO_OIDC_CLIENT_SECRET='.$plainSecret);
        $this->line('SSO_OIDC_SCOPES="openid profile email roles"');
        $this->line('SSO_OIDC_ROLE_CLAIM=roles');
        $this->newLine();
        $this->line('Any other Laravel app, with andreapollastri/checkin-client:');
        $this->newLine();
        $this->line('CHECKIN_URL='.$url);
        $this->line('CHECKIN_CLIENT_ID='.$client->getKey());
        $this->line('CHECKIN_CLIENT_SECRET='.$plainSecret);
        $this->newLine();
        $this->components->warn('The secret is stored hashed and cannot be shown again.');

        if ($client->access === ClientAccess::Assigned) {
            $this->components->info('Access is restricted: assign people to this application in the admin panel.');
        }

        return self::SUCCESS;
    }
}
