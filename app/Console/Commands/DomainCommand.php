<?php

namespace App\Console\Commands;

use App\Branding\Branding;
use App\Branding\DomainCheck;
use App\Enums\AccessEvent;
use App\Models\AccessLog;
use Illuminate\Console\Command;

class DomainCommand extends Command
{
    protected $signature = 'checkin:domain
        {domain? : The domain to answer at, like login.example.com (nothing: show the current one)}
        {--reset : Go back to the host of APP_URL}
        {--force : Use the domain without asking for this installation there first}';

    protected $description = 'Show or change the domain of this installation (Administration → Branding), from the server';

    public function handle(Branding $branding, DomainCheck $check): int
    {
        $branding->apply();

        if ($this->option('reset')) {
            $from = $branding->host();
            $check->activate(null);
            AccessLog::record(AccessEvent::DomainChanged, context: ['from' => $from, 'to' => $branding->host(), 'by' => 'console']);

            $this->components->info('Back to '.$branding->url().'. Update the applications that were given the other address.');

            return self::SUCCESS;
        }

        $domain = $this->argument('domain');

        if (! is_string($domain) || $domain === '') {
            $this->components->twoColumnDetail('Address', $branding->url());
            $this->components->twoColumnDetail('Configured (APP_URL)', $branding->configuredUrl());
            $this->components->twoColumnDetail('Answers at', implode(', ', $branding->hosts()));

            return self::SUCCESS;
        }

        $host = Branding::hostname($domain);

        if ($host === null || ! str_contains($host, '.')) {
            $this->components->error('Write the domain alone, like login.example.com: no https://, no path, no port.');

            return self::INVALID;
        }

        if (! $this->option('force') && ($problem = $check->verify($host)) !== null) {
            $this->components->error($problem);
            $this->line('  When this server cannot reach its own public name (a firewall, a split DNS) and you have checked it yourself: --force.');

            return self::FAILURE;
        }

        $from = $branding->host();
        $check->activate($host);
        AccessLog::record(AccessEvent::DomainChanged, context: ['from' => $from, 'to' => $branding->host(), 'by' => 'console', 'verified' => ! $this->option('force')]);

        $this->components->info('This installation now answers as '.$branding->url().'.');
        $this->components->warn('Update the issuer in every application ('.$branding->url().'), and expect people to add their passkeys again: they are bound to the address.');

        return self::SUCCESS;
    }
}
