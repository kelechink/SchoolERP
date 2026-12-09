<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('module:fees'). A school without the module sees a 404. */
class EnsureModuleEnabled
{
    public function __construct(private CurrentSchool $current) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->current->get()?->hasModule($module), 404);

        return $next($request);
    }
}
