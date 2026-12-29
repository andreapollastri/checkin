<?php

namespace App\Audit;

use App\Models\AccessLog;
use App\Settings\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * What makes the audit log tamper-evident.
 *
 * Every entry is written with a **digest**: an HMAC of its own content, with a key derived from
 * the application key. Somebody who can write to the database — and nothing else — cannot change
 * an entry, or add one, without the digest giving it away.
 *
 * Entries are then **sealed** in order (the scheduler, every minute): each one receives the HMAC
 * of the seal before it, its id and its digest. An entry that disappears breaks the chain at the
 * next one. Entries that leave by retention keep the chain whole through an anchor: the seal of
 * the last one deleted.
 *
 * The right to erasure (GDPR, art. 17) rewrites an entry on purpose — the person becomes a
 * pseudonym. Such an entry is marked redacted: its digest and its seal stay, so the chain around
 * it still holds, and the check counts it instead of calling it altered.
 *
 * What it cannot prove: that the newest entries were not cut off, or that somebody holding both
 * the database and the application key did not rebuild everything. That is what handing each
 * entry to a collector outside this server is for (CHECKIN_AUDIT_LOG_CHANNEL).
 */
final class AuditChain
{
    private const string ANCHOR = 'audit.anchor';

    private const string ADOPTED = 'audit.adopted_through';

    public function __construct(private readonly Settings $settings) {}

    /**
     * The digest of an entry as it is now.
     */
    public static function digest(AccessLog $entry): string
    {
        return hash_hmac('sha256', self::canonical($entry), self::key());
    }

    /**
     * Seals the entries that are not sealed yet, oldest first. Returns how many.
     */
    public function seal(int $limit = 5000): int
    {
        $lock = Cache::lock('checkin:audit-seal', 120);

        if (! $lock->get()) {
            return 0;
        }

        try {
            $sealed = 0;
            $previous = $this->lastSealBefore(null);

            // Entries written before the log had digests (an upgrade) are taken as they are, once.
            $adoptThrough = $this->settings->get(self::ADOPTED);

            if (! is_int($adoptThrough)) {
                $adoptThrough = (int) AccessLog::query()->whereNull('digest')->max('id');
                $this->settings->put([self::ADOPTED => $adoptThrough]);
            }

            AccessLog::query()->whereNull('chain')->orderBy('id')->limit($limit)->get()->each(function (AccessLog $entry) use (&$previous, &$sealed, $adoptThrough): void {
                $digest = $entry->digest;

                if ($digest === null && $entry->id <= $adoptThrough) {
                    $digest = self::digest($entry);
                }

                $previous = self::link($previous, $entry->id, (string) $digest);

                AccessLog::query()->whereKey($entry->id)->whereNull('chain')->update(['digest' => $digest, 'chain' => $previous]);
                $sealed++;
            });

            return $sealed;
        } finally {
            $lock->release();
        }
    }

    /**
     * Reads the whole log and says what does not add up.
     *
     * @return array{entries: int, sealed: int, pending: int, redacted: int, unsigned: list<int>, altered: list<int>, broken: list<int>}
     */
    public function verify(): array
    {
        $report = ['entries' => 0, 'sealed' => 0, 'pending' => 0, 'redacted' => 0, 'unsigned' => [], 'altered' => [], 'broken' => []];
        $previous = null;

        AccessLog::query()->orderBy('id')->lazyById(1000)->each(function (AccessLog $entry) use (&$report, &$previous): void {
            $report['entries']++;
            $previous ??= $this->anchorBefore($entry->id);

            if ($entry->redacted_at !== null) {
                $report['redacted']++;
            } elseif ($entry->digest === null) {
                $report['unsigned'][] = $entry->id;
            } elseif (! hash_equals($entry->digest, self::digest($entry))) {
                $report['altered'][] = $entry->id;
            }

            if ($entry->chain === null) {
                $report['pending']++;

                return;
            }

            $report['sealed']++;

            if (! hash_equals($entry->chain, self::link($previous, $entry->id, (string) $entry->digest))) {
                $report['broken'][] = $entry->id;
            }

            $previous = $entry->chain;
        });

        return $report;
    }

    /**
     * Before entries leave by retention: the seal of the newest of them stays, so the chain of the
     * ones that remain can still be checked from its first link.
     */
    public function anchorBeforePruning(int $lastPrunedId, string $chain): void
    {
        $this->settings->put([self::ANCHOR => ['id' => $lastPrunedId, 'chain' => $chain]]);
    }

    /**
     * The seal the entry after `$before` (or the next one to seal) is linked to.
     */
    private function lastSealBefore(?int $before): string
    {
        $seal = AccessLog::query()
            ->whereNotNull('chain')
            ->when($before !== null, fn ($query) => $query->where('id', '<', $before))
            ->orderByDesc('id')
            ->value('chain');

        return is_string($seal) ? $seal : $this->anchor();
    }

    /**
     * The seal the first entry still in the log was linked to: the anchor, when older ones were pruned.
     */
    private function anchorBefore(int $id): string
    {
        $anchor = $this->settings->get(self::ANCHOR);

        return is_array($anchor) && is_int($anchor['id'] ?? null) && $anchor['id'] < $id && is_string($anchor['chain'] ?? null) ? $anchor['chain'] : '';
    }

    private function anchor(): string
    {
        $anchor = $this->settings->get(self::ANCHOR);

        return is_array($anchor) && is_string($anchor['chain'] ?? null) ? $anchor['chain'] : '';
    }

    private static function link(string $previous, int $id, string $digest): string
    {
        return hash_hmac('sha256', $previous.'|'.$id.'|'.$digest, self::key());
    }

    /**
     * A key of its own, derived from the application key: what it signs cannot be passed off as
     * anything else the application key signs.
     */
    private static function key(): string
    {
        return hash_hmac('sha256', 'checkin-audit-log', (string) config('app.key'), true);
    }

    /**
     * The content of an entry, written the same way whatever the database did to it on the way
     * (the order of the keys of a JSON column, a number that came back as text).
     */
    private static function canonical(AccessLog $entry): string
    {
        $context = $entry->context;

        return (string) json_encode([
            'user' => $entry->user_id === null ? null : (int) $entry->user_id,
            'actor' => $entry->actor_id === null ? null : (int) $entry->actor_id,
            'client' => $entry->client_id === null ? null : (string) $entry->client_id,
            'event' => $entry->event->value,
            'email' => $entry->email,
            'ip' => $entry->ip_address,
            'agent' => $entry->user_agent,
            'context' => is_array($context) ? self::sorted($context) : null,
            'at' => $entry->created_at->getTimestamp(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sorted(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(fn (mixed $item): mixed => is_array($item) ? self::sorted($item) : $item, $value);
    }
}
