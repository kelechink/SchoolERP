<?php

namespace App\Http\Middleware;

use App\Models\SupportSession;
use App\Services\Security\SupportAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** While support is viewing a school: nothing can be changed, and the visit ends on time. */
class GuardSupportSession
{
    private const ALLOWED = ['support-access.end', 'logout'];

    public function __construct(private SupportAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get(SupportAccess::SESSION_KEY);
        if ($id === null) {
            return $next($request);
        }

        $visit = SupportSession::find($id);
        if (! $visit || ! $visit->isLive() || (int) $visit->as_user_id !== (int) $request->user()?->id) {
            if ($visit) {
                $this->access->end($visit, 'expired');
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'The support visit has ended.');
        }

        if ($request->routeIs('logout')) {
            $this->access->end($visit, 'ended');
        } elseif (! $request->isMethodSafe() && ! $request->routeIs(...self::ALLOWED)) {
            abort(403, 'Support visits are read-only. Nothing was changed.');
        }

        $request->attributes->set('support_visit', $visit);

        return $next($request);
    }
}
