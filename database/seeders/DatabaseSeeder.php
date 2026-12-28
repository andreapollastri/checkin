<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * The first administrator comes from CHECKIN_ADMIN_* in .env; the local
     * products of the family (Studio, Hackly, Boogle, IndieStats, Newsletter, Johnny, Hub on *.test) from
     * LocalApplicationsSeeder, which only runs outside production.
     */
    public function run(): void
    {
        $email = config('checkin.admin.email');

        if ($email && ! User::query()->where('email', $email)->exists()) {
            $admin = User::query()->create([
                'name' => config('checkin.admin.name', 'Administrator'),
                'email' => $email,
                'password' => config('checkin.admin.password') ?: str()->random(32),
                'role' => UserRole::Admin,
            ]);
            $admin->forceFill(['email_verified_at' => now()])->save();

            $this->command->info("Administrator {$email} created.");
        }

        if (! app()->isProduction()) {
            $this->call(LocalApplicationsSeeder::class);
        }
    }
}
