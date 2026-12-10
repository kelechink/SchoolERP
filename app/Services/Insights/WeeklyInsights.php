<?php

namespace App\Services\Insights;

use App\Models\AttendanceRecord;
use App\Models\CbtAttempt;
use App\Models\Enrollment;
use App\Models\InsightReport;
use App\Models\ResultSummary;
use App\Models\Score;
use App\Models\Term;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\Pseudonyms;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The weekly AI insight: which students are slipping and which subjects are
 * weak, from this term's CA scores, attendance over the last four weeks,
 * practice quizzes and last term's result. The numbers are worked out here;
 * the model only writes the summary, and a rule-based summary stands in
 * when no model is available.
 */
class WeeklyInsights
{
    /** Below this percentage a CA average or subject is a concern. */
    public const WEAK = 50;

    public const RISK_THRESHOLD = 3;

    public function __construct(private AssistantModel $model) {}

    public function run(?CarbonImmutable $week = null): ?InsightReport
    {
        $term = Term::current();
        if ($term === null) {
            return null;
        }
        $week ??= CarbonImmutable::now(config('figureedu.timezone'))->startOfWeek();
        $data = $this->analyse($term, $week);
        [$summary, $by] = $this->summarise($data, $term);

        $report = InsightReport::whereDate('week_starting', $week->toDateString())->first() ?? new InsightReport(['week_starting' => $week->toDateString()]);
        $report->fill(['term_id' => $term->id, 'data' => $data, 'summary' => $summary, 'written_by' => $by])->save();

        return $report;
    }

    /** @return array<string, mixed> */
    public function analyse(Term $term, CarbonImmutable $week): array
    {
        $enrolments = Enrollment::with(['student', 'classArm.schoolClass'])
            ->where('academic_session_id', $term->academic_session_id)
            ->whereHas('student', fn ($q) => $q->where('status', 'active'))
            ->get()->keyBy('student_id');
        $ids = $enrolments->keys();

        // CA so far: marks earned over marks available, per student and subject.
        $scores = Score::with('component', 'subject')->where('term_id', $term->id)->whereIn('student_id', $ids)->whereNotNull('value')->get();
        $pct = fn (Collection $cells) => $cells->sum(fn ($s) => $s->component->max_score) > 0
            ? round($cells->sum(fn ($s) => (float) $s->value) / $cells->sum(fn ($s) => $s->component->max_score) * 100, 1) : null;
        $byStudent = $scores->groupBy('student_id')->map($pct);
        $byStudentSubject = $scores->groupBy(fn ($s) => $s->student_id.'|'.$s->subject_id)->map(fn ($cells) => ['subject' => $cells->first()->subject->name, 'pct' => $pct($cells)]);

        // Attendance over the four weeks to the end of this week.
        $since = $week->subWeeks(3)->toDateString();
        $until = $week->endOfWeek()->toDateString();
        $attendance = AttendanceRecord::whereIn('student_id', $ids)->whereBetween('date', [$since, $until])->get()->groupBy('student_id')
            ->map(fn ($r) => ['rate' => round($r->whereIn('status', ['present', 'late'])->count() / max(1, $r->count()) * 100), 'absent' => $r->where('status', 'absent')->count()]);

        // Practice quizzes over the same four weeks.
        $practice = CbtAttempt::with('test.subject')->whereIn('student_id', $ids)->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $week->subWeeks(3))
            ->whereHas('test', fn ($q) => $q->where('kind', 'practice'))->get();
        $practiceByStudent = $practice->groupBy('student_id')->map(fn ($a) => round($a->avg('percent'), 1));

        $previous = Term::where('starts_on', '<', $term->starts_on)->orderByDesc('starts_on')->first();
        $lastTerm = $previous ? ResultSummary::where('term_id', $previous->id)->whereIn('student_id', $ids)->pluck('average', 'student_id') : collect();

        $atRisk = [];
        foreach ($enrolments as $studentId => $enrolment) {
            $reasons = [];
            $points = 0;
            $avg = $byStudent[$studentId] ?? null;
            if ($avg !== null && $avg < 40) {
                $points += 3;
                $reasons[] = "CA average {$avg}%";
            } elseif ($avg !== null && $avg < self::WEAK) {
                $points += 2;
                $reasons[] = "CA average {$avg}%";
            }
            $before = isset($lastTerm[$studentId]) ? (float) $lastTerm[$studentId] : null;
            if ($avg !== null && $before !== null && $before - $avg >= 10) {
                $points += 2;
                $reasons[] = 'down '.round($before - $avg).' points on last term';
            }
            $att = $attendance[$studentId] ?? null;
            if ($att && $att['rate'] < 80) {
                $points += 2;
                $reasons[] = "attendance {$att['rate']}%";
            } elseif ($att && $att['rate'] < 90) {
                $points += 1;
                $reasons[] = "attendance {$att['rate']}%";
            }
            $quiz = $practiceByStudent[$studentId] ?? null;
            if ($quiz !== null && $quiz < 40) {
                $points += 1;
                $reasons[] = "practice quizzes {$quiz}%";
            }
            $weak = $byStudentSubject->filter(fn ($v, $key) => str_starts_with($key, $studentId.'|') && $v['pct'] !== null && $v['pct'] < 40)->pluck('subject');
            if ($weak->count() >= 3) {
                $points += 1;
                $reasons[] = $weak->count().' subjects below 40%';
            }

            if ($points >= self::RISK_THRESHOLD) {
                $atRisk[] = [
                    'student' => $enrolment->student->ulid, 'name' => $enrolment->student->fullName(), 'arm' => $enrolment->classArm->label(),
                    'points' => $points, 'reasons' => $reasons, 'average' => $avg, 'last_term' => $before,
                    'attendance' => $att['rate'] ?? null, 'practice' => $quiz, 'weak_subjects' => $weak->take(4)->values()->all(),
                ];
            }
        }
        usort($atRisk, fn ($a, $b) => [$b['points'], $a['average'] ?? 100] <=> [$a['points'], $b['average'] ?? 100]);

        // Weak subjects: class and subject pairs averaging under 50% with enough scored students.
        $weakSubjects = $byStudentSubject->map(fn ($v, $key) => $v + ['student' => (int) explode('|', $key)[0]])
            ->filter(fn ($v) => $v['pct'] !== null && $enrolments->has($v['student']))
            ->groupBy(fn ($v) => $enrolments[$v['student']]->class_arm_id.'|'.$v['subject'])
            ->filter(fn ($rows) => $rows->count() >= 3)
            ->map(fn ($rows) => ['arm' => $enrolments[$rows->first()['student']]->classArm->label(), 'subject' => $rows->first()['subject'],
                'average' => round($rows->avg('pct'), 1), 'below' => $rows->where('pct', '<', self::WEAK)->count(), 'students' => $rows->count()])
            ->filter(fn ($r) => $r['average'] < self::WEAK)
            ->sortBy('average')->values()->take(12)->all();

        $subjects = $byStudentSubject->groupBy('subject')->map(fn ($rows, $name) => ['subject' => $name, 'average' => round($rows->avg('pct'), 1), 'students' => $rows->count()])
            ->sortBy('average')->values()->all();

        $practiceSubjects = $practice->groupBy(fn ($a) => $a->test->subject->name ?? 'Other')
            ->map(fn ($a, $name) => ['subject' => $name, 'average' => round($a->avg('percent'), 1), 'attempts' => $a->count()])->sortBy('average')->values()->all();

        return [
            'week' => $week->toDateString(),
            'students' => $enrolments->count(),
            'scored' => $byStudent->count(),
            'school_average' => $byStudent->isEmpty() ? null : round($byStudent->avg(), 1),
            'attendance_rate' => $attendance->isEmpty() ? null : round($attendance->avg('rate')),
            'practice_average' => $practice->isEmpty() ? null : round($practice->avg('percent'), 1),
            'at_risk' => array_slice($atRisk, 0, 40),
            'at_risk_total' => count($atRisk),
            'weak_subjects' => $weakSubjects,
            'subjects' => $subjects,
            'practice_subjects' => $practiceSubjects,
        ];
    }

    /** @return array{0: string, 1: string} the summary and who wrote it */
    private function summarise(array $data, Term $term): array
    {
        $pseudonyms = new Pseudonyms; // real names stay here
        $material = json_encode([
            'term' => $term->label(), 'week_starting' => $data['week'], 'students' => $data['students'],
            'school_ca_average' => $data['school_average'], 'attendance_rate_last_4_weeks' => $data['attendance_rate'], 'practice_quiz_average' => $data['practice_average'],
            'students_at_risk' => $data['at_risk_total'],
            'top_at_risk' => collect($data['at_risk'])->take(8)->map(fn ($r) => ['class' => $r['arm'], 'name' => $pseudonyms->for($r['name']), 'reasons' => $r['reasons']])->all(),
            'weak_class_subjects' => collect($data['weak_subjects'])->take(8)->all(),
            'weakest_subjects_school_wide' => collect($data['subjects'])->take(4)->all(),
            'practice_by_subject' => collect($data['practice_subjects'])->take(4)->all(),
        ], JSON_PRETTY_PRINT);

        $instructions = <<<'TXT'
You write a short weekly briefing for the principal of a Nigerian school, from the figures provided.
- Plain British English, warm and direct. No more than 170 words. No headings, no markdown tables.
- Start with one sentence on the overall picture. Then name the students most in need of help with their class and the main reason, then the weak class subjects.
- End with two or three practical actions for next week (e.g. extra lessons, a call to parents, a practice quiz on a topic).
- Use only the figures given. Do not invent names, numbers or causes. If there is little data, say so briefly.
TXT;
        $instructions .= "\n- ".Pseudonyms::INSTRUCTION;

        try {
            $text = $pseudonyms->restore($this->model->write($instructions, $material));
            if ($text) {
                return [mb_substr($text, 0, 2000), mb_substr($this->model->name(), 0, 20)];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return [$this->ruleSummary($data), 'rules'];
    }

    private function ruleSummary(array $data): string
    {
        if ($data['scored'] === 0 && $data['attendance_rate'] === null) {
            return 'Not enough data yet this term. Insights appear once teachers start entering CA scores and taking attendance.';
        }
        $lines = [];
        $lines[] = 'CA average so far is '.($data['school_average'] ?? '—').'% across '.$data['scored'].' students'
            .($data['attendance_rate'] !== null ? ', with attendance at '.$data['attendance_rate'].'% over the last four weeks.' : '.');
        if ($data['at_risk_total'] > 0) {
            $names = collect($data['at_risk'])->take(3)->map(fn ($r) => "{$r['name']} ({$r['arm']}: ".implode(', ', array_slice($r['reasons'], 0, 2)).')')->implode('; ');
            $lines[] = $data['at_risk_total'].' '.str('student')->plural($data['at_risk_total']).' need attention, led by '.$names.'.';
        } else {
            $lines[] = 'No student meets the at-risk threshold this week.';
        }
        if ($data['weak_subjects']) {
            $lines[] = 'Weakest class subjects: '.collect($data['weak_subjects'])->take(3)->map(fn ($w) => "{$w['subject']} in {$w['arm']} ({$w['average']}%)")->implode(', ').'.';
        }
        $lines[] = 'Suggested next steps: speak with the class teachers of the students listed, invite their parents in, and set a practice quiz on the weakest topics.';

        return implode(' ', $lines);
    }
}
