<?php

namespace App\Http\Middleware;

use App\Models\School;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every successful change made in the back office goes into the platform
 * audit log: who, which action, which school, and from where.
 */
class RecordPlatformAction
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() && $response->getStatusCode() < 400 && $request->user()) {
            $route = $request->route();
            $school = collect($route?->parameters() ?? [])->first(fn ($p) => $p instanceof School);
            $params = collect($route?->parameters() ?? [])->map(fn ($p) => is_object($p) && method_exists($p, 'getRouteKey') ? class_basename($p).' '.$p->getRouteKey() : (is_scalar($p) ? $p : null))->filter()->all();

            activity()->causedBy($request->user())->event('admin')
                ->tap(fn ($a) => $a->school_id = $school?->id)
                ->withProperties(['route' => $route?->getName(), 'method' => $request->method(), 'parameters' => $params,
                    'fields' => array_values(array_diff(array_keys($request->except(['_token', '_method'])), ['password', 'password_confirmation', 'access_token', 'app_secret']))])
                ->log(str($route?->getName() ?? $request->path())->after('admin.')->replace(['.', '-'], ' ')->ucfirst()->toString());
        }

        return $response;
    }
}
