<?php

namespace Tests\Feature\Assistant;

use App\Models\AiAssistant;
use App\Models\AiConversation;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\School;
use App\Models\Student;
use App\Models\Term;
use App\Services\Assistant\Llm\AssistantModel;
use App\Services\People\StudentRegistrar;
use Illuminate\Support\Facades\Queue;

/**
 * A Plus-plan school with the assistant on and two families: Mrs Obi
 * (Ada, owing ₦50,000) and Mr Ade (Kemi, owing ₦80,000). Midday, Lagos.
 */
trait AssistantFixture
{
    protected School $school;

    protected Student $ada;

    protected Student $kemi;

    protected Guardian $obi;

    protected Guardian $ade;

    protected function buildAssistantSchool(): void
    {
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(12, 0)->utc());
        $this->school = $this->schoolWithStructure(['jss'], ['plan' => 'plus', 'name' => 'Greenfield Academy']);

        $this->inSchool($this->school, function () {
            $reg = app(StudentRegistrar::class);
            $arm = ClassArm::first();
            $this->ada = $reg->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], $arm, [['name' => 'Mrs Ngozi Obi', 'phone' => '08031111111']]);
            $this->kemi = $reg->register(['first_name' => 'Kemi', 'last_name' => 'Ade', 'gender' => 'female'], $arm, [['name' => 'Mr Tunde Ade', 'phone' => '08032222222']]);
            $this->obi = $this->ada->guardians()->first();
            $this->ade = $this->kemi->guardians()->first();
            $this->owe($this->ada, 5_000_000);
            $this->owe($this->kemi, 8_000_000);

            AiAssistant::forSchool($this->school)->update(['enabled' => true]);
        });
    }

    protected function owe(Student $student, int $kobo): Invoice
    {
        $invoice = Invoice::create(['student_id' => $student->id, 'term_id' => Term::current()->id, 'number' => 'INV-'.$student->id, 'status' => 'open']);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'description' => 'Tuition', 'amount_kobo' => $kobo, 'discount_kobo' => 0, 'paid_kobo' => 0, 'sort' => 1]);

        return $invoice;
    }

    protected function useModel(AssistantModel $model): AssistantModel
    {
        $this->app->instance(AssistantModel::class, $model);

        return $model;
    }

    protected function conversationFor(Guardian $guardian, string $channel = 'whatsapp'): AiConversation
    {
        return AiConversation::forGuardian($guardian, $channel);
    }
}
