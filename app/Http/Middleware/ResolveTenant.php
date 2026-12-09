<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\SchoolDomain;
use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out which school a request is for, from its host:
 *   admin.{platform}      -> Figuraid back office (no school)
 *   {platform}, www.      -> public platform site (no school)
 *   {slug}.{platform}     -> that school
 *   any other host        -> a custom domain in school_domains
 * Unknown hosts get a 404. Runs before route-model binding so that bound
 * models are already filtered to the school.
 */
class ResolveTenant
{
    public function __construct(private CurrentSchool $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        View::share('currentSchool', null);

        $host = strtolower($request->getHost());
        $platform = strtolower(config('figureedu.domain'));
        $adminHost = config('figureedu.admin_subdomain').'.'.$platform;

        if ($host === $adminHost) {
            $this->current->markPlatform();

            return $next($request);
        }

        if ($host === $platform || $host === 'www.'.$platform) {
            $this->current->forget();

            return $next($request);
        }

        $school = null;

        if (str_ends_with($host, '.'.$platform)) {
            $slug = substr($host, 0, -strlen('.'.$platform));

            if (! str_contains($slug, '.')) {
                $school = School::where('slug', $slug)->first();
            }
        } else {
            $school = SchoolDomain::where('domain', $host)->first()?->school;
        }

        abort_if($school === null, 404);

        $this->current->set($school);
        View::share('currentSchool', $school);

        return $next($request);
    }
}
