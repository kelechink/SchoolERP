<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sign-in pages exist only on a school host or the back office host. */
class EnsureAppHost
{
    public function __construct(private CurrentSchool $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->current->check() || $this->current->isPlatform(), 404);

        return $next($request);
    }
}
