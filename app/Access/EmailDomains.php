<?php

namespace App\Access;

use App\Settings\Settings;

/**
 * Lists of e-mail domains that say who may come in.
 *
 * There are two, and they add up: the one of the installation (Administration → Branding) says who
 * may have an account at all — an address outside it cannot be registered, invited or chosen, and
 * an account that has one cannot sign in —; the one of an application says who, among those, may
 * sign in to it, on top of its "everyone" or "assigned people".
 *
 * An entry is a domain, `example.com`, which is that domain and no other, or `*.example.com`, which
 * is every name under it and not the domain itself. An empty list admits every address.
 */
final class EmailDomains
{
    /** Where the list of the installation is kept (App\Settings\Settings). */
    public const SETTING = 'access.email_domains';

    /** More than this is not a policy any more: it is a list of customers. */
    public const MAX = 100;

    /**
     * The entries of a list as they are stored: lower case, punycode, once each.
     *
     * @param  string|array<mixed>|null  $input  text with one entry per line or comma, or a list
     * @return list<string>
     */
    public static function parse(string|array|null $input): array
    {
        $entries = array_map(self::normalize(...), self::split($input));

        return array_values(array_unique(array_filter($entries, is_string(...))));
    }

    /**
     * What was written and is not a domain, as it was written.
     *
     * @param  string|array<mixed>|null  $input
     * @return list<string>
     */
    public static function rejected(string|array|null $input): array
    {
        return array_values(array_filter(self::split($input), fn (string $entry): bool => self::normalize($entry) === null));
    }

    /**
     * `Example.COM`, `@example.com` and `*.Example.com` as they are compared; null for anything
     * that is not a domain name with at least one dot.
     */
    public static function normalize(string $entry): ?string
    {
        $entry = strtolower(trim($entry));
        $entry = str_starts_with($entry, '@') ? substr($entry, 1) : $entry;
        $wildcard = str_starts_with($entry, '*.');
        $name = self::ascii(rtrim($wildcard ? substr($entry, 2) : $entry, '.'));

        if ($name === null || strlen($name) > 253 || preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $name) !== 1) {
            return null;
        }

        return ($wildcard ? '*.' : '').$name;
    }

    /**
     * The domain of an address, as it is compared.
     */
    public static function of(?string $email): ?string
    {
        $at = strrpos((string) $email, '@');

        if ($at === false) {
            return null;
        }

        return self::ascii(rtrim(strtolower(trim(substr((string) $email, $at + 1))), '.'));
    }

    /**
     * Is the address in one of the domains? An empty list admits every address.
     *
     * @param  array<mixed>|null  $domains
     */
    public static function match(?array $domains, ?string $email): bool
    {
        $domains = array_filter($domains ?? [], is_string(...));

        if ($domains === []) {
            return true;
        }

        if (($domain = self::of($email)) === null || $domain === '') {
            return false;
        }

        foreach ($domains as $entry) {
            if (str_starts_with($entry, '*.') ? str_ends_with($domain, substr($entry, 1)) : $domain === $entry) {
                return true;
            }
        }

        return false;
    }

    /**
     * The domains whose addresses may have an account on this installation; none: every address.
     *
     * @return list<string>
     */
    public static function portal(): array
    {
        $stored = app(Settings::class)->get(self::SETTING);

        return is_array($stored) ? self::parse($stored) : [];
    }

    /**
     * May an address have an account on this installation?
     */
    public static function admits(?string $email): bool
    {
        return self::match(self::portal(), $email);
    }

    /**
     * A list as people read and write it.
     *
     * @param  array<mixed>|null  $domains
     */
    public static function text(?array $domains): string
    {
        return implode(', ', array_filter($domains ?? [], is_string(...)));
    }

    /**
     * @param  string|array<mixed>|null  $input
     * @return list<string>
     */
    private static function split(string|array|null $input): array
    {
        $entries = is_array($input) ? $input : (preg_split('/[\s,;]+/', (string) $input) ?: []);

        return array_values(array_filter(array_map(fn (mixed $entry): string => is_string($entry) ? trim($entry) : '', $entries), fn (string $entry): bool => $entry !== ''));
    }

    /** Names in other alphabets are compared the way the DNS writes them. */
    private static function ascii(string $name): ?string
    {
        if ($name === '' || preg_match('/^[\x21-\x7E]+$/', $name) === 1) {
            return $name === '' ? null : $name;
        }

        $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : false;

        return is_string($ascii) && $ascii !== '' ? strtolower($ascii) : null;
    }
}
