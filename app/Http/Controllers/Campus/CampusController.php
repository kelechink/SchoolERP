<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\CampusTransfer;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Campus\CampusGroups;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CampusController extends Controller
{
    public function __construct(private CampusGroups $groups, private CurrentSchool $current) {}

    /** Combined figures across the group's campuses. */
    public function dashboard(Request $request): View
    {
        abort_unless($this->groups->canViewGroup($request->user()), 404);
        $school = $this->current->get();

        return view('campus.dashboard', [
            'group' => $school->group,
            'figures' => $this->groups->figures($school),
            'transfers' => CampusTransfer::with(['fromSchool', 'toSchool'])->where('school_group_id', $school->school_group_id)->latest('id')->limit(10)->get(),
        ]);
    }

    /** Hop to another campus as the same person, signed in on arrival. */
    public function switch(Request $request, string $campus): RedirectResponse
    {
        $target = School::where('slug', $campus)->firstOrFail();
        $token = $this->groups->hopToken($request->user(), $target);
        abort_if($token === null, 404);

        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return redirect()->away($request->getScheme().'://'.$target->platformHost().$port.'/campus/enter/'.$token);
    }

    /** Arrival end of a hop: one-time token, then a fresh session here. */
    public function enter(Request $request, string $token): RedirectResponse
    {
        $school = $this->current->get();
        $hop = $this->groups->redeem($token, $school);
        abort_if($hop === null, 403, 'This campus link has expired. Switch again from your campus menu.');

        $user = User::where('id', $hop['user'])->where('is_active', true)->firstOrFail();
        Auth::login($user);
        $request->session()->regenerate();
        activity()->causedBy($user)->event('campus_switch')->withProperties(['from_school_id' => $hop['from']])->log('Switched in from another campus');

        return redirect()->route('dashboard')->with('status', 'You are now on '.$school->campusLabel().'.');
    }

    /** Move a student to another campus of the group. */
    public function transfer(Request $request, Student $student): RedirectResponse
    {
        abort_unless($request->user()->can('students.manage'), 403);
        $data = $request->validate([
            'campus' => ['required', 'string'],
            'arm' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $target = School::where('slug', $data['campus'])->firstOrFail();
        $transfer = $this->groups->transfer($student, $target, $data['arm'], $data['reason'] ?? null, $request->user());
        $balance = $transfer->balance_kobo > 0 ? ' Outstanding balance of ₦'.number_format($transfer->balance_kobo / 100).' stays on this campus.' : '';

        return redirect()->route('students.show', $student)->with('status', "{$student->fullName()} moved to {$target->campusLabel()}.".$balance);
    }

    /** Class list at another campus, for the transfer form. */
    public function arms(Request $request, string $campus)
    {
        abort_unless($request->user()->can('students.manage'), 403);
        $target = School::where('slug', $campus)->firstOrFail();
        abort_unless($target->school_group_id && $target->school_group_id === $this->current->get()->school_group_id, 404);

        return response()->json($this->groups->arms($target));
    }
}
