<?php

namespace Database\Seeders;

use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Services\Cbt\CbtEngine;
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
    }
}
