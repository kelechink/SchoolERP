<?php

namespace App\Services\Admissions;

use App\Models\Application;
use App\Models\ClassArm;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\Fees\DedicatedAccounts;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\Sequence;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Services\People\StudentRegistrar;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Online admissions: a parent applies (and pays the form fee), the school
 * books a test or interview, offers a place or not, and on admission the
 * student record, enrolment, first invoice and parent login follow.
 */
class Admissions
{
    public function __construct(
        private CurrentSchool $current,
        private Messenger $messenger,
        private StudentRegistrar $registrar,
        private InvoiceGenerator $invoices,
    ) {}

    public function formFeeKobo(): int
    {
        return (int) $this->current->get()->setting('admissions.form_fee_kobo', 0);
    }

    /** @param  array<string, mixed>  $data */
    public function submit(array $data): Application
    {
        $fee = $this->formFeeKobo();
        $application = DB::transaction(fn () => Application::create($data + [
            'number' => Sequence::next(Application::class, 'number', 'APP'),
            'status' => $fee > 0 ? 'pending_fee' : 'new',
            'fee_kobo' => $fee,
            'consent_at' => now(),
        ]));
        activity()->performedOn($application)->event('application_received')->log('Application received for '.$application->fullName());
        app(EnquiryDesk::class)->applied($application);
        $this->notify($application, 'admission_received', ['fee' => $fee > 0 ? ' The form fee of '.Money::format($fee).' must be paid before it is reviewed.' : '']);

        return $application;
    }

    /** Form fee received (online, or at the bursary). */
    public function feePaid(Application $application, string $method, ?string $reference = null): void
    {
        if ($application->fee_paid_at) {
            return;
        }
        $application->update(['fee_paid_at' => now(), 'fee_method' => $method, 'fee_reference' => $reference ?? $application->fee_reference,
            'status' => $application->status === 'pending_fee' ? 'new' : $application->status]);
        activity()->performedOn($application)->event('application_fee')->log('Form fee received for '.$application->number.' ('.$method.')');
    }

    public function scheduleTest(Application $application, Carbon $at, string $venue): void
    {
        $this->mustBeOpen($application);
        if ($application->status === 'pending_fee') {
            throw new RuntimeException('The form fee has not been paid.');
        }
        $application->update(['status' => 'test_scheduled', 'test_at' => $at, 'test_venue' => $venue]);
        $this->notify($application, 'admission_test', ['when' => $at->timezone(config('figureedu.timezone'))->format('l j F, g:ia'), 'venue' => $venue]);
    }

    public function recordAssessment(Application $application, ?float $score, ?string $notes): void
    {
        $application->update(['test_score' => $score, 'assessment_notes' => $notes]);
    }

    public function offer(Application $application, ClassArm $arm, ?string $expiresOn, ?string $note, User $by): void
    {
        $this->mustBeOpen($application);
        if ($application->status === 'pending_fee') {
            throw new RuntimeException('The form fee has not been paid.');
        }
        $application->update(['status' => 'offered', 'offer_class_arm_id' => $arm->id, 'offer_expires_on' => $expiresOn,
            'decision_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
        activity()->performedOn($application)->causedBy($by)->event('application_offered')->log('Offered '.$application->fullName().' a place in '.$arm->label());
        $this->notify($application, 'admission_offer', ['class' => $arm->label()]);
    }

    public function reject(Application $application, ?string $note, User $by): void
    {
        $this->mustBeOpen($application);
        $application->update(['status' => 'rejected', 'decision_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
        activity()->performedOn($application)->causedBy($by)->event('application_rejected')->log('Did not offer '.$application->fullName().' a place');
        $this->notify($application, 'admission_regret', []);
    }

    public function withdraw(Application $application): void
    {
        $this->mustBeOpen($application);
        $application->update(['status' => 'withdrawn']);
    }

    /** Parent accepts the offer from the tracking page. */
    public function accept(Application $application): void
    {
        if ($application->status !== 'offered') {
            throw new RuntimeException('There is no open offer to accept.');
        }
        if ($application->offer_expires_on && $application->offer_expires_on->endOfDay()->isPast()) {
            throw new RuntimeException('This offer expired on '.$application->offer_expires_on->format('j F Y').'. Please contact the school.');
        }
        $application->update(['accepted_at' => now()]);
        activity()->performedOn($application)->event('offer_accepted')->log('Parent accepted the offer for '.$application->fullName());
    }

    /** Create the student, enrol them, raise the first invoice and invite the parent. */
    public function admit(Application $application, User $by): Student
    {
        if ($application->status !== 'offered' || ! $application->offerArm) {
            throw new RuntimeException('Make an offer before admitting.');
        }

        $student = DB::transaction(function () use ($application, $by) {
            $student = $this->registrar->register([
                'first_name' => $application->first_name, 'last_name' => $application->last_name, 'middle_name' => $application->other_names,
                'gender' => $application->gender, 'date_of_birth' => $application->date_of_birth->toDateString(),
                'address' => $application->address, 'previous_school' => $application->previous_school, 'medical_notes' => $application->medical_notes,
            ], $application->offerArm, [[
                'name' => $application->parent_name, 'phone' => $application->parent_phone,
                'email' => $application->parent_email, 'relationship' => $application->relationship,
            ]]);

            $term = Term::current();
            if ($term) {
                $structures = FeeStructure::with('feeItem')->where('term_id', $term->id)->where('school_class_id', $application->offerArm->school_class_id)->get();
                if ($structures->isNotEmpty()) {
                    $this->invoices->invoiceFor($student, $term, $structures, $by);
                }
            }
            $application->update(['status' => 'admitted', 'student_id' => $student->id]);
            activity()->performedOn($student)->causedBy($by)->event('admitted')->log('Admitted '.$student->fullName().' from application '.$application->number);

            return $student;
        });

        // A bank account number for fees, where the school uses them. Never blocks admission.
        if ($this->current->get()->hasModule('online_payments') && config('services.paystack.secret')) {
            try {
                app(DedicatedAccounts::class)->provision($student);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        app(EnquiryDesk::class)->enrolled($application, $student);
        $this->notify($application, 'admission_welcome', ['admission_no' => $student->admission_no, 'class' => $application->offerArm->label(), 'link' => route('portal.login')]);

        return $student;
    }

    private function mustBeOpen(Application $application): void
    {
        if (! in_array($application->status, Application::OPEN, true)) {
            throw new RuntimeException('This application is closed ('.strtolower(Application::STATUSES[$application->status]).').');
        }
    }

    private function notify(Application $application, string $template, array $vars): void
    {
        $school = $this->current->get();
        $this->messenger->send($application->parent_phone, Templates::render($template, $vars + [
            'parent' => $application->parent_name, 'child' => $application->first_name, 'number' => $application->number,
            'link' => $vars['link'] ?? $application->trackingUrl(), 'school' => $school->name,
        ]), 'admissions');
    }
}
