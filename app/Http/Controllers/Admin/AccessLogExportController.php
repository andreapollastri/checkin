<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccessEvent;
use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administration → Audit log, as CSV: the entries that match the filters of the page.
 */
class AccessLogExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $event = AccessEvent::tryFrom((string) $request->query('event'));
        $search = trim((string) $request->query('search'));
        $kind = (string) $request->query('kind');

        $query = AccessLog::query()
            ->with(['user:id,name,email', 'actor:id,name,email', 'client:id,name'])
            ->when($event, fn (Builder $query, AccessEvent $event) => $query->where('event', $event->value))
            ->when($kind === 'admin', fn (Builder $query) => $query->whereIn('event', array_map(fn (AccessEvent $event): string => $event->value, AccessEvent::administrative())))
            ->when($kind === 'access', fn (Builder $query) => $query->whereNotIn('event', array_map(fn (AccessEvent $event): string => $event->value, AccessEvent::administrative())))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('email', 'like', '%'.$search.'%')
                ->orWhere('ip_address', 'like', '%'.$search.'%')));

        AccessLog::action(AccessEvent::Exported, context: array_filter(['event' => $event?->value, 'kind' => $kind ?: null, 'search' => $search ?: null]));

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['time (UTC)', 'event', 'person', 'by', 'application', 'ip', 'user_agent', 'details'], escape: '');

            $query->lazyByIdDesc(500)->each(function (AccessLog $entry) use ($out): void {
                fputcsv($out, array_map(self::cell(...), [
                    $entry->created_at->toIso8601String(),
                    $entry->event->value,
                    $entry->user->email ?? $entry->email,
                    $entry->actor?->email,
                    $entry->client?->name,
                    $entry->ip_address,
                    $entry->user_agent,
                    $entry->context === null ? '' : json_encode($entry->context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]), escape: '');
            });

            fclose($out);
        }, 'audit-log-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * A browser's name and a typed e-mail address are written by whoever tried to sign in. A cell
     * that starts with = + - @ (or a tab, a return) is a formula to a spreadsheet: it is made text.
     */
    private static function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'".$value : $value;
    }
}
