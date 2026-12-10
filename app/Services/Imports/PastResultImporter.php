<?php

namespace App\Services\Imports;

use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\Enrollment;
use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Services\Results\ResultCalculator;
use Illuminate\Support\Collection;

/**
 * Earlier terms' results from the old system, so third-term reports, the
 * year's average and promotion are complete. One row per student, term and
 * subject: CA and exam. The CA is shared across the section's CA columns in
 * proportion to their marks. Each class's results for an imported term are
 * worked out (totals, grades, positions) and published as history.
 */
class PastResultImporter extends Importer
{
    /** @var array<string, array{term: Term, arm: ClassArm}> */
    private array $touched = [];

    private array $seen = [];

    public function __construct(private ResultCalculator $calculator) {}

    public function label(): string
    {
        return 'Past results';
    }

    public function headings(): array
    {
        return ['admission_no', 'term', 'subject', 'ca', 'exam'];
    }

    public function examples(): array
    {
        return [['DAA/2026/0001', '1', 'Mathematics', '32', '51'], ['DAA/2026/0001', '1', 'English Studies', '28', '47']];
    }

    protected function rules(): array
    {
        return [
            'admission_no' => ['required', 'max:40'],
            'term' => ['required', 'integer', 'between:1,3'],
            'subject' => ['required', 'max:80'],
            'ca' => ['required', 'numeric', 'min:0', 'max:100'],
            'exam' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /** Terms of the current session before the current term. */
    private function term(int $number): ?Term
    {
        $current = Term::current();

        return $current ? Term::where('academic_session_id', $current->academic_session_id)->where('number', $number)->where('number', '<', $current->number)->first() : null;
    }

    private function subject(string $name): ?Subject
    {
        return Subject::whereRaw('lower(name) = ?', [mb_strtolower($name)])->orWhereRaw('lower(code) = ?', [mb_strtolower($name)])->first();
    }

    protected function check(array $row, int $line): array
    {
        $student = Student::where('admission_no', $row['admission_no'])->first();
        $term = $this->term((int) $row['term']);
        $subject = $this->subject($row['subject']);
        $errors = array_values(array_filter([
            $student ? null : "No student has admission number {$row['admission_no']}.",
            $term ? null : "Term {$row['term']} must be an earlier term of this session (the current term is entered on the score sheets).",
            $subject ? null : "No subject called {$row['subject']}. Use the name or code from Setup.",
        ]));
        if ($errors) {
            return $errors;
        }

        $arm = Enrollment::with('classArm.schoolClass.section.components')->where(['student_id' => $student->id, 'academic_session_id' => $term->academic_session_id])->first()?->classArm;
        if (! $arm) {
            return ["{$row['admission_no']} is not in a class this session."];
        }
        [$cas, $exam] = $this->columns($arm);
        if (! $exam || $cas->isEmpty()) {
            return ["{$arm->schoolClass->name} has no CA and exam columns (set them in Setup > Sections)."];
        }
        $caMax = (float) $cas->sum('max_score');
        if ($row['ca'] > $caMax) {
            $errors[] = "CA {$row['ca']} is more than the {$caMax} marks CA is worth in {$arm->schoolClass->name}.";
        }
        if ($row['exam'] > $exam->max_score) {
            $errors[] = "Exam {$row['exam']} is more than the {$exam->max_score} marks the exam is worth.";
        }
        $key = $student->id.'|'.$term->id.'|'.$subject->id;
        if (isset($this->seen[$key])) {
            $errors[] = "{$row['admission_no']} has {$subject->name} for term {$row['term']} more than once.";
        }
        $this->seen[$key] = true;

        return $errors;
    }

    /** @return array{0: Collection<int, AssessmentComponent>, 1: ?AssessmentComponent} */
    private function columns(ClassArm $arm): array
    {
        $components = $arm->schoolClass->section->components->sortBy('sort');

        return [$components->where('is_exam', false)->values(), $components->firstWhere('is_exam', true)];
    }

    protected function save(array $row): void
    {
        $student = Student::where('admission_no', $row['admission_no'])->firstOrFail();
        $term = $this->term((int) $row['term']);
        $subject = $this->subject($row['subject']);
        $arm = Enrollment::with('classArm.schoolClass.section.components')->where(['student_id' => $student->id, 'academic_session_id' => $term->academic_session_id])->firstOrFail()->classArm;
        [$cas, $exam] = $this->columns($arm);

        // Share the CA across its columns by their weight, to one decimal; the last takes what is left.
        $caMax = (float) $cas->sum('max_score');
        $left = (float) $row['ca'];
        $values = [];
        foreach ($cas as $i => $component) {
            $value = $i === $cas->count() - 1 ? round($left, 1) : round($row['ca'] * $component->max_score / $caMax, 1);
            $values[$component->id] = min($value, (float) $component->max_score);
            $left -= $values[$component->id];
        }
        $values[$exam->id] = (float) $row['exam'];

        foreach ($values as $componentId => $value) {
            Score::updateOrCreate(
                ['term_id' => $term->id, 'class_arm_id' => $arm->id, 'subject_id' => $subject->id, 'student_id' => $student->id, 'assessment_component_id' => $componentId],
                ['value' => $value, 'entered_by' => auth()->id()],
            );
        }
        $this->touched[$term->id.'|'.$arm->id] = ['term' => $term, 'arm' => $arm];
    }

    public function run(Collection $rows): int
    {
        $count = parent::run($rows);
        foreach ($this->touched as ['term' => $term, 'arm' => $arm]) {
            $this->calculator->compute($term, $arm);
            ResultPublication::for($term, $arm)->update(['status' => 'published', 'published_by' => auth()->id(), 'published_at' => now()]);
        }

        return $count;
    }
}
