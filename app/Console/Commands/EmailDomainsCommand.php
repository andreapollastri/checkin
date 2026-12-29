<?php

namespace App\Console\Commands;

use App\Access\EmailDomains;
use App\Access\PortalDomains;
use Illuminate\Console\Command;

class EmailDomainsCommand extends Command
{
    protected $signature = 'checkin:email-domains
        {domains?* : The domains to admit, like example.com or *.example.com (nothing: show the list)}
        {--clear : Admit every address again}
        {--force : Store the list even if it leaves administrators outside}';

    protected $description = 'Show or change the e-mail domains that may have an account (Administration → Branding), from the server';

    public function handle(PortalDomains $portal): int
    {
        $typed = array_values(array_filter((array) $this->argument('domains'), is_string(...)));

        if ($this->option('clear')) {
            $portal->store([], console: true);
            $this->components->info('Every address may have an account again.');

            return self::SUCCESS;
        }

        if ($typed === []) {
            $current = $portal->current();
            $this->components->twoColumnDetail('Allowed e-mail domains', $current === [] ? 'any' : implode(', ', $current));

            if ($current !== []) {
                $this->components->twoColumnDetail('Accounts outside (cannot sign in)', (string) $portal->outside($current)->count());
            }

            return self::SUCCESS;
        }

        if (($rejected = EmailDomains::rejected($typed)) !== []) {
            $this->components->error('Not a domain: '.implode(', ', $rejected).'. Write example.com, or *.example.com for its subdomains.');

            return self::INVALID;
        }

        $domains = EmailDomains::parse($typed);

        if (count($domains) > EmailDomains::MAX) {
            $this->components->error('At most '.EmailDomains::MAX.' domains.');

            return self::INVALID;
        }

        $administrators = $portal->administratorsOutside($domains);

        if ($administrators->isNotEmpty() && ! $this->option('force')) {
            $this->components->error('These administrators could not sign in any more: '.$administrators->implode(', ').'.');
            $this->line('  Add their domain, change their role first, or — if that is what you want — repeat with --force.');

            return self::FAILURE;
        }

        $outside = $portal->store($domains, console: true);

        $this->components->info('Accounts are kept to: '.implode(', ', $domains).'.');

        if ($outside > 0) {
            $this->components->warn($outside.' '.($outside === 1 ? 'account has' : 'accounts have').' an address outside the list: signed out everywhere, and unable to sign in until the list admits them or their address changes.');
        }

        return self::SUCCESS;
    }
}
