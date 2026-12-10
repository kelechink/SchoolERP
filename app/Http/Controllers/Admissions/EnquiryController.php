<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Admissions\EnquiryDesk;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The enquiries board: every prospective family, by stage, with automatic follow-up. */
class EnquiryController extends Controller
{
    public function __construct(private EnquiryDesk $desk) {}

    private function rules(int $schoolId): array
    {
        return [
            'parent_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:160'],
            'child_name' => ['nullable', 'string', 'max:120'],
            'children' => ['nullable', 'integer', 'between:1,10'],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('school_id', $schoolId)],
            'source' => ['required', Rule::in(array_keys(Enquiry::SOURCES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:60'], 'source' => ['nullable', Rule::in(array_keys(Enquiry::SOURCES))],
            'class' => ['nullable', 'integer'], 'view' => ['nullable', Rule::in(['board', 'list'])],
        ]);
        $query = Enquiry::with(['schoolClass', 'assignee'])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('parent_name', 'like', "%{$term}%")
                ->orWhere('child_name', 'like', "%{$term}%")->orWhere('phone', 'like', '%'.ltrim($term, '0').'%')))
            ->when($filters['source'] ?? null, fn ($q, $s) => $q->where('source', $s))
            ->when($filters['class'] ?? null, fn ($q, $c) => $q->where('school_class_id', $c));
        // Closed cards older than 60 days drop off the board; the list keeps everything.
        $view = $filters['view'] ?? 'board';
        $enquiries = $view === 'board'
            ? $query->where(fn ($q) => $q->open()->orWhere('updated_at', '>=', now()->subDays(60)))->latest('updated_at')->limit(600)->get()
            : $query->latest('id')->paginate(50)->withQueryString();

        return view('enquiries.index', [
            'enquiries' => $enquiries, 'view' => $view, 'filters' => $filters,
            'stats' => $this->desk->stats(),
            'classes' => SchoolClass::orderBy('level')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules($request->user()->school_id) + ['auto_follow_up' => ['boolean']]);
        $data['auto_follow_up'] = $request->boolean('auto_follow_up', true);
        try {
            $enquiry = $this->desk->record($data, $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['phone' => $e->getMessage()]);
        }

        return redirect()->route('enquiries.show', $enquiry)->with('status', $enquiry->wasRecentlyCreated
            ? 'Enquiry saved.'.($enquiry->auto_follow_up ? ' A thank-you message is on its way, and follow-ups will continue until they enrol.' : '')
            : 'This family had already enquired; their record has been updated.');
    }

    public function show(Enquiry $enquiry): View
    {
        return view('enquiries.show', [
            'enquiry' => $enquiry->load(['schoolClass', 'assignee', 'application', 'student', 'activities.user']),
            'classes' => SchoolClass::orderBy('level')->pluck('name', 'id'),
            'staff' => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['proprietor', 'principal', 'admin_officer']))->orderBy('name')->pluck('name', 'id'),
            'preview' => $enquiry->isOpen() && $enquiry->auto_follow_up && $enquiry->next_follow_up_at
                ? $this->desk->render($enquiry, (config('figureedu.school_settings.enquiries.sequence')[$enquiry->follow_ups_sent][1] ?? 'enquiry_checkin')) : null,
        ]);
    }

    public function act(Request $request, Enquiry $enquiry): RedirectResponse|JsonResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['stage', 'message', 'note', 'call', 'follow_up', 'details', 'auto'])]])['action'];
        $user = $request->user();

        try {
            switch ($action) {
                case 'stage':
                    $data = $request->validate(['stage' => ['required', Rule::in(array_keys(Enquiry::STAGES))], 'reason' => ['nullable', 'string', 'max:160']]);
                    $this->desk->move($enquiry, $data['stage'], $user, $data['reason'] ?? null);
                    if ($request->expectsJson()) {
                        return response()->json(['ok' => true, 'stage' => $enquiry->stage]);
                    }

                    return back()->with('status', 'Moved to '.Enquiry::STAGES[$data['stage']].'.');
                case 'message':
                    $data = $request->validate(['body' => ['required', 'string', 'max:640']]);
                    $this->desk->message($enquiry, $data['body'], $user);

                    return back()->with('status', 'Message sent.');
                case 'note':
                case 'call':
                    $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
                    $this->desk->log($enquiry, $action, $data['body'], $user);
                    if ($action === 'call') {
                        $enquiry->update(['last_contacted_at' => now(), 'stage' => $enquiry->stage === 'new' ? 'contacted' : $enquiry->stage]);
                    }

                    return back()->with('status', $action === 'call' ? 'Call logged.' : 'Note added.');
                case 'follow_up':
                    $data = $request->validate(['at' => ['required', 'date']]);
                    $at = Carbon::parse($data['at'], config('figureedu.timezone'))->utc();
                    $enquiry->update(['next_follow_up_at' => $at, 'auto_follow_up' => true]);
                    $this->desk->log($enquiry, 'note', 'Next follow-up set for '.$at->timezone(config('figureedu.timezone'))->format('D j M, g:ia').'.', $user);

                    return back()->with('status', 'Follow-up scheduled.');
                case 'auto':
                    $on = $request->boolean('on');
                    $enquiry->update(['auto_follow_up' => $on, 'next_follow_up_at' => $on && $enquiry->isOpen() ? $this->desk->nextAt($enquiry) : null]);
                    $this->desk->log($enquiry, 'note', $on ? 'Automatic follow-ups switched on.' : 'Automatic follow-ups switched off.', $user);

                    return back()->with('status', $on ? 'Automatic follow-ups on.' : 'Automatic follow-ups off.');
                case 'details':
                    $data = $request->validate($this->rules($user->school_id) + ['assigned_to' => ['nullable', Rule::exists('users', 'id')->where('school_id', $user->school_id)]]);
                    $enquiry->update($data);

                    return back()->with('status', 'Details saved.');
            }
        } catch (RuntimeException $e) {
            return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return back();
    }

    public function export(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Parent', 'Phone', 'Email', 'Child', 'Class', 'Source', 'Stage', 'Follow-ups sent', 'Last contacted', 'Enquired on']);
            Enquiry::with('schoolClass')->orderBy('id')->each(function (Enquiry $e) use ($out) {
                fputcsv($out, [$e->parent_name, $e->phone, $e->email, $e->child_name, $e->schoolClass?->name, Enquiry::SOURCES[$e->source] ?? $e->source,
                    Enquiry::STAGES[$e->stage], $e->follow_ups_sent, $e->last_contacted_at?->timezone(config('figureedu.timezone'))->format('Y-m-d'),
                    $e->created_at->timezone(config('figureedu.timezone'))->format('Y-m-d')]);
            });
            fclose($out);
        }, 'enquiries-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function settings(Request $request, CurrentSchool $current): RedirectResponse
    {
        $data = $request->validate(['then_every_days' => ['required', 'integer', 'between:0,90'], 'max_messages' => ['required', 'integer', 'between:1,20']]);
        $school = $current->get();
        $school->putSettings(['enquiries' => [
            'auto_follow_up' => $request->boolean('auto_follow_up'),
            'sequence' => $school->setting('enquiries.sequence'),
            'then_every_days' => (int) $data['then_every_days'], 'max_messages' => (int) $data['max_messages'],
        ]]);

        return back()->with('status', 'Follow-up settings saved.');
    }
}
