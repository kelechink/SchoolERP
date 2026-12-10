<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // One random nonce per response: @vite, Livewire and our inline <script nonce> tags use it.
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=(), payment=()');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // The Vite dev server serves scripts from another origin, so the
        // policy is only sent outside local development. Inline scripts need
        // the nonce and inline event handlers are refused (use the data-*
        // helpers in resources/js/app.js). Alpine (bundled by Livewire)
        // still needs 'unsafe-eval' for its x-* expressions.
        if (! app()->environment('local')) {
            $domain = config('figureedu.domain');
            $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();
            $headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'",
                "script-src-attr 'none'",
                "style-src 'self' 'unsafe-inline'",
                "font-src 'self'",
                "img-src 'self' data: blob: https://tile.openstreetmap.org",
                "connect-src 'self'",
                "frame-ancestors 'self'",
                // Forms may land on another campus or the back office (one-time hop links) and on Paystack checkout.
                "form-action 'self' {$request->getScheme()}://*.{$domain}{$port} https://checkout.paystack.com",
                "base-uri 'self'",
                "object-src 'none'",
            ]));
        }

        return $response;
    }
}
