<?php

namespace Database\Factories;

use App\Enums\ClientAccess;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    /** The plain secret of every client built by this factory. */
    public const SECRET = 'factory-client-secret-0123456789abcdef';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'description' => fake()->sentence(),
            'launch_url' => 'https://app.test/auth/checkin/redirect',
            'secret' => self::SECRET,
            'provider' => 'users',
            'redirect_uris' => ['https://app.test/auth/checkin/callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
            'trusted' => true,
            'access' => ClientAccess::Everyone,
            'sort' => 100,
        ];
    }

    public function assignedOnly(): static
    {
        return $this->state(['access' => ClientAccess::Assigned]);
    }

    public function untrusted(): static
    {
        return $this->state(['trusted' => false]);
    }

    public function revoked(): static
    {
        return $this->state(['revoked' => true]);
    }
}
