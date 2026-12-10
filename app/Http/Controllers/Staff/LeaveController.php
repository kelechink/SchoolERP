<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Staff apply for leave; the principal or proprietor, or the head of their department, decides. */
class LeaveController extends Controller
{
    private function me(Request $request): ?Staff
    {
        return Staff::where('user_id', $request->user()->id)->first();
    }

    /** Can this user decide on this request? */
    private function canDecide(Request $request, LeaveRequest $leave): bool
    {
        if ($leave->staff->user_id === $request->user()->id) {
            return false; // never your own
        }
        if ($request->user()->can('leave.approve')) {
            return true;
        }
        $me = $this->me($request);

        return $me && $leave->staff->department_id && Department::whereKey($leave->staff->department_id)->value('head_staff_id') === $me->id;
    }

    public function index(Request $request): View
    {
        $me = $this->me($request);
        $headOf = $me ? Department::where('head_staff_id', $me->id)->pluck('id') : collect();
        $toDecide = LeaveRequest::with('staff.department')->where('status', 'pending')
            ->when(! $request->user()->can('leave.approve'), fn ($q) => $q->whereHas('staff', fn ($s) => $s->whereIn('department_id', $headOf)))
            ->whereHas('staff', fn ($s) => $s->where('user_id', '!=', $request->user()->id))
            ->oldest('starts_on')->get();

        return view('leave.index', [
            'me' => $me,
            'mine' => $me ? LeaveRequest::where('staff_id', $me->id)->latest('id')->limit(20)->get() : collect(),
            'toDecide' => ($request->user()->can('leave.approve') || $headOf->isNotEmpty()) ? $toDecide : collect(),
            'upcoming' => $request->user()->can('leave.approve')
                ? LeaveRequest::with('staff')->where('status', 'approved')->whereDate('ends_on', '>=', today())->orderBy('starts_on')->limit(30)->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->me($request);
        abort_if($me === null, 403, 'Your login is not linked to a staff record.');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        LeaveRequest::create($data + ['staff_id' => $me->id]);

        return back()->with('status', 'Leave request sent.');
    }

    public function decide(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $leave->load('staff');
        abort_unless($this->canDecide($request, $leave), 403);
        abort_unless($leave->status === 'pending', 422, 'This request has already been decided.');
        $data = $request->validate(['decision' => ['required', 'in:approved,declined'], 'note' => ['nullable', 'string', 'max:255']]);

        $leave->update(['status' => $data['decision'], 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $data['note'] ?? null]);
        activity()->performedOn($leave)->event($data['decision'])->log('Leave '.$data['decision'].' for '.$leave->staff->fullName());

        return back()->with('status', 'Leave '.$data['decision'].'.');
    }

    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->staff->user_id === $request->user()->id && in_array($leave->status, ['pending', 'approved'], true), 403);
        $leave->update(['status' => 'cancelled']);

        return back()->with('status', 'Leave request cancelled.');
    }
}
