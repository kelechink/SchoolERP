<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Appraisal;
use App\Models\Department;
use App\Models\Staff;
use App\Models\StaffQuery;
use App\Models\Term;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Services\Payroll\StaffIndicators;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Termly appraisals, queries and commendations. The principal or proprietor
 * appraises anyone; a head of department appraises their own team. Nobody
 * appraises themselves. Staff read, comment on and acknowledge their own.
 */
class AppraisalController extends Controller
{
    public function __construct(private StaffIndicators $indicators, private Messenger $messenger, private CurrentSchool $current) {}

    private function me(User $user): ?Staff
    {
        return Staff::where('user_id', $user->id)->first();
    }

    private function canAppraise(User $user, Staff $staff): bool
    {
        if ($staff->user_id === $user->id) {
            return false;
        }
        if ($user->can('appraisals.manage')) {
            return true;
        }
        $me = $this->me($user);

        return $me && $staff->department_id && Department::whereKey($staff->department_id)->value('head_staff_id') === $me->id;
    }

    /** Staff this user may appraise. */
    private function team(User $user)
    {
        $me = $this->me($user);
        $q = Staff::active()->with('department')->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->orderBy('last_name');
        if (! $user->can('appraisals.manage')) {
            $q->whereIn('department_id', $me ? Department::where('head_staff_id', $me->id)->pluck('id') : []);
        }

        return $q->get();
    }

    public function index(Request $request): View
    {
        $term = Term::current();
        $team = $this->team($request->user());
        $me = $this->me($request->user());

        return view('appraisals.index', [
            'term' => $term,
            'team' => $team,
            'appraisals' => $term ? Appraisal::where('term_id', $term->id)->whereIn('staff_id', $team->pluck('id'))->get()->keyBy('staff_id') : collect(),
            'mine' => $me ? Appraisal::with('term')->where('staff_id', $me->id)->whereIn('status', ['shared', 'acknowledged'])->latest('id')->get() : collect(),
            'queries' => StaffQuery::with('staff')->when(! $request->user()->can('appraisals.manage'), fn ($q) => $q->whereIn('staff_id', $team->pluck('id')))->latest('id')->limit(30)->get(),
            'myQueries' => $me ? StaffQuery::where('staff_id', $me->id)->latest('id')->get() : collect(),
        ]);
    }

    /** Open (or start) this term's appraisal for a staff member. */
    public function open(Request $request, Staff $staff): RedirectResponse
    {
        abort_unless($this->canAppraise($request->user(), $staff), 403);
        $term = Term::current();
        abort_if($term === null, 422, 'Set the current term first.');
        $appraisal = Appraisal::firstOrCreate(['staff_id' => $staff->id, 'term_id' => $term->id], ['appraiser_id' => $request->user()->id]);

        return redirect()->route('appraisals.show', $appraisal);
    }

    public function show(Request $request, Appraisal $appraisal): View
    {
        $appraisal->load('staff.department', 'term', 'appraiser');
        $isMine = $appraisal->staff->user_id === $request->user()->id;
        $canEdit = $this->canAppraise($request->user(), $appraisal->staff);
        abort_unless($canEdit || ($isMine && $appraisal->status !== 'draft'), 403);
        // Live while a draft; frozen once shared.
        $indicators = $appraisal->status === 'draft' ? $this->indicators->for($appraisal->staff, $appraisal->term) : $appraisal->indicators;

        return view('appraisals.show', compact('appraisal', 'isMine', 'canEdit', 'indicators'));
    }

    public function update(Request $request, Appraisal $appraisal): RedirectResponse
    {
        abort_unless($this->canAppraise($request->user(), $appraisal->staff), 403);
        abort_if($appraisal->status === 'acknowledged', 422, 'This appraisal has been acknowledged and is closed.');
        $data = $request->validate([
            'ratings' => ['array'],
            'ratings.*' => ['nullable', 'integer', 'between:1,5'],
            'strengths' => ['nullable', 'string', 'max:2000'],
            'improvements' => ['nullable', 'string', 'max:2000'],
            'action' => ['nullable', Rule::in(['save', 'share'])],
        ]);
        $ratings = collect($data['ratings'] ?? [])->only(array_keys(Appraisal::CRITERIA))->filter()->map(fn ($v) => (int) $v);
        $values = ['ratings' => $ratings->all(), 'overall' => $ratings->isEmpty() ? null : round($ratings->avg(), 1),
            'strengths' => $data['strengths'] ?? null, 'improvements' => $data['improvements'] ?? null, 'appraiser_id' => $request->user()->id];

        if (($data['action'] ?? 'save') === 'share') {
            if ($ratings->count() < count(Appraisal::CRITERIA)) {
                return back()->withErrors(['ratings' => 'Rate every area before sharing the appraisal.'])->withInput();
            }
            $values += ['status' => 'shared', 'shared_at' => now(), 'indicators' => $this->indicators->for($appraisal->staff, $appraisal->term)];
        }
        $appraisal->update($values);
        if ($appraisal->status === 'shared' && $appraisal->wasChanged('status') && $appraisal->staff->phone) {
            $this->messenger->send($appraisal->staff->phone, Templates::render('appraisal_shared', [
                'name' => $appraisal->staff->first_name, 'term' => $appraisal->term->name, 'link' => route('appraisals.show', $appraisal), 'school' => $this->current->get()->name,
            ]), 'staff_notice');
        }

        return redirect()->route('appraisals.index')->with('status', $appraisal->status === 'shared' ? 'Appraisal shared with '.$appraisal->staff->fullName().'.' : 'Appraisal saved as a draft.');
    }

    /** The staff member reads it, adds a comment and acknowledges. */
    public function acknowledge(Request $request, Appraisal $appraisal): RedirectResponse
    {
        abort_unless($appraisal->staff->user_id === $request->user()->id && $appraisal->status === 'shared', 403);
        $data = $request->validate(['staff_comment' => ['nullable', 'string', 'max:2000']]);
        $appraisal->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'staff_comment' => $data['staff_comment'] ?? null]);

        return redirect()->route('appraisals.index')->with('status', 'Thank you. Your appraisal is acknowledged.');
    }

    public function storeQuery(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'staff_id' => ['required', Rule::exists('staff', 'id')->where('school_id', $this->current->id())],
            'kind' => ['required', Rule::in(array_keys(StaffQuery::KINDS))],
            'subject' => ['required', 'string', 'max:150'],
            'details' => ['required', 'string', 'max:3000'],
        ]);
        $staff = Staff::findOrFail($data['staff_id']);
        abort_unless($this->canAppraise($request->user(), $staff), 403);
        $query = StaffQuery::create($data + ['issued_by' => $request->user()->id]);
        activity()->performedOn($staff)->event('staff_'.$data['kind'])->log(StaffQuery::KINDS[$data['kind']].' issued to '.$staff->fullName().': '.$data['subject']);
        if ($staff->phone) {
            $this->messenger->send($staff->phone, Templates::render('staff_query', [
                'name' => $staff->first_name, 'kind' => strtolower(StaffQuery::KINDS[$data['kind']]), 'subject' => $data['subject'],
                'link' => route('queries.show', $query), 'school' => $this->current->get()->name,
            ]), 'staff_notice');
        }

        return back()->with('status', StaffQuery::KINDS[$data['kind']].' issued to '.$staff->fullName().'.');
    }

    public function showQuery(Request $request, StaffQuery $query): View
    {
        $query->load('staff', 'issuer');
        $isMine = $query->staff->user_id === $request->user()->id;
        abort_unless($isMine || $this->canAppraise($request->user(), $query->staff), 403);

        return view('appraisals.query', compact('query', 'isMine'));
    }

    public function respond(Request $request, StaffQuery $query): RedirectResponse
    {
        abort_unless($query->staff->user_id === $request->user()->id && $query->kind === 'query' && $query->responded_at === null, 403);
        $data = $request->validate(['response' => ['required', 'string', 'max:3000']]);
        $query->update(['response' => $data['response'], 'responded_at' => now()]);

        return redirect()->route('appraisals.index')->with('status', 'Your response has been sent.');
    }
}
