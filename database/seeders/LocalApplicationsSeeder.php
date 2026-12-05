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
     * @return array<string, array{name: string, description: string, url: string, secret: string}>
     */
    public static function applications(): array
    {
        return [
            'studio' => [
                'name' => 'Studio',
                'description' => 'Projects, workspaces and agents.',
                'url' => 'https://studio.test',
                'secret' => 'local-studio-secret-0123456789abcdef01',
            ],
            'hackly' => [
                'name' => 'Hackly',
                'description' => 'Security scanning of targets and repositories.',
                'url' => 'https://hackly.test',
                'secret' => 'local-hackly-secret-0123456789abcdef01',
            ],
            'boogle' => [
                'name' => 'Boogle',
                'description' => 'Exception tracking for Laravel applications.',
                'url' => 'https://boogle.test',
                'secret' => 'local-boogle-secret-0123456789abcdef01',
            ],
            'indiestats' => [
                'name' => 'IndieStats',
                'description' => 'Privacy-friendly web analytics.',
                'url' => 'https://indiestats.test',
                'secret' => 'local-indiestats-secret-0123456789abcd',
            ],
            'newsletter' => [
                'name' => 'Newsletter',
                'description' => 'Campaigns, lists and automations.',
                'url' => 'https://newsletter.test',
                'secret' => 'local-newsletter-secret-0123456789abcd',
            ],
            'johnny' => [
                'name' => 'Johnny',
                'description' => 'S3 storage with a panel.',
                'url' => 'https://johnny.test',
                'secret' => 'local-johnny-secret-0123456789abcdef01',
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
                'launch_url' => $app['url'].'/auth/checkin/redirect',
                'provider' => 'users',
                'redirect_uris' => self::callbackUris($app['url']),
                'grant_types' => ['authorization_code', 'refresh_token'],
                'revoked' => false,
                'trusted' => true,
                'access' => ClientAccess::Assigned,
                'sort' => 10,
                // The `roles` claim: every product of the family maps "admin" onto its administrators.
                'default_roles' => ['member'],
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

            $this->command->line('  '.$app['name'].': SSO_OIDC_CLIENT_ID='.$client->getKey().'  SSO_OIDC_CLIENT_SECRET='.$app['secret']);
        }
    }
}
