<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function __construct(private CurrentSchool $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->current->isPlatform(), 404);
        abort_unless($request->user()?->isPlatformAdmin(), 403);

        return $next($request);
    }
}
