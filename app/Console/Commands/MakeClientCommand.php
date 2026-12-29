<?php

namespace App\Console\Commands;

use App\Access\EmailDomains;
use App\Enums\ClientAccess;
use App\Models\Client;
use App\Oidc\RedirectUri;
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
        {--domain=* : Only addresses in these e-mail domains sign in, e.g. example.com or *.example.com (default: any)}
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

        foreach ($redirects as $redirect) {
            if (($problem = RedirectUri::problem((string) $redirect)) !== null) {
                $this->components->error($problem);

                return self::INVALID;
            }
        }

        $typed = array_values(array_filter((array) $this->option('domain'), is_string(...)));

        if (($rejected = EmailDomains::rejected($typed)) !== []) {
            $this->components->error('Not an e-mail domain: '.implode(', ', $rejected).'. Write example.com, or *.example.com for its subdomains.');

            return self::INVALID;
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
            'allowed_email_domains' => EmailDomains::parse($typed) ?: null,
        ])->save();

        $this->components->info("Application \"{$name}\" registered.");
        $this->newLine();
        $this->line('A product of the family (Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter, Studio) — Single sign-on → Checkin, or its .env:');
        $this->newLine();
        $this->line($client->productEnvironment($plainSecret));
        $this->newLine();
        $this->line('Any other Laravel app, with andreapollastri/checkin-client:');
        $this->newLine();
        $this->line($client->packageEnvironment($plainSecret));
        $this->newLine();
        $this->components->warn('The secret is stored hashed and cannot be shown again.');

        if (($domains = $client->emailDomains()) !== []) {
            $this->components->info('Only addresses in these domains sign in: '.implode(', ', $domains).'.');
        }

        if ($client->access === ClientAccess::Assigned) {
            $this->components->info('Access is restricted: assign people to this application in the admin panel.');
        }

        return self::SUCCESS;
    }
}
