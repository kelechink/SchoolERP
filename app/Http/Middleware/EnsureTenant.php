<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards school routes: there must be a current school, it must not be
 * suspended, and a school whose platform bill is overdue is read-only
 * (it can still be viewed, never deleted or changed).
 */
class EnsureTenant
{
    public function __construct(private CurrentSchool $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $school = $this->current->get();

        abort_if($school === null, 404);
        abort_if($school->status === 'suspended', 503, 'This school is temporarily unavailable.');

        if ($school->isReadOnly()
            && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! $request->routeIs('logout')) {
            abort(403, 'This school is in read-only mode until the platform invoice is paid.');
        }

        $user = $request->user();

        // Belt and braces: the user provider is already school-scoped.
        if ($user && (int) $user->school_id !== $school->id) {
            abort(404);
        }

        return $next($request);
    }
}
