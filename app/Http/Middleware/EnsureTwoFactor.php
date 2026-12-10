<?php

namespace App\Http\Middleware;

use App\Services\Security\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** People whose role requires two-step sign-in must turn it on before doing anything else. */
class EnsureTwoFactor
{
    private const ALLOWED = ['security.*', 'logout', 'two-factor.*', 'support-access.end'];

    public function __construct(private TwoFactor $twoFactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs(...self::ALLOWED) || $request->session()->has('support_session')
            || $this->twoFactor->enabled($user) || ! $this->twoFactor->required($user)) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Turn on two-step sign-in first.');

        return redirect()->route('security.show')->with('status', 'Your role needs two-step sign-in. Turn it on below to carry on.');
    }
}
