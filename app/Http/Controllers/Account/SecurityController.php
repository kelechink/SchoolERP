<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\SupportSession;
use App\Models\User;
use App\Services\Security\Devices;
use App\Services\Security\TwoFactor;
use App\Support\SchoolRoles;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The signed-in person's own security: two-step sign-in, recovery codes, devices. */
class SecurityController extends Controller
{
    public function __construct(private TwoFactor $twoFactor, private Devices $devices) {}

    public function show(Request $request, CurrentSchool $current): View
    {
        $user = $request->user();
        $settingUp = ! $this->twoFactor->enabled($user) && $user->two_factor_secret;
        $school = $current->get();

        return view('account.security', [
            'user' => $user,
            'enabled' => $this->twoFactor->enabled($user),
            'required' => $this->twoFactor->required($user),
            'qr' => $settingUp ? $this->twoFactor->qr($user, $this->twoFactor->secret($user)) : null,
            'secret' => $settingUp ? $this->twoFactor->secret($user) : null,
            'codesLeft' => $this->twoFactor->recoveryCodesLeft($user),
            'devices' => $user->devices()->orderByDesc('last_seen_at')->get(),
            'sessions' => $this->devices->sessions($user, $request->session()->getId()),
            'school' => $school,
            'canSetPolicy' => $school && $user->can('school.settings'),
            'policyRoles' => $school ? (array) $school->setting('two_factor_roles') : [],
            'supportOn' => $school ? (bool) $school->setting('support_access', true) : null,
            'visits' => $school && $user->can('school.settings') ? SupportSession::with(['admin', 'asUser'])->latest()->take(10)->get() : collect(),
        ]);
    }

    public function begin(Request $request): RedirectResponse
    {
        abort_if($this->twoFactor->enabled($request->user()), 422);
        $this->twoFactor->begin($request->user());

        return redirect()->route('security.show')->withFragment('two-factor');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $codes = $this->twoFactor->confirm($request->user(), $request->input('code'));
        if ($codes === null) {
            return back()->withErrors(['code' => 'That code did not match. Scan the QR code again or check your phone\'s time, then try the newest code.']);
        }
        // This browser is the one they just proved; remember it like any sign-in.
        $this->devices->signedIn($request->user(), $request);

        return redirect()->route('security.show')->with('recovery_codes', $codes)->with('status', 'Two-step sign-in is on.');
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        abort_unless($this->twoFactor->enabled($request->user()), 422);

        return redirect()->route('security.show')->with('recovery_codes', $this->twoFactor->newRecoveryCodes($request->user()))
            ->with('status', 'New recovery codes made. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        if ($this->twoFactor->required($request->user())) {
            return back()->withErrors(['password' => 'Your role must use two-step sign-in, so it cannot be turned off.']);
        }
        $this->twoFactor->disable($request->user());

        return redirect()->route('security.show')->with('status', 'Two-step sign-in is off.');
    }

    public function signOutOthers(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $count = $this->devices->signOutOthers($request->user(), $request->session()->getId());

        return redirect()->route('security.show')->with('status', $count ? "Signed out of {$count} other ".str('session')->plural($count).'.' : 'Other devices signed out.');
    }

    public function forgetDevice(Request $request, int $device): RedirectResponse
    {
        $request->user()->devices()->whereKey($device)->delete();

        return redirect()->route('security.show')->with('status', 'Device removed. It will need a code next time.');
    }

    /** School setting: which roles must use two-step sign-in. */
    public function policy(Request $request, CurrentSchool $current): RedirectResponse
    {
        abort_unless($current->check() && $request->user()->can('school.settings'), 403);
        $data = $request->validate(['roles' => ['array'], 'roles.*' => [Rule::in(array_merge(array_keys(config('figureedu.school_roles')), array_keys(SchoolRoles::custom())))]]);
        $roles = array_values(array_diff($data['roles'] ?? [], ['parent', 'student']));
        $current->get()->putSettings(['two_factor_roles' => $roles]);
        activity()->causedBy($request->user())->event('two_factor_policy')->withProperties(['roles' => $roles])->log('Changed who must use two-step sign-in');

        return redirect()->route('security.show')->with('status', 'Saved. People in those roles will be asked to turn it on next time they open a page.');
    }

    /** A school admin resets a staff member who lost their phone (they set it up again on next sign-in). */
    public function reset(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('users.manage') && $user->id !== $request->user()->id, 403);
        $this->twoFactor->disable($user, $request->user());
        $this->devices->signOutOthers($user, null);

        return back()->with('status', "Two-step sign-in reset for {$user->name}. They will set it up again when they next sign in.");
    }
}
