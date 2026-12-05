<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When a second factor is required of this person (`checkin.security.require_second_factor`)
 * and they have none yet, every page — the applications included — leads to Settings →
 * Security until they add one: the authenticator app, a passkey or codes by email.
 */
class RequireSecondFactor
{
    /** What stays reachable meanwhile: the security page, what it uses, and the way out. */
    private const array ROUTES = [
        'security.edit', 'password.confirm', 'password.confirmation', 'password.confirm.store', 'logout',
        'two-factor.*', 'passkey.*', 'verification.*', 'social.*', 'well-known.passkeys', 'security.report*',
    ];

    private const array COMPONENTS = [
        'pages::settings.security', 'pages::settings.two-factor-setup-modal', 'pages::settings.two-factor.recovery-codes',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->mustSetUpSecondFactor() || $this->allowed($request)) {
            return $next($request);
        }

        if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
            abort(403, __('Add a second factor first: it is required for your account.'));
        }

        return redirect()->route('security.edit')->with('status', 'second-factor-required');
    }

    private function allowed(Request $request): bool
    {
        if ($request->routeIs(...self::ROUTES)) {
            return true;
        }

        if (! $request->routeIs('*livewire.update')) {
            return false;
        }

        $components = (array) $request->input('components', []);

        foreach ($components as $component) {
            $snapshot = is_array($component) && is_string($component['snapshot'] ?? null) ? json_decode($component['snapshot'], true) : null;

            if (! in_array($snapshot['memo']['name'] ?? null, self::COMPONENTS, true)) {
                return false;
            }
        }

        return $components !== [];
    }
}
