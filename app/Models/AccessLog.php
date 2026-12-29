<?php

namespace App\Models;

use App\Audit\AuditChain;
use App\Enums\AccessEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * One entry of the audit log: a sign-in, a failed attempt, a passkey added, a token issued, or
 * something an administrator did to a person or an application.
 *
 * GDPR: entries are deleted after `checkin.audit.retention_days`, addresses can be shortened
 * (`checkin.audit.mask_ip`), secrets never reach the context, and a deleted account leaves a
 * pseudonym behind (see forget()).
 *
 * Tamper-evident: an entry carries a keyed digest of its content and, once sealed, the link to the
 * entry before it (App\Audit\AuditChain; `php artisan checkin:audit`). It can also be handed to a
 * log channel as it is written (`checkin.audit.channel`), for a collector outside this server.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $actor_id
 * @property string|null $client_id
 * @property AccessEvent $event
 * @property string|null $email
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $context
 * @property string|null $digest an HMAC of the content of the entry
 * @property string|null $chain the seal that links the entry to the one before
 * @property Carbon|null $redacted_at when the person became a pseudonym (the content no longer matches the digest, on purpose)
 * @property Carbon|null $reported_at
 * @property Carbon $created_at
 */
class AccessLog extends Model
{
    use MassPrunable {
        pruneAll as protected pruneSealedEntries;
    }

    public const UPDATED_AT = null;

    /** Keys never written to the context, at any depth. */
    private const SECRETS = ['password', 'secret', 'client_secret', 'token', 'code', 'recovery_code', 'two_factor_secret', 'credential'];

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => AccessEvent::class,
            'context' => 'array',
            'created_at' => 'datetime',
            'reported_at' => 'datetime',
            'redacted_at' => 'datetime',
        ];
    }

    /**
     * The person the entry is about.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The administrator who did it, for the entries about administration.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function record(AccessEvent $event, ?User $user = null, ?Client $client = null, array $context = [], ?string $email = null, ?Request $request = null, ?User $actor = null): self
    {
        $request ??= request();
        $context = self::scrub($context);

        $entry = new self([
            'user_id' => $user?->getKey(),
            'actor_id' => $actor?->getKey(),
            'client_id' => $client?->getKey(),
            'event' => $event,
            // What somebody typed, and the name a browser gives itself, are theirs to choose: made valid
            // text before they are kept (a database may refuse anything else, and the sign-in with it).
            'email' => $email !== null ? mb_substr(mb_scrub($email), 0, 255) : $user?->email,
            'ip_address' => self::address($request->ip()),
            'user_agent' => config('checkin.audit.store_user_agent', true) && is_string($agent = $request->userAgent()) && $agent !== '' ? mb_substr(mb_scrub($agent), 0, 512) : null,
            'context' => $context === [] ? null : $context,
            // To the second: it is what the database keeps, and what the digest is made of.
            'created_at' => now()->startOfSecond(),
        ]);

        $entry->digest = AuditChain::digest($entry);
        $entry->save();

        $entry->forward();

        return $entry;
    }

    /**
     * Hands the entry to the log channel of `checkin.audit.channel`, as one line of JSON: a file of
     * its own, syslog, or whatever takes it to a collector. Never in the way of what was being done.
     */
    private function forward(): void
    {
        $channel = config('checkin.audit.channel');

        if (! is_string($channel) || $channel === '') {
            return;
        }

        rescue(fn () => Log::channel($channel)->info('audit', [
            'id' => $this->id,
            'at' => $this->created_at->toIso8601String(),
            'event' => $this->event->value,
            'user_id' => $this->user_id,
            'actor_id' => $this->actor_id,
            'client_id' => $this->client_id,
            'email' => $this->email,
            'ip' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'context' => $this->context,
            'digest' => $this->digest,
        ]));
    }

    /**
     * Something an administrator did: the person signed in is the actor.
     *
     * @param  array<string, mixed>  $context
     */
    public static function action(AccessEvent $event, ?User $user = null, ?Client $client = null, array $context = []): ?self
    {
        try {
            $actor = auth()->user();

            return self::record($event, $user, $client, $context, actor: $actor instanceof User ? $actor : null);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The address as it is kept: whole, or shortened to its network (IPv4 /24, IPv6 /48).
     */
    public static function address(?string $ip): ?string
    {
        if ($ip === null || ! config('checkin.audit.mask_ip', false)) {
            return $ip;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && ($packed = inet_pton($ip)) !== false) {
            return (string) inet_ntop(substr($packed, 0, 6).str_repeat("\0", 10));
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public static function scrub(array $context): array
    {
        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), self::SECRETS, true)) {
                unset($context[$key]);
            } elseif (is_array($value)) {
                $context[$key] = self::scrub($value);
            }
        }

        return $context;
    }

    /**
     * GDPR, art. 17: what a deleted account did stays, who it was does not. Its entries and the
     * failed attempts typed with its address keep a pseudonym, without address and browser.
     */
    public static function forget(User $user): string
    {
        $alias = self::alias($user);

        self::query()
            ->where(fn (Builder $query) => $query->where('user_id', $user->getKey())->orWhere('email', $user->email))
            // Redacted on purpose: the digest no longer matches the content, the seal still holds.
            ->update(['user_id' => null, 'email' => $alias, 'ip_address' => null, 'user_agent' => null, 'context' => null, 'redacted_at' => now()]);

        return $alias;
    }

    /**
     * The pseudonym of a deleted account: stable, and meaningless without the application key.
     */
    public static function alias(User $user): string
    {
        return 'Deleted account #'.substr(hash_hmac('sha256', 'user|'.$user->getKey(), (string) config('app.key')), 0, 10);
    }

    /**
     * A signed link that lets the person say "this was not me" from the email about it.
     */
    public function reportUrl(): string
    {
        return URL::temporarySignedRoute('security.report', now()->addDays(7), ['log' => $this->getKey()]);
    }

    /**
     * Entries older than the retention period, deleted by `model:prune` every night.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(max(1, (int) config('checkin.audit.retention_days', 365))));
    }

    /**
     * Retention keeps the chain whole: everything is sealed first, and the seal of the newest
     * entry that leaves stays behind as the anchor of the ones that remain.
     */
    public function pruneAll(int $chunkSize = 1000): int
    {
        $chain = app(AuditChain::class);
        $chain->seal(PHP_INT_MAX);

        $last = $this->prunable()->whereNotNull('chain')->orderByDesc('id')->first(['id', 'chain']);

        if ($last !== null && is_string($last->chain)) {
            $chain->anchorBeforePruning($last->id, $last->chain);
        }

        return $this->pruneSealedEntries($chunkSize);
    }
}
