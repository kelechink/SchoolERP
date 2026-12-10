<?php

namespace App\Http\Controllers\Study;

use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\Staff;
use App\Models\StudyChat;
use App\Models\StudyMessage;
use App\Models\User;
use App\Services\Study\QuickAnswers;
use App\Services\Study\StudyHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * What a class has been asking the study helper: who uses it, who seems stuck,
 * and the topics that keep coming up. Flagged messages are left out; they
 * belong to the safeguarding staff.
 */
class ClassQuestionsController extends Controller
{
    private const DAYS = 14;

    /** Arms this person may see: safeguarding staff see every arm, class teachers their own. */
    public static function armsFor(User $user): Collection
    {
        $query = ClassArm::with('schoolClass')->orderBy('id');
        if (! $user->can('safeguarding.review')) {
            $staff = Staff::where('user_id', $user->id)->first();
            if (! $staff) {
                return collect();
            }
            $query->where('class_teacher_id', $staff->id);
        }

        return $query->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->label()])->values();
    }

    public function index(Request $request, StudyHelper $helper, QuickAnswers $quick): View
    {
        $arms = self::armsFor($request->user());
        abort_if($arms->isEmpty(), 403);
        $arm = $arms->firstWhere('ulid', $request->query('arm')) ?? $arms->first();

        $students = Enrollment::with('student')->where('class_arm_id', $arm->id)
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))->get()->pluck('student')->sortBy(fn ($s) => $s->fullName())->values();
        $since = now()->subDays(self::DAYS);
        $questions = StudyMessage::with('chat')->where('role', 'student')->whereNull('screen')->where('created_at', '>=', $since)
            ->whereIn('study_chat_id', StudyChat::whereIn('student_id', $students->pluck('id'))->select('id'))->latest('id')->get();
        $byStudent = $questions->groupBy(fn ($m) => $m->chat->student_id);
        $limit = (int) $helper->settings()['daily_limit'];

        $rows = $students->map(fn ($s) => [
            'student' => $s,
            'count' => $byStudent->get($s->id, collect())->count(),
            'days' => $byStudent->get($s->id, collect())->groupBy(fn ($m) => $m->created_at->timezone(config('figureedu.timezone'))->toDateString())->count(),
            'hitLimit' => $byStudent->get($s->id, collect())->groupBy(fn ($m) => $m->created_at->timezone(config('figureedu.timezone'))->toDateString())->contains(fn ($d) => $d->count() >= $limit),
            'recent' => $byStudent->get($s->id, collect())->take(5)->pluck('body'),
            'consent' => $s->study_consent_at !== null,
        ]);

        // Topics: the same question asked by several pupils, in any wording.
        $topics = $questions->groupBy(fn ($m) => $quick->key($m->body) ?? '')->forget('')
            ->map(fn ($group) => ['question' => $group->first()->body, 'pupils' => $group->pluck('chat.student_id')->unique()->count(), 'times' => $group->count()])
            ->filter(fn ($t) => $t['pupils'] >= 2)->sortByDesc('pupils')->take(10)->values();

        activity()->causedBy($request->user())->event('study_class_viewed')->withProperties(['arm' => $arm->label()])->log('Viewed class questions to the study helper');

        return view('study.class', ['arms' => $arms, 'arm' => $arm, 'rows' => $rows, 'topics' => $topics, 'days' => self::DAYS, 'total' => $questions->count()]);
    }
}
