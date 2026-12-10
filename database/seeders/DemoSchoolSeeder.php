<?php

namespace Database\Seeders;

use App\Events\PaymentReceived;
use App\Models\AcademicSession;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\Broadcast;
use App\Models\ClassArm;
use App\Models\Department;
use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\LessonNote;
use App\Models\Message;
use App\Models\Payment;
use App\Models\SchemeOfWork;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Score;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentRecorder;
use App\Services\People\NumberGenerator;
use App\Services\People\StaffRegistrar;
use App\Services\People\StudentRegistrar;
use App\Services\Results\ResultCalculator;
use App\Services\StandardStructure;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

/**
 * Demo Academy Abuja: 450 students from Creche to SSS 3, staff with logins
 * and subject assignments, parents shared between siblings. Deterministic
 * (seeded random), so the same data comes out every time.
 */
class DemoSchoolSeeder extends Seeder
{
    public const FIRST_MALE = ['Chukwuemeka', 'Oluwaseun', 'Ibrahim', 'Tunde', 'Ifeanyi', 'Musa', 'Babatunde', 'Chinedu', 'Emeka', 'Abdullahi', 'Olumide', 'Kelechi', 'Segun', 'Usman', 'Obinna', 'Ayodeji', 'Sani', 'Nnamdi', 'Femi', 'Yakubu', 'Daniel', 'David', 'Samuel', 'Joshua', 'Michael', 'Victor', 'Somtochukwu', 'Ebuka', 'Damilola', 'Aliyu', 'Tobiloba', 'Chidera', 'Kayode', 'Bashir', 'Ikechukwu', 'Gbenga', 'Uchenna', 'Hassan', 'Toluwani', 'Jesse'];

    public const FIRST_FEMALE = ['Chiamaka', 'Adaeze', 'Fatima', 'Funmilayo', 'Ngozi', 'Aisha', 'Temitope', 'Chioma', 'Zainab', 'Oluwakemi', 'Amaka', 'Hadiza', 'Yetunde', 'Nkechi', 'Bukola', 'Halima', 'Ifeoma', 'Folake', 'Amina', 'Ebere', 'Esther', 'Grace', 'Blessing', 'Precious', 'Favour', 'Deborah', 'Mercy', 'Chinonso', 'Oyinkansola', 'Maryam', 'Ijeoma', 'Titilayo', 'Khadija', 'Obiageli', 'Morenike', 'Rukayat', 'Somkenechi', 'Eniola', 'Hauwa', 'Princess'];

    public const SURNAMES = ['Okafor', 'Adeyemi', 'Bello', 'Okeke', 'Abubakar', 'Nwosu', 'Ogunleye', 'Eze', 'Mohammed', 'Adebayo', 'Obi', 'Lawal', 'Chukwu', 'Olawale', 'Ibrahim', 'Nwankwo', 'Balogun', 'Uche', 'Danjuma', 'Akinola', 'Okonkwo', 'Ogundipe', 'Yusuf', 'Onyekachi', 'Fashola', 'Ugwu', 'Suleiman', 'Ojo', 'Anyanwu', 'Adekunle', 'Garba', 'Ezeh', 'Oyelaran', 'Nnaji', 'Shehu', 'Ajayi', 'Okoro', 'Afolabi', 'Umar', 'Igwe', 'Bakare', 'Odum', 'Salami', 'Agu', 'Tijani'];

    public const STREETS = ['Gwarinpa', 'Wuse 2', 'Maitama', 'Garki', 'Jabi', 'Utako', 'Kubwa', 'Lugbe', 'Asokoro', 'Life Camp', 'Katampe', 'Apo', 'Lokogoma', 'Dawaki'];

    public function run(): void
    {
        mt_srand(2026);
        $school = School::where('slug', 'demo')->firstOrFail();
        $context = app(CurrentSchool::class);

        $context->run($school, function () use ($school) {
            DB::transaction(function () use ($school) {
                $school->putSettings(['admission_prefix' => 'DAA']);

                // Creche and nursery one arm; primary to SSS two arms.
                app(StandardStructure::class)->apply(array_keys(StandardStructure::SECTIONS), ['A', 'B'], 2026);
                foreach (SchoolClass::whereHas('section', fn ($q) => $q->whereIn('code', ['creche', 'nursery']))->get() as $class) {
                    $class->arms()->where('name', 'B')->delete();
                }

                $staff = $this->seedStaff();
                $this->assignTeachers($staff);
                $this->seedStudents();
                $this->seedScores();
                // Receipts for the seeded payments are not sent; a sample is logged below.
                Event::fakeFor(fn () => $this->seedFees(), [PaymentReceived::class]);
                // Spread the demo payments over the weeks since term began, a few today.
                $start = Term::current()->starts_on;
                foreach (Payment::where('status', 'successful')->orderBy('id')->get() as $i => $payment) {
                    $when = $i % 40 === 0 ? now()->subHours(mt_rand(1, 3)) : $start->copy()->addDays(mt_rand(0, max(1, (int) $start->diffInDays(today()) - 1)))->setTime(mt_rand(8, 16), mt_rand(0, 59));
                    $payment->forceFill(['paid_at' => $when, 'created_at' => $when])->saveQuietly();
                }
                $this->seedEngagement();

                // Local demo only: every staff login uses the demo password.
                User::whereNotNull('email')->where('email', 'like', '%@demo.test')
                    ->update(['password' => Hash::make('password123')]);
            });
        });
    }

    /** @return array<string, Staff> */
    private function seedStaff(): array
    {
        $registrar = app(StaffRegistrar::class);
        Department::createDefaults();
        Department::create(['name' => 'Arts and Sports', 'code' => 'ART', 'kind' => 'academic', 'description' => 'Creative arts, music and physical education.']);
        $aliases = ['Arts' => 'Arts and Sports', 'Sports' => 'Arts and Sports', 'Early years and primary' => 'Early Years and Primary',
            'Transport' => 'Facilities and Support', 'Facilities' => 'Facilities and Support', 'Store' => 'Facilities and Support'];
        $dept = fn (string $name) => Department::where('name', $aliases[$name] ?? $name)->value('id');
        $make = function (string $title, string $first, string $last, string $job, string $department, array $roles = []) use ($registrar, $dept) {
            $email = strtolower($first.'.'.$last).'@demo.test';

            return $registrar->register([
                'title' => $title, 'first_name' => $first, 'last_name' => $last,
                'gender' => in_array($title, ['Mrs.', 'Miss', 'Ms.']) ? 'female' : 'male',
                'phone' => '080'.str_pad((string) mt_rand(10000000, 99999999), 8, '0', STR_PAD_LEFT),
                'email' => $email, 'job_title' => $job, 'department_id' => $dept($department), 'employment_type' => 'full_time',
                'started_on' => now()->subYears(mt_rand(1, 12))->startOfMonth()->toDateString(),
                'qualifications' => $department === 'Finance' ? 'B.Sc Accounting, ICAN' : 'B.Ed, PGDE', 'trcn_number' => $department === 'Finance' ? null : 'TRCN/'.mt_rand(100000, 999999),
            ], $roles, invite: false);
        };

        // Link the seeded proprietor, principal, bursar and admin logins to staff records.
        $leaders = [
            ['Chief', 'Adaeze', 'Okafor', 'Proprietor', 'Management', 'proprietor@demo.test'],
            ['Mr.', 'Emeka', 'Nwosu', 'Principal', 'Management', 'principal@demo.test'],
            ['Mrs.', 'Halima', 'Bello', 'Bursar', 'Finance', 'bursar@demo.test'],
            ['Miss', 'Funke', 'Adeyemi', 'Admin Officer', 'Administration', 'admin@demo.test'],
        ];
        foreach ($leaders as [$title, $first, $last, $job, $department, $email]) {
            $member = Staff::create(['staff_no' => app(NumberGenerator::class)->staffNo(),
                'title' => $title, 'first_name' => $first, 'last_name' => $last, 'job_title' => $job, 'department_id' => $dept($department),
                'email' => $email, 'employment_type' => 'full_time', 'started_on' => '2018-09-03']);
            $member->user()->associate(User::where('email', $email)->first())->save();
        }

        $teachers = [];
        $specs = [
            // key => [title, first, last, job, department]
            'eng' => ['Mrs.', 'Blessing', 'Adebayo', 'English Teacher', 'Languages'],
            'eng2' => ['Mr.', 'Kunle', 'Ajayi', 'English Teacher', 'Languages'],
            'math' => ['Mr.', 'Obinna', 'Eze', 'Mathematics Teacher', 'Sciences'],
            'math2' => ['Mrs.', 'Hauwa', 'Garba', 'Mathematics Teacher', 'Sciences'],
            'bio' => ['Dr.', 'Ngozi', 'Okeke', 'Biology Teacher', 'Sciences'],
            'chem' => ['Mr.', 'Sani', 'Umar', 'Chemistry Teacher', 'Sciences'],
            'phy' => ['Mr.', 'Femi', 'Ogundipe', 'Physics Teacher', 'Sciences'],
            'basic' => ['Mrs.', 'Amaka', 'Nwankwo', 'Basic Science Teacher', 'Sciences'],
            'social' => ['Mr.', 'Yakubu', 'Danjuma', 'Social Studies Teacher', 'Humanities'],
            'econ' => ['Mrs.', 'Folake', 'Balogun', 'Economics Teacher', 'Humanities'],
            'gov' => ['Mr.', 'Ikechukwu', 'Igwe', 'Government Teacher', 'Humanities'],
            'lit' => ['Miss', 'Oyinkansola', 'Fashola', 'Literature Teacher', 'Languages'],
            'crs' => ['Mrs.', 'Esther', 'Okoro', 'CRS Teacher', 'Humanities'],
            'irs' => ['Mal.', 'Bashir', 'Suleiman', 'IRS Teacher', 'Humanities'],
            'ict' => ['Mr.', 'Tobiloba', 'Afolabi', 'ICT Teacher', 'Sciences'],
            'arts' => ['Mrs.', 'Ijeoma', 'Anyanwu', 'Creative Arts Teacher', 'Arts'],
            'bus' => ['Mr.', 'Gbenga', 'Bakare', 'Business Studies Teacher', 'Humanities'],
            'agric' => ['Mr.', 'Musa', 'Yusuf', 'Agricultural Science Teacher', 'Sciences'],
            'french' => ['Mrs.', 'Morenike', 'Salami', 'French Teacher', 'Languages'],
            'lang' => ['Mrs.', 'Chinonso', 'Agu', 'Nigerian Language Teacher', 'Languages'],
            'phe' => ['Mr.', 'Daniel', 'Odum', 'PHE Teacher', 'Sports'],
            'acct' => ['Mrs.', 'Titilayo', 'Ojo', 'Accounting Teacher', 'Humanities'],
            'geo' => ['Mr.', 'Kayode', 'Akinola', 'Geography Teacher', 'Humanities'],
        ];
        foreach ($specs as $key => [$title, $first, $last, $job, $deptName]) {
            $teachers[$key] = $make($title, $first, $last, $job, $deptName, ['subject_teacher']);
        }

        // Class teachers for Creche to Primary teach most subjects in their own arm.
        $early = ['Mrs. Grace Chukwu', 'Mrs. Mercy Lawal', 'Miss Precious Uche', 'Mrs. Rukayat Tijani',
            'Mrs. Ebere Ugwu', 'Mrs. Khadija Shehu', 'Miss Deborah Olawale', 'Mrs. Obiageli Nnaji',
            'Mr. Victor Ezeh', 'Mrs. Favour Obi', 'Mrs. Hadiza Mohammed', 'Mr. Samuel Agu', 'Mrs. Eniola Oyelaran',
            'Mrs. Somkenechi Igwe', 'Mr. Jesse Okonkwo', 'Mrs. Yetunde Adekunle'];
        foreach ($early as $i => $name) {
            [$title, $first, $last] = explode(' ', $name);
            $teachers['class'.$i] = $make($title, $first, $last, 'Class Teacher', 'Early years and primary', ['class_teacher', 'subject_teacher']);
        }

        // The finance team: finance manager (head), accountant and cashier, alongside the bursar.
        $financeHead = $make('Mr.', 'Chinedu', 'Okonkwo', 'Finance Manager', 'Finance', ['finance_manager']);
        $make('Mrs.', 'Bisi', 'Adewale', 'Accountant', 'Finance', ['accountant']);
        $make('Miss', 'Zainab', 'Musa', 'Cashier', 'Finance', ['cashier']);

        // Department heads.
        $heads = ['Management' => 'Adaeze', 'Finance' => null, 'Administration' => 'Funke', 'Sciences' => 'Obinna', 'Languages' => 'Blessing',
            'Humanities' => 'Folake', 'Arts and Sports' => 'Ijeoma', 'Early Years and Primary' => 'Grace'];
        foreach ($heads as $name => $first) {
            $head = $first ? Staff::where('first_name', $first)->first() : $financeHead;
            Department::where('name', $name)->update(['head_staff_id' => $head?->id]);
        }

        // Non-teaching staff. The storekeeper and the bus crew have logins.
        $loginRoles = ['Storekeeper' => ['storekeeper'], 'Driver' => ['bus_crew'], 'Bus escort' => ['bus_crew']];
        foreach ([['Mr.', 'Aliyu', 'Shehu', 'Driver', 'Transport'], ['Mr.', 'Ibrahim', 'Danladi', 'Driver', 'Transport'],
            ['Mrs.', 'Comfort', 'Adah', 'Bus escort', 'Transport'], ['Mr.', 'Peter', 'Okoro', 'Security', 'Facilities'],
            ['Mrs.', 'Rose', 'Eze', 'Cleaner', 'Facilities'], ['Mr.', 'Hassan', 'Garba', 'Storekeeper', 'Store']] as [$t, $f, $l, $j, $d]) {
            $make($t, $f, $l, $j, $d, $loginRoles[$j] ?? []);
        }

        return $teachers;
    }

    /** @param array<string, Staff> $t */
    private function assignTeachers(array $t): void
    {
        $bySubject = [
            'English Studies' => 'eng', 'English Language' => 'eng2', 'Mathematics' => 'math', 'Further Mathematics' => 'math2',
            'Biology' => 'bio', 'Chemistry' => 'chem', 'Physics' => 'phy', 'Basic Science' => 'basic', 'Basic Technology' => 'phy',
            'Social and Citizenship Studies' => 'social', 'Civic Education' => 'social', 'Economics' => 'econ', 'Government' => 'gov',
            'Literature in English' => 'lit', 'Christian Religious Studies' => 'crs', 'Islamic Studies' => 'irs',
            'Digital Technologies' => 'ict', 'Data Processing' => 'ict', 'Cultural and Creative Arts' => 'arts',
            'Business Studies' => 'bus', 'Commerce' => 'bus', 'Agricultural Science' => 'agric', 'French' => 'french',
            'Nigerian Language' => 'lang', 'Physical and Health Education' => 'phe', 'Financial Accounting' => 'acct',
            'Geography' => 'geo', 'History' => 'social',
        ];

        $classTeacherIndex = 0;
        $arms = ClassArm::with('schoolClass.section', 'schoolClass.subjects')->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name]);

        foreach ($arms as $arm) {
            $code = $arm->schoolClass->section->code;
            $secondary = in_array($code, ['jss', 'sss'], true);

            if (! $secondary) {
                $teacher = $t['class'.($classTeacherIndex++ % 16)];
                $arm->update(['class_teacher_id' => $teacher->id]);
            } else {
                // A subject teacher doubles as class teacher in secondary.
                $pool = ['eng', 'math', 'bio', 'chem', 'econ', 'gov', 'lit', 'crs', 'ict', 'arts', 'bus', 'agric', 'geo', 'acct', 'basic', 'social', 'phy', 'french', 'lang', 'phe', 'math2', 'eng2'];
                $teacher = $t[$pool[$classTeacherIndex++ % count($pool)]];
                $arm->update(['class_teacher_id' => $teacher->id]);
                $teacher->user?->assignRole('class_teacher');
            }

            foreach ($arm->schoolClass->subjects as $subject) {
                $staff = $secondary || $code === 'primary' && isset($bySubject[$subject->name]) && in_array($subject->name, ['French', 'Digital Technologies', 'Physical and Health Education'], true)
                    ? ($t[$bySubject[$subject->name] ?? 'eng'] ?? null)
                    : Staff::find($arm->class_teacher_id);

                if ($staff) {
                    TeacherAssignment::create(['class_arm_id' => $arm->id, 'subject_id' => $subject->id, 'staff_id' => $staff->id]);
                }
            }
        }
    }

    private function seedStudents(): void
    {
        $registrar = app(StudentRegistrar::class);
        $session = AcademicSession::current();
        $arms = ClassArm::with('schoolClass.section')->get()->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])->values();

        // 450 students: 20 per early-years arm, the rest spread over the others.
        $early = $arms->filter(fn ($a) => in_array($a->schoolClass->section->code, ['creche', 'nursery'], true));
        $rest = $arms->diff($early)->values();
        $plan = $early->mapWithKeys(fn ($a) => [$a->id => 20])->all();
        $remaining = 450 - array_sum($plan);
        foreach ($rest as $i => $arm) {
            $plan[$arm->id] = intdiv($remaining, $rest->count()) + ($i < $remaining % $rest->count() ? 1 : 0);
        }

        $families = []; // surname => list of guardian arrays, reused for siblings
        $count = 0;

        foreach ($arms as $arm) {
            $level = $arm->schoolClass->level;
            $age = 2 + $level; // Creche ≈ 3, SSS 3 ≈ 18

            for ($n = 0; $n < $plan[$arm->id]; $n++) {
                $female = mt_rand(0, 1) === 1;
                $surname = self::SURNAMES[mt_rand(0, count(self::SURNAMES) - 1)];

                // About one in three children has a brother or sister already in school.
                $guardians = isset($families[$surname]) && mt_rand(1, 3) === 1
                    ? $families[$surname][array_rand($families[$surname])]
                    : $this->newFamily($surname);
                $families[$surname][] = $guardians;

                $registrar->register([
                    'first_name' => $this->pick($female ? self::FIRST_FEMALE : self::FIRST_MALE),
                    'middle_name' => mt_rand(0, 1) ? $this->pick($female ? self::FIRST_FEMALE : self::FIRST_MALE) : null,
                    'last_name' => $surname,
                    'gender' => $female ? 'female' : 'male',
                    'date_of_birth' => now()->setDate(2026 - $age, mt_rand(1, 12), mt_rand(1, 28))->toDateString(),
                    'address' => mt_rand(1, 60).' '.$this->pick(['Crescent', 'Street', 'Close', 'Avenue']).', '.$this->pick(self::STREETS).', Abuja',
                    'admission_no' => 'DAA/'.(2026 - min($level - 1, 5)).'/'.str_pad((string) ++$count, 4, '0', STR_PAD_LEFT),
                    'admitted_on' => (2026 - min($level - 1, 5)).'-09-08',
                    'nin' => $level >= 10 && mt_rand(0, 1) ? (string) mt_rand(10000000000, 99999999999) : null,
                ], $arm, $guardians, $session);
            }
        }
    }

    private function newFamily(string $surname): array
    {
        $father = $this->pick(self::FIRST_MALE);
        $mother = $this->pick(self::FIRST_FEMALE);
        $phone = fn () => '0'.$this->pick(['803', '806', '813', '816', '703', '706', '805', '807', '815', '905', '802', '808', '812', '701', '902']).mt_rand(1000000, 9999999);

        $family = [['name' => "Mr. {$father} {$surname}", 'phone' => $phone(), 'email' => strtolower($father.'.'.$surname).mt_rand(1, 99).'@example.com', 'relationship' => 'father']];

        if (mt_rand(1, 10) <= 7) {
            $family[] = ['name' => "Mrs. {$mother} {$surname}", 'phone' => $phone(), 'relationship' => 'mother'];
        }

        return $family;
    }

    private function pick(array $list): string
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    /** Scores for every JSS and SSS arm this term, computed but not yet approved. */
    private function seedScores(): void
    {
        $term = Term::current();
        $now = now();
        $schoolId = app(CurrentSchool::class)->id();
        $arms = ClassArm::with('schoolClass.section.components', 'schoolClass.subjects')
            ->whereHas('schoolClass.section', fn ($q) => $q->whereIn('code', ['jss', 'sss']))->get();

        foreach ($arms as $arm) {
            $studentIds = Enrollment::where(['class_arm_id' => $arm->id, 'academic_session_id' => $term->academic_session_id])->pluck('student_id');
            $rows = [];
            foreach ($studentIds as $studentId) {
                $ability = mt_rand(35, 95) / 100;
                foreach ($arm->schoolClass->subjects->take(9) as $subject) {
                    foreach ($arm->schoolClass->section->components as $c) {
                        $value = round(max(0, min((float) $c->max_score, $c->max_score * ($ability + mt_rand(-15, 15) / 100))) * 2) / 2;
                        $rows[] = ['school_id' => $schoolId, 'student_id' => $studentId, 'subject_id' => $subject->id, 'term_id' => $term->id,
                            'class_arm_id' => $arm->id, 'assessment_component_id' => $c->id, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
                    }
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                Score::insert($chunk);
            }
            app(ResultCalculator::class)->compute($term, $arm);
        }
    }

    /** Three weeks of registers and staff sign-ins, homework, leave, lesson notes and a message history. */
    private function seedEngagement(): void
    {
        $term = Term::current();
        $schoolId = app(CurrentSchool::class)->id();
        $now = now();
        $days = collect(range(1, 21))->map(fn ($i) => today()->subDays($i))
            ->filter(fn ($d) => $d->isWeekday() && $d->gte($term->starts_on))->values();

        // Student registers.
        foreach (ClassArm::with('classTeacher')->get() as $arm) {
            $ids = Enrollment::where(['class_arm_id' => $arm->id, 'academic_session_id' => $term->academic_session_id])->pluck('student_id');
            $rows = [];
            foreach ($days as $day) {
                foreach ($ids as $id) {
                    $roll = mt_rand(1, 100);
                    $rows[] = ['school_id' => $schoolId, 'student_id' => $id, 'class_arm_id' => $arm->id, 'term_id' => $term->id,
                        'date' => $day->toDateString(), 'status' => $roll <= 92 ? 'present' : ($roll <= 96 ? 'late' : ($roll <= 99 ? 'absent' : 'excused')),
                        'marked_by' => $arm->classTeacher?->user_id, 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                AttendanceRecord::insert($chunk);
            }
        }

        // Staff sign-ins.
        $staff = Staff::where('status', 'active')->get();
        $rows = [];
        foreach ($days as $day) {
            foreach ($staff as $member) {
                $late = mt_rand(1, 100) <= 8;
                $rows[] = ['school_id' => $schoolId, 'staff_id' => $member->id, 'date' => $day->toDateString(),
                    'clock_in' => $late ? '07:5'.mt_rand(0, 9) : '07:'.str_pad((string) mt_rand(5, 40), 2, '0', STR_PAD_LEFT),
                    'clock_out' => '15:'.str_pad((string) mt_rand(5, 55), 2, '0', STR_PAD_LEFT), 'status' => $late ? 'late' : 'present',
                    'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            StaffAttendance::insert($chunk);
        }

        // Homework and lesson notes from secondary subject teachers.
        $topics = ['Mathematics' => ['Fractions and decimals', 'Simultaneous equations', 'Angles in polygons'], 'English Studies' => ['Letter writing', 'Parts of speech', 'Comprehension practice'],
            'Basic Science' => ['States of matter', 'Living and non-living things', 'Energy around us'], 'Biology' => ['Cell structure', 'Nutrition in plants', 'The circulatory system']];
        $teaching = TeacherAssignment::with(['staff', 'subject', 'classArm.schoolClass'])
            ->whereHas('subject', fn ($q) => $q->whereIn('name', array_keys($topics)))->whereHas('staff', fn ($q) => $q->whereNotNull('user_id'))->get();
        $notes = 0;
        foreach ($teaching->take(14) as $i => $t) {
            $list = $topics[$t->subject->name];
            Assignment::create(['class_arm_id' => $t->class_arm_id, 'subject_id' => $t->subject_id, 'user_id' => $t->staff->user_id,
                'title' => $list[$i % 3].': exercise '.($i % 4 + 1), 'instructions' => 'Answer all questions in your exercise book. Show your working.', 'due_on' => today()->addDays($i % 5 + 1)]);
            if ($notes < 8 && ! LessonNote::where(['staff_id' => $t->staff_id, 'subject_id' => $t->subject_id, 'school_class_id' => $t->classArm->school_class_id])->exists()) {
                $status = ['approved', 'approved', 'submitted', 'submitted', 'returned', 'submitted', 'approved', 'submitted'][$notes++];
                LessonNote::create(['staff_id' => $t->staff_id, 'school_class_id' => $t->classArm->school_class_id, 'subject_id' => $t->subject_id,
                    'week_starting' => today()->startOfWeek(), 'topic' => $list[$notes % 3], 'objectives' => 'By the end of the lesson, pupils should be able to explain '.strtolower($list[$notes % 3]).'.',
                    'content' => "Introduction (10 min): recap of last week.\nPresentation (20 min): worked examples on the board.\nEvaluation (10 min): five short questions.",
                    'status' => $status, 'review_note' => $status === 'returned' ? 'Please add a class activity and the instructional materials.' : null,
                    'reviewed_at' => $status === 'submitted' ? null : $now]);
            }
        }

        // Schemes of work: two approved, one waiting for the head of department.
        $term = Term::current();
        foreach ($teaching->unique(fn ($t) => $t->classArm->school_class_id.'|'.$t->subject_id)->take(3)->values() as $i => $t) {
            $list = $topics[$t->subject->name];
            $scheme = SchemeOfWork::firstOrCreate(['term_id' => $term->id, 'school_class_id' => $t->classArm->school_class_id, 'subject_id' => $t->subject_id],
                ['staff_id' => $t->staff_id, 'status' => $i < 2 ? 'approved' : 'submitted', 'reviewed_at' => $i < 2 ? $now : null]);
            foreach (range(1, 12) as $week) {
                $topic = $week === 12 ? 'Revision and examination' : $list[($week - 1) % 3].($week > 3 ? ' (continued)' : '');
                $scheme->weeks()->firstOrCreate(['week' => $week], ['topic' => $topic, 'objectives' => 'Pupils should be able to explain and apply '.strtolower($list[($week - 1) % 3]).'.']);
            }
        }

        // Leave: two waiting for a decision, one approved.
        $teachers = Staff::whereNotNull('user_id')->whereHas('department', fn ($q) => $q->where('kind', 'academic'))->orderBy('id')->take(3)->get();
        foreach ($teachers as $i => $member) {
            LeaveRequest::create(['staff_id' => $member->id, 'type' => ['sick', 'annual', 'compassionate'][$i],
                'starts_on' => today()->addDays(3 + $i * 4), 'ends_on' => today()->addDays(4 + $i * 4), 'reason' => ['Medical appointment', 'Family event in Enugu', 'Bereavement'][$i],
                'status' => $i === 1 ? 'approved' : 'pending', 'decided_at' => $i === 1 ? $now : null]);
        }

        // Message history: a broadcast and receipts for recent payments.
        $principal = User::where('email', 'principal@demo.test')->first();
        $body = 'Dear parent, the PTA meeting holds on Saturday by 10am in the school hall. Kindly attend. Demo Academy Abuja';
        $phones = Guardian::whereHas('students', fn ($q) => $q->where('status', 'active'))->whereNotNull('phone')->pluck('phone')->unique()->values();
        $broadcast = Broadcast::create(['audience' => 'all_parents', 'channel' => 'whatsapp', 'body' => $body, 'recipients_count' => $phones->count(), 'created_by' => $principal?->id]);
        $sentAt = now()->subDays(2)->setTime(10, 0);
        foreach ($phones->chunk(200) as $chunk) {
            Message::insert($chunk->map(fn ($phone) => ['ulid' => (string) str()->ulid(), 'school_id' => $schoolId, 'channel' => 'whatsapp', 'to' => $phone, 'broadcast_id' => $broadcast->id,
                'kind' => 'broadcast', 'body' => $body, 'status' => 'sent', 'sent_at' => $sentAt, 'created_at' => $sentAt, 'updated_at' => $sentAt])->all());
        }
        foreach (Payment::with('student.guardians')->where('status', 'successful')->latest('id')->take(25)->get() as $payment) {
            $guardian = $payment->student->guardians->first();
            if ($guardian?->phone) {
                Message::create(['channel' => 'whatsapp', 'to' => $guardian->phone, 'guardian_id' => $guardian->id, 'student_id' => $payment->student_id, 'kind' => 'receipt',
                    'body' => 'Payment received: '.Money::format($payment->amount_kobo).' for '.$payment->student->first_name.'. Receipt '.$payment->receipt_no.'. Thank you.',
                    'status' => 'sent', 'sent_at' => $payment->paid_at]);
            }
        }
    }

    /** Fee items and structure for this term, invoices for everyone, and payments for most families. */
    private function seedFees(): void
    {
        $term = Term::current();
        $items = [
            ['Tuition', 'tuition', 10, false], ['Development levy', 'development', 20, false],
            ['Books', 'books', 30, false], ['School bus', 'transport', 40, true], ['Lunch', 'feeding', 50, true],
        ];
        foreach ($items as [$name, $category, $priority, $optional]) {
            $models[$name] = FeeItem::create(['name' => $name, 'category' => $category, 'priority' => $priority, 'is_optional' => $optional]);
        }

        foreach (SchoolClass::with('section')->orderBy('level')->get() as $class) {
            $tuition = match ($class->section->code) {
                'creche', 'nursery' => 9_000_000, 'primary' => 12_000_000, 'jss' => 15_000_000, default => 18_000_000,
            };
            foreach (['Tuition' => $tuition, 'Development levy' => 1_500_000, 'Books' => 2_500_000, 'School bus' => 3_000_000, 'Lunch' => 2_500_000] as $name => $kobo) {
                FeeStructure::create(['term_id' => $term->id, 'school_class_id' => $class->id, 'fee_item_id' => $models[$name]->id, 'amount_kobo' => $kobo]);
            }
        }

        $staffChild = Discount::create(['name' => 'Staff child', 'type' => 'percent', 'value' => 50, 'fee_item_id' => $models['Tuition']->id]);
        $students = Student::where('status', 'active')->get();
        foreach ($students as $i => $student) {
            if ($i % 4 === 0) {
                $student->optionalFees()->attach($models['School bus']);
            }
            if ($i % 3 === 0) {
                $student->optionalFees()->attach($models['Lunch']);
            }
            if ($i % 40 === 0) {
                $student->discounts()->attach($staffChild);
            }
        }

        app(InvoiceGenerator::class)->generate($term);

        // About 60% paid in full, 25% part-paid, the rest owing.
        $recorder = app(PaymentRecorder::class);
        foreach (Invoice::with('lines')->get() as $invoice) {
            $roll = mt_rand(1, 100);
            $due = $invoice->balanceKobo();
            $amount = $roll <= 60 ? $due : ($roll <= 85 ? intdiv($due * mt_rand(30, 80), 100 * 100_000) * 100_000 : 0);
            if ($amount > 0) {
                $recorder->confirmOnline('DEMO-'.$invoice->id, $amount, [], $invoice->student, mt_rand(0, 1) ? 'paystack' : 'dedicated_account');
            }
        }
    }
}
