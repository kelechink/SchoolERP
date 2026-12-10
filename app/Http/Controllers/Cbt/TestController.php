<?php

namespace App\Http\Controllers\Cbt;

use App\Http\Controllers\Controller;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\ClassArm;
use App\Models\LessonNote;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Term;
use App\Services\Cbt\CbtEngine;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Teachers' side of CBT: question bank, tests, PIN slips, results and sending scores to CA. */
class TestController extends Controller
{
    public function __construct(private CbtEngine $engine, private CurrentSchool $current) {}

    /** @return array{0: SchoolClass, 1: Subject} */
    private function pair(Request $request, string $pair): array
    {
        [$classId, $subjectId] = array_map('intval', explode('|', $pair) + [1 => 0]);
        $found = [SchoolClass::findOrFail($classId), Subject::findOrFail($subjectId)]; // another school's ids: 404
        abort_unless($this->engine->pairs($request->user())->has($pair), 403);

        return $found;
    }

    private function authoriseTest(Request $request, CbtTest $test): void
    {
        abort_unless($this->engine->pairs($request->user())->has($test->school_class_id.'|'.$test->subject_id), 403);
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->canAny(['results.enter', 'results.override']), 403);
        $pairs = $this->engine->pairs($request->user());
        $tests = CbtTest::with(['subject', 'schoolClass'])->withCount(['attempts', 'attempts as submitted_count' => fn ($q) => $q->whereNotNull('submitted_at')])
            ->latest('opens_at')->get()->filter(fn ($t) => $pairs->has($t->school_class_id.'|'.$t->subject_id));
        $bank = CbtQuestion::selectRaw("school_class_id || '|' || subject_id as pair, count(*) as n")->groupBy('school_class_id', 'subject_id')->pluck('n', 'pair');

        $classIds = $pairs->keys()->map(fn ($p) => (int) explode('|', $p)[0])->unique();
        $arms = ClassArm::with('schoolClass')->whereIn('school_class_id', $classIds)->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])->values();
        $notes = LessonNote::with(['subject', 'schoolClass'])->where('status', 'approved')->where('week_starting', '>=', now()->subWeeks(3)->toDateString())
            ->whereNotIn('id', CbtTest::practice()->whereNotNull('lesson_note_id')->pluck('lesson_note_id'))
            ->latest('week_starting')->get()->filter(fn ($n) => $pairs->has($n->school_class_id.'|'.$n->subject_id))->values();

        return view('cbt.index', [
            'pairs' => $pairs, 'bank' => $bank, 'arms' => $arms, 'notes' => $notes,
            'tests' => $tests->where('kind', 'test'), 'practice' => $tests->where('kind', 'practice'),
            'settings' => (array) $this->current->get()->setting('practice'),
        ]);
    }

    public function questions(Request $request, string $pair): View
    {
        [$class, $subject] = $this->pair($request, $pair);

        return view('cbt.questions', [
            'pair' => $pair, 'class' => $class, 'subject' => $subject,
            'questions' => CbtQuestion::where(['school_class_id' => $class->id, 'subject_id' => $subject->id])->latest('id')->get(),
        ]);
    }

    public function storeQuestions(Request $request, string $pair): RedirectResponse
    {
        [$class, $subject] = $this->pair($request, $pair);
        $data = $request->validate(['text' => ['required', 'string', 'max:100000'], 'topic' => ['nullable', 'string', 'max:100']]);
        $parsed = $this->engine->parse($data['text']);
        foreach ($parsed['questions'] as $q) {
            CbtQuestion::create($q + ['school_class_id' => $class->id, 'subject_id' => $subject->id, 'topic' => $data['topic'] ?? null, 'created_by' => $request->user()->id]);
        }
        $added = count($parsed['questions']);
        if ($parsed['errors']) {
            return back()->withInput()->withErrors(['text' => $parsed['errors']])->with('status', $added ? "{$added} question(s) added." : null);
        }

        return back()->with('status', $added ? "{$added} question(s) added to the bank." : 'No questions found. Check the layout in the example.');
    }

    public function destroyQuestion(Request $request, CbtQuestion $question): RedirectResponse
    {
        $this->pair($request, $question->school_class_id.'|'.$question->subject_id);
        $used = CbtTest::where('status', '!=', 'draft')->get()->contains(fn ($t) => in_array($question->id, $t->question_ids, true));
        if ($used) {
            return back()->with('error', 'That question is in a published test, so it is kept for the results.');
        }
        $question->delete();

        return back()->with('status', 'Question deleted.');
    }

    public function create(Request $request, string $pair): View
    {
        [$class, $subject] = $this->pair($request, $pair);
        $class->load('section.components');

        return view('cbt.create', [
            'pair' => $pair, 'class' => $class, 'subject' => $subject,
            'arms' => $this->engine->armsFor($request->user(), $class->id, $subject),
            'questions' => CbtQuestion::where(['school_class_id' => $class->id, 'subject_id' => $subject->id])->get(),
            'components' => $class->section?->components->where('is_exam', false)->mapWithKeys(fn ($c) => [$c->id => $c->name.' (out of '.$c->max_score.')']) ?? collect(),
        ]);
    }

    public function store(Request $request, string $pair): RedirectResponse
    {
        [$class, $subject] = $this->pair($request, $pair);
        $arms = $this->engine->armsFor($request->user(), $class->id, $subject)->pluck('id');
        $bank = CbtQuestion::where(['school_class_id' => $class->id, 'subject_id' => $subject->id])->pluck('id');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'arm_ids' => ['required', 'array', 'min:1'], 'arm_ids.*' => [Rule::in($arms->all())],
            'question_ids' => ['required', 'array', 'min:1'], 'question_ids.*' => [Rule::in($bank->all())],
            'question_count' => ['required', 'integer', 'min:1', 'max:200'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'opens_at' => ['required', 'date'], 'closes_at' => ['required', 'date', 'after:opens_at'],
            'shuffle' => ['boolean'], 'show_score' => ['boolean'],
            'assessment_component_id' => ['nullable', Rule::exists('assessment_components', 'id')->where('section_id', $class->section_id)],
        ]);
        if ($data['question_count'] > count($data['question_ids'])) {
            return back()->withInput()->withErrors(['question_count' => 'Choose at least as many questions as each student answers.']);
        }
        $tz = config('figureedu.timezone');
        $test = CbtTest::create([
            'term_id' => Term::current()?->id ?? abort(422, 'Set the current term first.'), 'subject_id' => $subject->id, 'school_class_id' => $class->id,
            'arm_ids' => array_map('intval', $data['arm_ids']), 'question_ids' => array_map('intval', $data['question_ids']),
            'opens_at' => Carbon::parse($data['opens_at'], $tz)->utc(), 'closes_at' => Carbon::parse($data['closes_at'], $tz)->utc(),
            'shuffle' => $request->boolean('shuffle'), 'show_score' => $request->boolean('show_score'), 'created_by' => $request->user()->id,
        ] + collect($data)->only(['title', 'instructions', 'question_count', 'duration_minutes', 'assessment_component_id'])->all());

        return redirect()->route('cbt.show', $test)->with('status', 'Test saved as a draft. Publish it to create the students\' PINs.');
    }

    public function show(Request $request, CbtTest $test): View
    {
        $this->authoriseTest($request, $test);
        $this->engine->finaliseOverdue();
        $attempts = $test->attempts()->with('student')->get()->sortBy(fn ($a) => $a->student->last_name.' '.$a->student->first_name)->values();
        $done = $attempts->whereNotNull('submitted_at');

        return view('cbt.show', [
            'test' => $test->load('subject', 'schoolClass', 'component'),
            'arms' => $test->arms(),
            'attempts' => $attempts,
            'stats' => ['done' => $done->count(), 'average' => $done->avg('percent'), 'highest' => $done->max('percent'), 'lowest' => $done->min('percent'),
                'in_progress' => $attempts->filter(fn ($a) => $a->state() === 'in_progress')->count()],
            'analysis' => $done->isNotEmpty() ? $this->engine->itemAnalysis($test) : collect(),
            'questions' => $test->isPractice() && $test->status === 'draft'
                ? CbtQuestion::whereIn('id', $test->question_ids)->get()->sortBy(fn ($q) => array_search($q->id, $test->question_ids, true))->values()
                : collect(),
        ]);
    }

    public function act(Request $request, CbtTest $test): RedirectResponse
    {
        $this->authoriseTest($request, $test);
        $action = $request->validate(['action' => ['required', Rule::in(['publish', 'close', 'reopen', 'send', 'extra', 'reset'])]])['action'];
        try {
            switch ($action) {
                case 'publish':
                    $n = $this->engine->publish($test);

                    return back()->with('status', "Published. {$n} PIN(s) created. Print the slips and hand them out on the day.");
                case 'close':
                    $test->update(['status' => 'closed', 'closes_at' => min($test->closes_at, now())]);
                    $test->attempts()->whereNotNull('started_at')->whereNull('submitted_at')->get()->each(fn ($a) => $this->engine->submit($a));

                    return back()->with('status', 'Test closed. Unfinished attempts were submitted.');
                case 'reopen':
                    $data = $request->validate(['closes_at' => ['required', 'date']]);
                    $test->update(['status' => 'published', 'closes_at' => Carbon::parse($data['closes_at'], config('figureedu.timezone'))->utc()]);

                    return back()->with('status', 'Reopened.');
                case 'send':
                    $result = $this->engine->sendToCa($test, $request->user());

                    return back()->with('status', $result['sent'].' score(s) sent to '.$test->component?->name.'.')->withErrors(['send' => $result['errors']]);
                case 'extra':
                    $data = $request->validate(['attempt' => ['required', 'string'], 'minutes' => ['required', 'integer', 'min:1', 'max:120']]);
                    $attempt = $test->attempts()->where('ulid', $data['attempt'])->firstOrFail();
                    abort_if($attempt->submitted_at, 422, 'Already submitted.');
                    $attempt->update(['extra_minutes' => $attempt->extra_minutes + $data['minutes'],
                        'ends_at' => $attempt->ends_at?->copy()->addMinutes((int) $data['minutes'])]);

                    return back()->with('status', 'Extra time given to '.$attempt->student->fullName().'.');
                case 'reset':
                    $data = $request->validate(['attempt' => ['required', 'string']]);
                    $attempt = $test->attempts()->where('ulid', $data['attempt'])->firstOrFail();
                    $attempt->update(['question_order' => null, 'option_orders' => null, 'answers' => null, 'started_at' => null, 'ends_at' => null,
                        'submitted_at' => null, 'correct' => null, 'total' => null, 'percent' => null, 'extra_minutes' => 0]);
                    activity()->performedOn($test)->event('cbt_reset')->log('Reset the CBT attempt of '.$attempt->student->fullName().' on '.$test->title);

                    return back()->with('status', $attempt->student->fullName().' can take the test again from the start.');
            }
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    public function slips(Request $request, CbtTest $test): Response
    {
        $this->authoriseTest($request, $test);
        abort_if($test->status === 'draft', 422, 'Publish the test first.');
        $attempts = $test->attempts()->with('student.currentEnrollment.classArm')->get()->sortBy(fn ($a) => $a->student->last_name.' '.$a->student->first_name);

        return Pdf::loadView('pdf.cbt-slips', ['test' => $test->load('subject'), 'attempts' => $attempts, 'school' => $this->current->get(), 'url' => route('cbt.sit.login')])
            ->stream('cbt-slips.pdf');
    }
}
