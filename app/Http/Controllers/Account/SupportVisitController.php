<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Security\SupportAccess;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The school end of a support visit: arrive, end, and the owner's on/off switch. */
class SupportVisitController extends Controller
{
    public function __construct(private SupportAccess $access, private CurrentSchool $current) {}

    public function enter(Request $request, string $token): RedirectResponse
    {
        $visit = $this->access->redeem($token);
        abort_if($visit === null || ! $this->access->allowed($this->current->get()), 403, 'This support link has expired. Start the visit again from the back office.');
        $user = $visit->asUser()->where('is_active', true)->where('school_id', $this->current->id())->firstOrFail();

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(SupportAccess::SESSION_KEY, $visit->id);

        return redirect()->route('dashboard');
    }

    public function end(Request $request): RedirectResponse
    {
        if ($visit = $request->attributes->get('support_visit')) {
            $this->access->end($visit, 'ended');
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return redirect()->away($request->getScheme().'://'.config('figureedu.admin_subdomain').'.'.config('figureedu.domain').$port.'/schools');
    }

    public function setting(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('school.settings'), 403);
        $on = $request->boolean('support_access');
        $this->current->get()->putSettings(['support_access' => $on]);
        activity()->causedBy($request->user())->event('support_access')->log($on ? 'Allowed Figuraid support visits' : 'Turned off Figuraid support visits');

        return redirect()->route('security.show')->with('status', $on ? 'Support can open read-only visits; you are emailed each time.' : 'Support visits are off.');
    }
}
