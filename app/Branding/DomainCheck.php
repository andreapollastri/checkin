<?php

namespace App\Branding;

use App\Settings\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Before a domain becomes the address of this installation, Checkin asks for itself there, over
 * HTTPS: a name that does not resolve here, has no valid certificate or belongs to another server
 * would otherwise put every link, the issuer and the sign-in page where nobody answers.
 *
 * The proof is a random token kept for the length of the check: the candidate must give back its
 * hash, which only this installation (this database) can compute. Nothing is signed with the
 * application key, so the endpoint cannot be used to have anything else signed.
 */
class DomainCheck
{
    /** Where the candidate is asked, and where this installation answers while a check runs. */
    public const string PATH = '.well-known/checkin-domain';

    /** How long a candidate stays trusted, at most. */
    public const int SECONDS = 120;

    public function __construct(private readonly Settings $settings, private readonly Branding $branding) {}

    /**
     * Null when this installation answered at the domain, or what to tell the administrator.
     */
    public function verify(string $domain): ?string
    {
        $token = Str::random(48);

        $this->settings->put([
            'brand.domain_pending' => $domain,
            'brand.domain_token' => $token,
            'brand.domain_pending_at' => now()->getTimestamp(),
        ]);

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->acceptJson()
                ->get('https://'.$domain.'/'.self::PATH);

            if (! $response->successful()) {
                return (string) __(':domain answered, but not as this installation (HTTP :status). Point its DNS and its web server here, then try again.', ['domain' => $domain, 'status' => $response->status()]);
            }

            $proof = $response->json('checkin');

            return is_string($proof) && hash_equals(self::proof($token), $proof)
                ? null
                : (string) __(':domain is served by something else. Point its DNS and its web server to this installation, then try again.', ['domain' => $domain]);
        } catch (Throwable) {
            return (string) __(':domain could not be reached over HTTPS from this server: check its DNS record and its certificate, then try again.', ['domain' => $domain]);
        } finally {
            $this->settings->put(['brand.domain_pending' => null, 'brand.domain_token' => null, 'brand.domain_pending_at' => null]);
        }
    }

    /**
     * What this installation answers while it is being checked, or null: there is nothing to prove.
     */
    public function answer(): ?string
    {
        $token = $this->settings->string('brand.domain_token');

        return $token !== null && $this->branding->pendingDomain() !== null ? self::proof($token) : null;
    }

    /**
     * Makes the domain the address of this installation; null goes back to APP_URL.
     */
    public function activate(?string $domain): void
    {
        $configured = Branding::hostname((string) parse_url($this->branding->configuredUrl(), PHP_URL_HOST));

        if ($domain === $configured) {
            $domain = null;
        }

        if ($domain === $this->branding->domain()) {
            return;
        }

        $this->settings->put([
            'brand.domain' => $domain,
            // Passkeys are bound to the address: those older than this no longer answer.
            'brand.domain_changed_at' => now()->toIso8601String(),
        ]);

        $this->branding->refresh();
    }

    private static function proof(string $token): string
    {
        return hash('sha256', 'checkin-domain|'.$token);
    }
}
