<?php

namespace Tests\Feature\Fees;

use App\Models\ClassArm;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\School;
use App\Models\Student;
use App\Models\Term;

/** JSS 1A, one student; tuition ₦100,000 (paid first), books ₦20,000, optional bus ₦15,000, for every term. */
trait FeesFixture
{
    protected School $school;

    protected Term $term;

    protected Term $nextTerm;

    protected ClassArm $arm;

    protected Student $student;

    protected FeeItem $tuition;

    protected FeeItem $books;

    protected FeeItem $bus;

    protected function buildFees(): void
    {
        $this->school = $this->schoolWithStructure();

        $this->inSchool($this->school, function () {
            $this->term = Term::current();
            $this->nextTerm = Term::where('academic_session_id', $this->term->academic_session_id)->where('number', 2)->firstOrFail();
            $this->arm = ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->firstOrFail();

            $this->tuition = FeeItem::create(['name' => 'Tuition', 'category' => 'tuition', 'priority' => 10]);
            $this->books = FeeItem::create(['name' => 'Books', 'category' => 'books', 'priority' => 20]);
            $this->bus = FeeItem::create(['name' => 'School bus', 'category' => 'transport', 'priority' => 30, 'is_optional' => true]);

            foreach ([$this->term, $this->nextTerm] as $term) {
                foreach ([[$this->tuition, 10_000_000], [$this->books, 2_000_000], [$this->bus, 1_500_000]] as [$item, $kobo]) {
                    FeeStructure::create(['term_id' => $term->id, 'school_class_id' => $this->arm->school_class_id, 'fee_item_id' => $item->id, 'amount_kobo' => $kobo]);
                }
            }

            $this->student = Student::create(['admission_no' => 'F1', 'first_name' => 'Funmi', 'last_name' => 'Payer', 'gender' => 'female', 'status' => 'active']);
            $this->student->enrollIn($this->arm, $this->term->academicSession);
        });
    }

    protected function paystackPayload(string $reference, int $amount, array $extra = []): string
    {
        return json_encode(['event' => 'charge.success', 'data' => array_replace_recursive([
            'id' => random_int(1, 1_000_000), 'status' => 'success', 'reference' => $reference, 'amount' => $amount,
            'paid_at' => now()->toIso8601String(), 'channel' => 'card', 'customer' => ['email' => 'parent@example.test', 'customer_code' => 'CUS_none'],
        ], $extra)]);
    }

    protected function postWebhook(string $payload, ?string $signature = null)
    {
        $this->onPlatformSite();

        return $this->call('POST', '/webhooks/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature ?? hash_hmac('sha512', $payload, config('services.paystack.secret')),
        ], $payload);
    }
}
