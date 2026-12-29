<?php

namespace App\Http\Middleware;

use App\Branding\Branding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checkin answers only at its own names, and writes every link with the one it was given.
 *
 * A request for any other host is refused before anything else runs: a forged Host header would
 * otherwise end up in the links of the emails — a password-reset link that leads to somebody
 * else's server. With a domain chosen in Administration → Branding, the pages move there; the
 * endpoints the applications call keep answering at the address of APP_URL too, so nothing breaks
 * between the change and the update of each application.
 */
class EnsureKnownHost
{
    /** What machines call, and what must answer wherever it is asked. */
    private const array EVERYWHERE = [
        'up', 'oauth/token', 'oauth/userinfo', 'oauth/jwks', '.well-known/*', 'branding/*', 'livewire*', 'flux/*',
    ];

    public function __construct(private readonly Branding $branding) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->branding->apply();

        // The health check is asked by address, from the load balancer.
        if ($request->is('up') || app()->environment('local')) {
            return $next($request);
        }

        $host = Branding::hostname($request->getHost());
        $hosts = $this->branding->hosts();

        if ($hosts !== [] && ! in_array($host, $hosts, true)) {
            return response('Bad Request', 400, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }

        $domain = $this->branding->domain();

        if ($domain !== null && $host !== $domain && $request->isMethodSafe() && ! $request->is(...self::EVERYWHERE)) {
            // Not a permanent redirect: browsers would remember it after the domain is changed back.
            return redirect()->away($this->branding->url().$request->getRequestUri(), 302);
        }

        return $next($request);
    }
}
