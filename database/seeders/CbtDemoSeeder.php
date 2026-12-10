<?php

namespace Database\Seeders;

use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\LessonNote;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\Assistant\Llm\ModelTurn;
use App\Services\Cbt\CbtEngine;
use App\Services\Cbt\WeeklyPractice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/** A JSS maths question bank, one finished test with results and one open today. */
class CbtDemoSeeder extends Seeder
{
    public function run(): void
    {
        $a = TeacherAssignment::with(['classArm.schoolClass.section.components', 'staff'])->whereHas('subject', fn ($q) => $q->where('name', 'Mathematics'))
            ->whereHas('classArm.schoolClass', fn ($q) => $q->where('name', 'like', 'JSS%'))->whereHas('staff', fn ($q) => $q->whereNotNull('user_id'))->first();
        if (! $a) {
            return;
        }
        $engine = app(CbtEngine::class);
        $bank = <<<'TXT'
1. What is 3/4 as a decimal?
A. 0.34
B. 0.75 *
C. 0.43
D. 7.5
2. Simplify 12/18.
A. 2/3 *
B. 3/4
C. 6/9
D. 4/6
3. What is 15% of 200?
A. 15
B. 20
C. 30 *
D. 35
4. Which of these is a prime number?
A. 21
B. 27
C. 29 *
D. 33
5. Round 4.567 to two decimal places.
A. 4.56
B. 4.57 *
C. 4.6
D. 4.5
6. What is the LCM of 4 and 6?
A. 2
B. 10
C. 12 *
D. 24
7. Solve: x + 7 = 15
A. 7
B. 8 *
C. 22
D. 9
8. How many sides has a hexagon?
A. 5
B. 6 *
C. 7
D. 8
9. What is 2³?
A. 6
B. 8 *
C. 9
D. 5
10. The sum of angles in a triangle is
A. 90°
B. 180° *
C. 270°
D. 360°
11. Convert 0.2 to a fraction.
A. 1/2
B. 1/5 *
C. 2/5
D. 1/20
12. What is the HCF of 12 and 30?
A. 3
B. 6 *
C. 12
D. 60
13. A shirt costs ₦2,500. With 10% off, it costs
A. ₦2,250 *
B. ₦2,400
C. ₦2,000
D. ₦250
14. What is the value of 7 × 8?
A. 54
B. 56 *
C. 58
D. 64
15. Which is the largest?
A. 0.5
B. 0.45
C. 0.505 *
D. 0.499
TXT;
        $class = $a->classArm->schoolClass;
        $ids = collect($engine->parse($bank)['questions'])->map(fn ($q) => CbtQuestion::create($q + ['subject_id' => $a->subject_id, 'school_class_id' => $class->id,
            'topic' => 'Number and numeration', 'created_by' => $a->staff->user_id])->id)->all();
        $ca1 = $class->section?->components->where('is_exam', false)->sortBy('sort')->first();
        $term = Term::current();

        $past = CbtTest::create(['term_id' => $term->id, 'subject_id' => $a->subject_id, 'school_class_id' => $class->id, 'arm_ids' => [$a->class_arm_id],
            'title' => 'Number and numeration quiz', 'duration_minutes' => 20, 'opens_at' => now()->subDays(3)->setTime(8, 0), 'closes_at' => now()->subDays(3)->setTime(12, 0),
            'question_ids' => $ids, 'question_count' => 10, 'assessment_component_id' => $ca1?->id, 'created_by' => $a->staff->user_id]);
        $engine->publish($past);
        $past->attempts()->get()->each(function ($attempt, $i) use ($engine) {
            if ($i % 9 === 8) {
                return; // absent
            }
            $engine->start($attempt);
            $attempt = $attempt->fresh();
            $key = CbtQuestion::whereIn('id', $attempt->question_order)->pluck('answer', 'id');
            $skill = [0.9, 0.75, 0.6, 0.5, 0.85, 0.4, 0.7][$i % 7];
            $answers = collect($attempt->question_order)->mapWithKeys(fn ($qid, $n) => [$qid => (($n * 37 + $i * 11) % 100) / 100 < $skill ? $key[$qid] : ($key[$qid] + 1) % 4])->all();
            $attempt->update(['answers' => $answers, 'started_at' => now()->subDays(3)->setTime(9, 0), 'ends_at' => now()->subDays(3)->setTime(9, 20)]);
            $engine->submit($attempt);
            $attempt->update(['submitted_at' => now()->subDays(3)->setTime(9, 14 + $i % 6)]);
        });
        $past->update(['status' => 'closed']);

        $open = CbtTest::create(['term_id' => $term->id, 'subject_id' => $a->subject_id, 'school_class_id' => $class->id, 'arm_ids' => [$a->class_arm_id],
            'title' => 'First CA test: Mathematics', 'instructions' => 'Answer all questions. You can change an answer until you submit.', 'duration_minutes' => 30,
            'opens_at' => now()->startOfDay(), 'closes_at' => now()->addDays(2)->endOfDay(), 'question_ids' => $ids, 'question_count' => 15,
            'assessment_component_id' => $ca1?->id, 'created_by' => $a->staff->user_id]);
        $engine->publish($open);

        $this->practice($a, $engine);
    }

    /** Weekly practice: last week's quiz done by most of the class, this week's drafted and waiting for review. */
    private function practice(TeacherAssignment $a, CbtEngine $engine): void
    {
        $sets = [
            'Fractions: addition and subtraction' => [
                ['What is 1/2 + 1/4?', ['3/4', '2/6', '1/8', '2/4'], 'Write 1/2 as 2/4, then add: 2/4 + 1/4 = 3/4.', 'easy'],
                ['What is 2/3 − 1/6?', ['1/2', '1/3', '1/6', '3/6'], '2/3 = 4/6, and 4/6 − 1/6 = 3/6, which simplifies to 1/2.', 'medium'],
                ['Which is the lowest common denominator of 1/4 and 1/6?', ['12', '24', '10', '6'], '12 is the smallest number both 4 and 6 divide into.', 'easy'],
                ['Amaka ate 3/8 of a cake and Tunde ate 1/4. What fraction did they eat altogether?', ['5/8', '4/12', '4/8', '1/2'], '1/4 = 2/8, so 3/8 + 2/8 = 5/8.', 'medium'],
                ['What is 1 1/2 + 2 1/3?', ['3 5/6', '3 2/5', '3 1/6', '4 1/6'], 'Add the wholes (3), then 1/2 + 1/3 = 3/6 + 2/6 = 5/6.', 'hard'],
                ['What is 5/6 − 1/2?', ['1/3', '4/4', '2/3', '1/6'], '1/2 = 3/6, so 5/6 − 3/6 = 2/6 = 1/3.', 'medium'],
                ['A rope is 3/4 m long. 1/3 m is cut off. How much is left?', ['5/12 m', '2/1 m', '1/2 m', '2/12 m'], '3/4 = 9/12 and 1/3 = 4/12, so 9/12 − 4/12 = 5/12.', 'hard'],
                ['Which fraction is equal to 2/4?', ['1/2', '2/8', '4/2', '1/4'], 'Divide top and bottom by 2: 2/4 = 1/2.', 'easy'],
            ],
            'Percentages' => [
                ['What is 25% of 80?', ['20', '25', '40', '8'], '25% is a quarter, and a quarter of 80 is 20.', 'easy'],
                ['Write 3/5 as a percentage.', ['60%', '35%', '30%', '53%'], '3/5 = 6/10 = 60/100 = 60%.', 'easy'],
                ['A ₦4,000 bag is reduced by 15%. What is the new price?', ['₦3,400', '₦3,600', '₦3,850', '₦600'], '15% of ₦4,000 is ₦600, and ₦4,000 − ₦600 = ₦3,400.', 'medium'],
                ['Chidi scored 36 out of 40. What percentage is that?', ['90%', '36%', '85%', '94%'], '36 ÷ 40 = 0.9, and 0.9 × 100 = 90%.', 'medium'],
                ['Which is greater: 45% of 200 or 50% of 170?', ['45% of 200', '50% of 170', 'They are equal', 'Cannot tell'], '45% of 200 = 90 and 50% of 170 = 85, so 90 is greater.', 'hard'],
                ['Write 0.07 as a percentage.', ['7%', '70%', '0.7%', '0.07%'], 'Multiply by 100: 0.07 × 100 = 7%.', 'easy'],
            ],
        ];
        $model = new class($sets) implements AssistantModel
        {
            public function __construct(private array $sets) {}

            private function answer(string $material): string
            {
                foreach ($this->sets as $topic => $rows) {
                    if (str_contains($material, 'Topic: '.$topic)) {
                        return json_encode(['questions' => array_map(fn ($r) => ['question' => $r[0], 'options' => $r[1], 'answer' => 0, 'explanation' => $r[2], 'difficulty' => $r[3]], $rows),
                            'sources' => ['https://nerdc.gov.ng/curriculum/basic-mathematics', 'https://www.bbc.co.uk/bitesize/topics/zhdwxnb']]);
                    }
                }

                return '{}';
            }

            public function turn(string $system, array $messages, array $tools): ModelTurn
            {
                throw new \LogicException('not used');
            }

            public function write(string $instructions, string $material): ?string
            {
                return $this->answer($material);
            }

            public function research(string $instructions, string $material, int $searches = 5): ?string
            {
                return $this->answer($material);
            }

            public function name(): string
            {
                return 'demo';
            }
        };
        app()->instance(AssistantModel::class, $model);
        try {
            $practice = app(WeeklyPractice::class);
            $tz = config('figureedu.timezone');
            $thisWeek = CarbonImmutable::now($tz)->startOfWeek();
            $note = fn (string $topic, CarbonImmutable $week) => LessonNote::create([
                'staff_id' => $a->staff_id, 'school_class_id' => $a->classArm->school_class_id, 'subject_id' => $a->subject_id,
                'week_starting' => $week->toDateString(), 'topic' => $topic, 'objectives' => 'Pupils should be able to work with '.strtolower($topic).'.',
                'content' => 'Introduction, worked examples on the board, class exercise and homework on '.strtolower($topic).'.',
                'status' => 'approved', 'reviewed_at' => now(),
            ]);

            // Options are written with the right answer first; shuffle them so the key is not always A.
            $last = $practice->forNote($note('Fractions: addition and subtraction', $thisWeek->subWeek()));
            CbtQuestion::whereIn('id', $last->question_ids)->get()->each(function (CbtQuestion $q, $i) {
                $shift = $i % 4;
                $q->update(['options' => array_merge(array_slice($q->options, $shift), array_slice($q->options, 0, $shift)), 'answer' => (4 - $shift) % 4]);
            });
            $last->update(['opens_at' => $thisWeek->subWeek()->addDays(4)->setTime(15, 0)->utc()]);
            $practice->publish($last);
            $last->attempts()->get()->each(function ($attempt, $i) use ($engine, $thisWeek) {
                if ($i % 5 === 4) {
                    return; // didn't practise
                }
                $engine->start($attempt);
                $attempt = $attempt->fresh();
                $key = CbtQuestion::whereIn('id', $attempt->question_order)->pluck('answer', 'id');
                $skill = [0.95, 0.8, 0.6, 0.45, 0.7][$i % 5];
                $answers = collect($attempt->question_order)->mapWithKeys(fn ($qid, $n) => [$qid => (($n * 41 + $i * 13) % 100) / 100 < $skill ? $key[$qid] : ($key[$qid] + 1) % 4])->all();
                $attempt->update(['answers' => $answers]);
                $engine->submit($attempt);
                $at = $thisWeek->subWeek()->addDays(5 + $i % 2)->setTime(16 + $i % 4, 10)->utc();
                $attempt->update(['started_at' => $at, 'ends_at' => $at->addMinutes(20), 'submitted_at' => $at->addMinutes(9 + $i % 8)]);
            });

            $current = $practice->forNote($note('Percentages', $thisWeek));
            CbtQuestion::whereIn('id', $current->question_ids)->where('lesson_note_id', $current->lesson_note_id)->get()->each(function (CbtQuestion $q, $i) {
                $shift = ($i + 1) % 4;
                $q->update(['options' => array_merge(array_slice($q->options, $shift), array_slice($q->options, 0, $shift)), 'answer' => (4 - $shift) % 4]);
            });
        } finally {
            app()->forgetInstance(AssistantModel::class);
        }
    }
}
