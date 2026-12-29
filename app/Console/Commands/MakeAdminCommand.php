<?php

namespace App\Console\Commands;

use App\Access\EmailDomains;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class MakeAdminCommand extends Command
{
    protected $signature = 'checkin:admin
        {email? : The e-mail address of the administrator}
        {--name= : The name, when creating the account}
        {--password= : The password, when creating the account (prompted when missing)}';

    protected $description = 'Create an administrator, or promote an existing person to administrator';

    public function handle(): int
    {
        $email = $this->argument('email');
        $email = Str::lower(trim(is_string($email) && $email !== '' ? $email : text('E-mail address', required: true)));

        // An administrator who could not sign in is no administrator: say it before doing anything.
        if (! EmailDomains::admits($email)) {
            $this->components->error("{$email} is outside the e-mail domains that may have an account: ".implode(', ', EmailDomains::portal()).'.');
            $this->line('  Change the list first: php artisan checkin:email-domains.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            $user->forceFill(['role' => UserRole::Admin, 'suspended_at' => null])->save();

            $this->components->info("{$user->name} <{$email}> is now an administrator.");

            return self::SUCCESS;
        }

        $name = $this->option('name');
        $name = is_string($name) && $name !== '' ? $name : text('Name', required: true);

        $password = $this->option('password');
        $password = is_string($password) && $password !== '' ? $password : password('Password', required: true);

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['role' => UserRole::Admin, 'email_verified_at' => now()])->save();

        $this->components->info("Administrator {$name} <{$email}> created. Sign in at ".route('login').' and add a passkey or 2FA right away.');

        return self::SUCCESS;
    }
}
