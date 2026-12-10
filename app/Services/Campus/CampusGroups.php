<?php

namespace App\Services\Campus;

use App\Models\AcademicSession;
use App\Models\CampusTransfer;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\InvoiceLine;
use App\Models\PayrollRun;
use App\Models\ResultSummary;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Fees\Balance;
use App\Services\People\NumberGenerator;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Multi-campus schools. Every campus remains a school of its own, so its
 * data and logins stay isolated; the group adds a linked owner login on
 * each campus, a hop between them, combined figures and transfers.
 */
class CampusGroups
{
    private const HOP_SECONDS = 60;

    public function __construct(private CurrentSchool $current) {}

    /** @return Collection<int, School> the group's campuses, or none */
    public function campuses(?School $school)
    {
        return $school?->school_group_id ? School::where('school_group_id', $school->school_group_id)->orderBy('id')->get() : collect();
    }

    /** Group owners: linked across campuses and able to see the dashboard. */
    public function canViewGroup(?User $user): bool
    {
        $school = $this->current->get();

        return $user !== null && $user->group_person !== null && $school?->school_group_id !== null && $user->can('dashboard.view');
    }

    /** The same person's login at another campus of the group. */
    public function accountIn(User $user, School $target): ?User
    {
        if (! $user->group_person || $target->school_group_id === null || $target->school_group_id !== $this->current->get()?->school_group_id) {
            return null;
        }

        return User::withoutGlobalScope(SchoolScope::class)->where(['school_id' => $target->id, 'group_person' => $user->group_person, 'is_active' => true])->first();
    }

    /**
     * Give a campus proprietor a login on every campus of the group, tied by
     * group_person. Existing logins with the same email are linked; missing
     * ones are created with the same password.
     */
    public function linkOwner(User $owner): int
    {
        $home = School::findOrFail($owner->school_id);
        abort_if($home->school_group_id === null, 422, 'This school is not part of a group.');
        $person = $owner->group_person ?? (string) Str::ulid();
        $owner->forceFill(['group_person' => $person])->save();
        $linked = 0;

        foreach ($this->campuses($home)->where('id', '!=', $home->id) as $campus) {
            $this->current->run($campus, function () use ($owner, $person, &$linked) {
                $user = User::where('email', $owner->email)->first()
                    ?? User::create(['name' => $owner->name, 'email' => $owner->email, 'phone' => $owner->phone, 'password' => $owner->getAuthPassword()]);
                $user->hasRole('proprietor') || $user->assignRole('proprietor');
                $user->forceFill(['group_person' => $person])->save();
                $linked++;
            });
        }

        return $linked;
    }

    /** A one-time, one-minute token that signs the person in at the target campus. */
    public function hopToken(User $user, School $target): ?string
    {
        $account = $this->accountIn($user, $target);
        if (! $account) {
            return null;
        }
        $token = Str::random(48);
        Cache::put('campus-hop:'.hash('sha256', $token), ['user' => $account->id, 'school' => $target->id, 'from' => $this->current->id()], self::HOP_SECONDS);

        return $token;
    }

    /** @return array{user: int, school: int, from: int}|null */
    public function redeem(string $token, School $school): ?array
    {
        $hop = Cache::pull('campus-hop:'.hash('sha256', $token));

        return $hop && $hop['school'] === $school->id ? $hop : null;
    }

    /** Side-by-side figures for each campus this term, plus totals. */
    public function figures(School $school): array
    {
        $rows = $this->campuses($school)->map(fn (School $campus) => $this->current->run($campus, function () use ($campus) {
            $term = Term::current();
            $fees = $term ? InvoiceLine::query()->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
                ->where('invoices.term_id', $term->id)->where('invoices.status', '!=', 'void')
                ->selectRaw('sum(invoice_lines.amount_kobo - invoice_lines.discount_kobo) as expected, sum(invoice_lines.paid_kobo) as collected')->first() : null;
            $run = PayrollRun::whereIn('status', ['approved', 'paid'])->latest('month')->first();

            return [
                'school' => $campus,
                'term' => $term?->label(),
                'students' => Student::where('status', 'active')->count(),
                'expected_kobo' => (int) ($fees->expected ?? 0),
                'collected_kobo' => (int) ($fees->collected ?? 0),
                'results_average' => $term ? round((float) ResultSummary::where('term_id', $term->id)->where('average', '>', 0)->avg('average'), 1) ?: null : null,
                'staff' => Staff::where('status', 'active')->count(),
                'staff_cost_kobo' => (int) ($run->gross_kobo ?? 0),
                'payroll_month' => $run?->month,
            ];
        }));

        $sum = fn ($k) => (int) $rows->sum($k);

        return [
            'rows' => $rows->all(),
            'totals' => [
                'students' => $sum('students'), 'expected_kobo' => $sum('expected_kobo'), 'collected_kobo' => $sum('collected_kobo'),
                'staff' => $sum('staff'), 'staff_cost_kobo' => $sum('staff_cost_kobo'),
                'results_average' => $rows->pluck('results_average')->filter()->avg() ? round($rows->pluck('results_average')->filter()->avg(), 1) : null,
            ],
        ];
    }

    /** Classes of a campus, for picking where a transferred student goes. */
    public function arms(School $campus): array
    {
        return $this->current->run($campus, fn () => ClassArm::with('schoolClass')->get()
            ->sortBy(fn ($a) => [$a->schoolClass->level, $a->name])
            ->map(fn ($a) => ['ulid' => $a->ulid, 'label' => $a->label()])->values()->all());
    }

    /**
     * Move a student to another campus. The old record stays (results, fees,
     * attendance and all) marked as transferred; a new record at the target
     * campus carries the student's details, photo and parents, and the two
     * are linked so history can be followed either way.
     */
    public function transfer(Student $student, School $target, string $armUlid, ?string $reason, User $by): CampusTransfer
    {
        $source = $this->current->get();
        abort_unless($source && $target->school_group_id && $target->school_group_id === $source->school_group_id && $target->id !== $source->id, 422, 'That campus is not in this group.');
        abort_unless($student->status === 'active', 422, 'Only active students can transfer.');

        $student->load('guardians');
        $balance = max(0, Balance::forStudent($student));

        return DB::transaction(function () use ($student, $source, $target, $armUlid, $reason, $by, $balance) {
            $copy = $this->current->run($target, function () use ($student, $source, $armUlid) {
                $arm = ClassArm::where('ulid', $armUlid)->firstOrFail();
                $session = AcademicSession::current();
                abort_if($session === null, 422, 'The receiving campus has no current session.');

                $new = Student::create([
                    ...$student->only(['first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'nin', 'nlin', 'medical_notes', 'address']),
                    'admission_no' => app(NumberGenerator::class)->admissionNo(),
                    'previous_school' => $source->name,
                    'admitted_on' => today(),
                    'status' => 'active',
                ]);
                if ($student->photo_path && Storage::disk('local')->exists($student->photo_path)) {
                    $path = 'schools/'.$new->school_id.'/students/'.basename($student->photo_path);
                    Storage::disk('local')->copy($student->photo_path, $path);
                    $new->update(['photo_path' => $path]);
                }
                $new->enrollIn($arm, $session);

                // Parents: matched by phone at the new campus, otherwise copied.
                foreach ($student->guardians as $g) {
                    $guardian = Guardian::where('phone', $g->phone)->first()
                        ?? Guardian::create($g->only(['title', 'name', 'phone', 'alt_phone', 'email', 'occupation', 'address']));
                    $new->guardians()->syncWithoutDetaching([$guardian->id => ['relationship' => $g->pivot->relationship, 'is_primary' => $g->pivot->is_primary, 'school_id' => $new->school_id]]);
                }

                activity()->performedOn($new)->event('transferred_in')->withProperties(['from' => $source->name])->log("Transferred in from {$source->campusLabel()}");

                return $new;
            });

            $student->currentEnrollment?->update(['status' => 'left']);
            $student->update(['status' => 'transferred', 'left_on' => today(), 'left_reason' => trim('Transferred to '.$target->campusLabel().($reason ? ': '.$reason : ''))]);
            activity()->performedOn($student)->event('transferred_out')->withProperties(['to' => $target->name, 'balance_kobo' => $balance])->log("Transferred to {$target->campusLabel()}");

            return CampusTransfer::create([
                'school_group_id' => $source->school_group_id, 'from_school_id' => $source->id, 'from_student_id' => $student->id,
                'to_school_id' => $target->id, 'to_student_id' => $copy->id, 'balance_kobo' => $balance, 'reason' => $reason, 'transferred_by' => $by->id,
            ]);
        });
    }

    /** Transfers in or out for a student, with the other campus and student. */
    public function historyFor(Student $student)
    {
        return CampusTransfer::with(['fromSchool', 'toSchool'])
            ->where(fn ($q) => $q->where('from_student_id', $student->id)->orWhere('to_student_id', $student->id))
            ->latest('id')->get();
    }
}
