<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Services\Admissions\Admissions;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdmissionController extends Controller
{
    public function __construct(private Admissions $admissions, private CurrentSchool $current) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');
        $applications = Application::with('schoolClass')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', Application::OPEN))
            ->when($status !== 'open' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->query('class'), fn ($q, $c) => $q->where('school_class_id', $c))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('first_name', 'like', "%$term%")->orWhere('last_name', 'like', "%$term%")->orWhere('number', 'like', "%$term%")->orWhere('parent_phone', 'like', '%'.ltrim($term, '0').'%')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('admissions.index', [
            'applications' => $applications,
            'counts' => Application::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'classes' => SchoolClass::orderBy('level')->pluck('name', 'id'),
            'status' => $status,
            'formUrl' => route('apply.create'),
            'fee' => $this->admissions->formFeeKobo(),
        ]);
    }

    public function show(Application $application): View
    {
        $application->load('schoolClass', 'offerArm', 'student', 'decider');

        return view('admissions.show', [
            'application' => $application,
            'arms' => ClassArm::with('schoolClass')->withCount(['enrollments' => fn ($q) => $q->whereHas('student', fn ($s) => $s->where('status', 'active'))])
                ->get()->sortBy(fn ($a) => [$a->school_class_id !== $application->school_class_id, $a->schoolClass->level, $a->name])
                ->mapWithKeys(fn ($a) => [$a->id => $a->label().' ('.$a->enrollments_count.($a->capacity ? ' of '.$a->capacity : '').' pupils)']),
            'siblings' => Guardian::where('phone', $application->parent_phone)->first()?->students()->get() ?? collect(),
        ]);
    }

    public function act(Request $request, Application $application): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['fee', 'test', 'assess', 'offer', 'reject', 'withdraw', 'admit'])]])['action'];
        $user = $request->user();
        try {
            switch ($action) {
                case 'fee':
                    $data = $request->validate(['fee_method' => ['required', Rule::in(['cash', 'transfer', 'pos', 'waived'])]]);
                    $this->admissions->feePaid($application, $data['fee_method']);
                    $msg = 'Form fee recorded.';
                    break;
                case 'test':
                    $data = $request->validate(['test_at' => ['required', 'date', 'after:now'], 'test_venue' => ['required', 'string', 'max:150']]);
                    $this->admissions->scheduleTest($application, Carbon::parse($data['test_at'], config('figureedu.timezone')), $data['test_venue']);
                    $msg = 'Booked. The parent has been sent the date and venue.';
                    break;
                case 'assess':
                    $data = $request->validate(['test_score' => ['nullable', 'numeric', 'between:0,100'], 'assessment_notes' => ['nullable', 'string', 'max:3000']]);
                    $this->admissions->recordAssessment($application, isset($data['test_score']) ? (float) $data['test_score'] : null, $data['assessment_notes'] ?? null);
                    $msg = 'Assessment saved.';
                    break;
                case 'offer':
                    $data = $request->validate([
                        'offer_class_arm_id' => ['required', Rule::exists('class_arms', 'id')->where('school_id', $this->current->id())],
                        'offer_expires_on' => ['nullable', 'date', 'after_or_equal:today'], 'decision_note' => ['nullable', 'string', 'max:1000'],
                    ]);
                    $this->admissions->offer($application, ClassArm::findOrFail($data['offer_class_arm_id']), $data['offer_expires_on'] ?? null, $data['decision_note'] ?? null, $user);
                    $msg = 'Offer sent. The parent can read the offer letter and accept it online.';
                    break;
                case 'reject':
                    $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:1000']]);
                    $this->admissions->reject($application, $data['decision_note'] ?? null, $user);
                    $msg = 'Recorded. The parent has been told politely.';
                    break;
                case 'withdraw':
                    $this->admissions->withdraw($application);
                    $msg = 'Marked withdrawn.';
                    break;
                case 'admit':
                    abort_unless($user->can('students.manage'), 403);
                    $student = $this->admissions->admit($application, $user);

                    return redirect()->route('students.show', $student)->with('status', $student->fullName().' admitted as '.$student->admission_no.'. The first invoice is raised and the parent has been invited.');
            }
        } catch (RuntimeException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back()->with('status', $msg);
    }

    public function document(Application $application, int $index): StreamedResponse
    {
        $doc = ($application->documents ?? [])[$index] ?? abort(404);

        return Storage::disk('local')->download($doc['path'], $doc['name']);
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('school.settings') || $request->user()->can('admissions.manage'), 403);
        $data = $request->validate(['form_fee' => ['nullable', 'string', 'max:12'], 'open' => ['boolean'], 'intro' => ['nullable', 'string', 'max:600']]);
        $this->current->get()->putSettings(['admissions' => [
            'form_fee_kobo' => Money::toKobo($data['form_fee'] ?? 0), 'open' => $request->boolean('open'), 'intro' => $data['intro'] ?? null,
        ]]);

        return back()->with('status', 'Admission form settings saved.');
    }
}
