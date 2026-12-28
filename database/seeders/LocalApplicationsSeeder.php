<?php

namespace Database\Seeders;

use App\Enums\ClientAccess;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Seeder;
use Ramsey\Uuid\Uuid;

/**
 * The applications served by Herd on this machine, registered with fixed
 * secrets so every project's .env can be filled in once.
 *
 * Never run in production: use `php artisan checkin:client` there.
 */
class LocalApplicationsSeeder extends Seeder
{
    /**
     * The roles each product understands: the default for everyone without roles of their own, and the
     * SSO_OIDC_ROLE_MAP that turns Checkin's values into the product's roles (Hackly has none).
     *
     * @return array<string, array{name: string, description: string, url: string, secret: string, default_roles: list<string>, role_map: string|null}>
     */
    public static function applications(): array
    {
        return [
            'studio' => [
                'name' => 'Studio',
                'description' => 'Projects, workspaces and agents.',
                'url' => 'https://studio.test',
                'secret' => 'local-studio-secret-0123456789abcdef01',
                'default_roles' => ['dev'],
                'role_map' => 'admin=admin,pm=pm,dev=dev,client=client',
            ],
            'hackly' => [
                'name' => 'Hackly',
                'description' => 'Security scanning of targets and repositories.',
                'url' => 'https://hackly.test',
                'secret' => 'local-hackly-secret-0123456789abcdef01',
                'default_roles' => [],
                'role_map' => null,
            ],
            'boogle' => [
                'name' => 'Boogle',
                'description' => 'Exception tracking for Laravel applications.',
                'url' => 'https://boogle.test',
                'secret' => 'local-boogle-secret-0123456789abcdef01',
                'default_roles' => ['member'],
                'role_map' => 'admin=admin,member=member',
            ],
            'indiestats' => [
                'name' => 'IndieStats',
                'description' => 'Privacy-friendly web analytics.',
                'url' => 'https://indiestats.test',
                'secret' => 'local-indiestats-secret-0123456789abcd',
                'default_roles' => ['base'],
                'role_map' => 'admin=admin,base=base',
            ],
            'newsletter' => [
                'name' => 'Newsletter',
                'description' => 'Campaigns, lists and automations.',
                'url' => 'https://newsletter.test',
                'secret' => 'local-newsletter-secret-0123456789abcd',
                'default_roles' => ['editor'],
                'role_map' => 'admin=Administrator,manager=Manager,editor=Editor,analyst=Analyst',
            ],
            'johnny' => [
                'name' => 'Johnny',
                'description' => 'S3 storage with a panel.',
                'url' => 'https://johnny.test',
                'secret' => 'local-johnny-secret-0123456789abcdef01',
                'default_roles' => ['user'],
                'role_map' => 'admin=admin,user=user',
            ],
            'hub' => [
                'name' => 'Hub',
                'description' => 'Git, pipelines and packages.',
                'url' => 'https://hub.test',
                'secret' => 'local-hub-secret-0123456789abcdef01234',
                'default_roles' => ['member'],
                'role_map' => 'admin=admin,member=member',
            ],
        ];
    }

    /**
     * The Herd URL of the app plus the usual `artisan serve` / Vite origins, with the callback of
     * the products' built-in single sign-on (a provider named "checkin") and of the checkin-client package.
     *
     * @return list<string>
     */
    public static function callbackUris(string $herdUrl): array
    {
        $origins = [
            $herdUrl,
            str_replace('https://', 'http://', $herdUrl),
            'http://localhost',
            'http://localhost:8000',
            'http://127.0.0.1:8000',
            'http://127.0.0.1:8765',
        ];

        return array_merge(...array_map(fn (string $origin): array => [
            $origin.'/auth/sso/checkin/callback',
            $origin.'/auth/checkin/callback',
        ], array_values(array_unique($origins))));
    }

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $admin = User::query()->where('role', 'admin')->first();

        foreach (self::applications() as $slug => $app) {
            $client = Client::query()->where('slug', $slug)->first() ?? new Client;

            $client->forceFill([
                'name' => $app['name'],
                'slug' => $slug,
                'description' => $app['description'],
                // The products start their single sign-on at /auth/sso/{provider}: one click from the launcher.
                'launch_url' => $app['url'].'/auth/sso/checkin',
                'provider' => 'users',
                'redirect_uris' => self::callbackUris($app['url']),
                'grant_types' => ['authorization_code', 'refresh_token'],
                'revoked' => false,
                'trusted' => true,
                'access' => ClientAccess::Assigned,
                'sort' => 10,
                // The `roles` claim: "admin" for the administrator below, the product's default role for everyone else.
                'default_roles' => $app['default_roles'],
            ]);

            if (! $client->exists) {
                // A fixed id makes the local .env files reproducible (UUID v5 of the slug).
                $client->id = Uuid::uuid5(Uuid::NAMESPACE_DNS, 'checkin.local/'.$slug)->toString();
                $client->forceFill(['secret' => $app['secret']]);
            }

            $client->save();

            if ($admin !== null) {
                $client->users()->syncWithoutDetaching([$admin->getKey() => ['roles' => json_encode(['admin'])]]);
            }

            $this->command->line('# '.$app['name']);
            $this->command->line($client->productEnvironment($app['secret']));
            $this->command->line(($app['role_map'] !== null ? 'SSO_OIDC_ROLE_MAP="'.$app['role_map'].'"' : '# no roles: whoever signs in administers it')."\n");
        }
    }
}
