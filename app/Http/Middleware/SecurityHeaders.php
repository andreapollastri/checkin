<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * The headers that tell the browser what a page of Checkin may and may not do.
 *
 *  - Nobody frames it: the consent screen and the sign-in form cannot be laid under another site's
 *    buttons (clickjacking).
 *  - Scripts run only from this installation, and inline ones only with the nonce of the response
 *    (Content-Security-Policy): markup that slipped into a page does not become code.
 *  - HTTPS is remembered (HSTS), types are not guessed, the referrer stays home, and pages with
 *    secrets on them — recovery codes, a client secret — are not kept by the browser.
 *
 * The policy has no 'unsafe-eval' and no 'unsafe-inline' for scripts: Livewire runs the build of
 * Alpine that reads the expressions of the templates without turning them into code
 * (config/livewire.php, `csp_safe`), and what the pages do is in resources/js/app.js. Turning that
 * option off brings 'unsafe-eval' back, and nothing else. It has no `form-action`: after a sign-in
 * the browser is redirected to the application, and browsers apply that directive to the whole
 * chain.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (bool) config('checkin.security.headers', true);
        $policy = $enabled && config('checkin.security.csp', true);

        if ($policy) {
            // Vite, Livewire and Flux put it on every script and style tag they write.
            Vite::useCspNonce();
        }

        $response = $next($request);

        if (! $enabled) {
            return $response;
        }

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $headers->set('Permissions-Policy', 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=(), publickey-credentials-get=(self), publickey-credentials-create=(self)');

        if (! $headers->has('Cross-Origin-Resource-Policy')) {
            $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        }

        if ($request->isSecure() && ($age = (int) config('checkin.security.hsts_max_age', 31536000)) > 0) {
            $headers->set('Strict-Transport-Security', 'max-age='.$age.'; includeSubDomains');
        }

        $html = str_contains((string) $headers->get('Content-Type', ''), 'text/html');

        // What a page shows may be a secret: not in the back/forward cache, not on the disk.
        if ($html && ! $headers->hasCacheControlDirective('public')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        if ($policy && ! $headers->has('Content-Security-Policy') && ! $this->isDebugPage($response)) {
            $headers->set('Content-Security-Policy', $html ? $this->policy($request) : "default-src 'none'; frame-ancestors 'none'");
        }

        // PHP's own signature, when the server lets it through.
        if (function_exists('header_remove') && ! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    private function policy(Request $request): string
    {
        $nonce = Vite::cspNonce();
        $dev = $this->devServer();

        $directives = [
            'default-src' => ["'self'"],
            // 'unsafe-eval' only for the build of Alpine that needs it: see config/livewire.php.
            'script-src' => ["'self'", $nonce ? "'nonce-{$nonce}'" : null, config('livewire.csp_safe', true) ? null : "'unsafe-eval'", ...$dev],
            'style-src' => ["'self'", "'unsafe-inline'", ...$dev],
            'img-src' => ["'self'", 'data:', 'blob:', ...$dev],
            'font-src' => ["'self'", 'data:', ...$dev],
            'connect-src' => ["'self'", ...$dev, ...array_map(fn (string $url): string => preg_replace('/^http/', 'ws', $url) ?? $url, $dev)],
            'media-src' => ["'self'"],
            'manifest-src' => ["'self'"],
            'worker-src' => ["'self'", 'blob:'],
            'frame-src' => ["'none'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        $policy = implode('; ', array_map(
            fn (string $name, array $sources): string => $name.' '.implode(' ', array_filter($sources)),
            array_keys($directives),
            $directives,
        ));

        return $request->isSecure() ? $policy.'; upgrade-insecure-requests' : $policy;
    }

    /**
     * The Vite development server, while `npm run dev` is running: its scripts, styles and socket.
     *
     * @return list<string>
     */
    private function devServer(): array
    {
        if (! app()->environment('local') || ! Vite::isRunningHot()) {
            return [];
        }

        $url = rtrim(trim((string) @file_get_contents(Vite::hotFile())), '/');

        return $url === '' ? [] : [$url];
    }

    /**
     * Laravel's own error page of a debug installation writes scripts without the nonce.
     */
    private function isDebugPage(Response $response): bool
    {
        return config('app.debug') && property_exists($response, 'exception') && $response->exception !== null;
    }
}
