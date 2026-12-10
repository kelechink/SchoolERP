<?php

namespace Tests\Feature\Engagement;

use App\Jobs\SendMessage;
use App\Models\ClassArm;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Message;
use App\Models\MessageOptOut;
use App\Models\MessageTemplate;
use App\Models\Student;
use App\Models\Term;
use App\Services\Fees\InvoiceGenerator;
use App\Services\Fees\PaymentRecorder;
use App\Services\Messaging\Channels\MessageChannel;
use App\Services\Messaging\Messenger;
use App\Services\People\StudentRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    private $school;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->schoolWithStructure();
        $this->student = $this->inSchool($this->school, fn () => app(StudentRegistrar::class)->register(
            ['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], ClassArm::first(), [['name' => 'Mrs Obi', 'phone' => '08031111111']]));
    }

    private function at(string $lagosTime): void
    {
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTimeFromTimeString($lagosTime)->utc());
    }

    public function test_messages_wait_for_the_end_of_quiet_hours(): void
    {
        Queue::fake();
        $this->at('22:30');
        $msg = $this->inSchool($this->school, fn () => app(Messenger::class)->send('08031111111', 'Hello', 'broadcast'));
        $this->assertSame('07:00', $msg->send_after->timezone('Africa/Lagos')->format('H:i'));
        $this->assertTrue($msg->send_after->isTomorrow() || $msg->send_after->timezone('Africa/Lagos')->isTomorrow());

        $this->at('05:00');
        $msg = $this->inSchool($this->school, fn () => app(Messenger::class)->send('08031111111', 'Hello', 'broadcast'));
        $this->assertSame('07:00', $msg->send_after->timezone('Africa/Lagos')->format('H:i'));

        $this->at('12:00');
        $this->assertNull($this->inSchool($this->school, fn () => app(Messenger::class)->send('08031111111', 'Hi', 'broadcast'))->send_after);

        // Login codes are never held.
        $this->at('23:00');
        $this->assertNull($this->inSchool($this->school, fn () => app(Messenger::class)->send('08031111111', '123456', 'otp'))->send_after);
    }

    public function test_numbers_that_replied_stop_are_skipped_except_for_login_codes(): void
    {
        Queue::fake();
        $this->at('12:00');
        $this->inSchool($this->school, function () {
            MessageOptOut::create(['phone' => '+2348031111111']);
            $this->assertSame('skipped', app(Messenger::class)->send('0803 111 1111', 'Pay up', 'fee_reminder')->status);
            $this->assertSame('queued', app(Messenger::class)->send('0803 111 1111', '123456', 'otp')->status);
        });
        Queue::assertPushed(SendMessage::class, 1);
    }

    public function test_falls_back_to_sms_when_whatsapp_fails(): void
    {
        $this->at('12:00');
        $this->app->bind('figureedu.channel.whatsapp', fn () => new class implements MessageChannel
        {
            public function send(string $to, string $body): string
            {
                throw new \RuntimeException('not on WhatsApp');
            }
        });

        $msg = $this->inSchool($this->school, fn () => app(Messenger::class)->send('08031111111', 'Hello', 'broadcast'));
        $msg = $this->inSchool($this->school, fn () => $msg->fresh());
        $this->assertSame('sent', $msg->status);
        $this->assertSame('sms', $msg->channel);
    }

    public function test_payment_sends_a_receipt_to_parents(): void
    {
        $this->at('12:00');
        $this->inSchool($this->school, function () {
            app(PaymentRecorder::class)->confirmOnline('R1', 500_000, [], $this->student, 'dedicated_account');
            $receipt = Message::where('kind', 'receipt')->sole();
            $this->assertStringContainsString('₦5,000.00 for Ada', $receipt->body);
            $this->assertSame('sent', $receipt->status);
        });
    }

    public function test_school_wording_replaces_the_default(): void
    {
        Queue::fake();
        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));
        $this->put(route('messages.templates.update', 'receipt'), ['body' => 'Paid {amount}. Thanks!'])->assertRedirect();
        $this->inSchool($this->school, function () {
            $this->assertSame('Paid {amount}. Thanks!', MessageTemplate::sole()->body);
            app(PaymentRecorder::class)->confirmOnline('R2', 100_000, [], $this->student, 'dedicated_account');
            $this->assertSame('Paid ₦1,000.00. Thanks!', Message::where('kind', 'receipt')->value('body'));
        });
    }

    public function test_broadcast_reaches_each_parent_phone_once(): void
    {
        Queue::fake();
        $this->inSchool($this->school, fn () => app(StudentRegistrar::class)->register(
            ['first_name' => 'Ben', 'last_name' => 'Obi', 'gender' => 'male'], ClassArm::first(), [['name' => 'Mrs Obi', 'phone' => '08031111111']]));

        $this->onSchool($this->school)->actingAs($this->schoolUser($this->school, 'principal'));
        $this->get(route('messages.preview', ['audience' => 'all_parents']))->assertJson(['count' => 1]);
        $this->post(route('messages.broadcast'), ['audience' => 'all_parents', 'channel' => 'whatsapp', 'body' => 'PTA meeting on Friday'])->assertRedirect();

        $this->assertSame(1, $this->inSchool($this->school, fn () => Message::where('kind', 'broadcast')->count()));
        $this->get(route('messages.index'))->assertOk()->assertSee('PTA meeting');
        $this->actingAs($this->schoolUser($this->school, 'subject_teacher'))->get(route('messages.index'))->assertForbidden();
    }

    public function test_fee_reminders_go_once_per_interval_with_a_pay_link(): void
    {
        Queue::fake();
        $this->at('10:00');
        $this->inSchool($this->school, function () {
            $item = FeeItem::create(['name' => 'Tuition', 'category' => 'tuition']);
            $term = Term::current();
            FeeStructure::create(['term_id' => $term->id, 'school_class_id' => ClassArm::first()->school_class_id, 'fee_item_id' => $item->id, 'amount_kobo' => 5_000_000]);
            app(InvoiceGenerator::class)->generate($term);
        });

        $this->artisan('figureedu:fee-reminders')->assertSuccessful();
        $this->artisan('figureedu:fee-reminders')->assertSuccessful();

        $this->inSchool($this->school, function () {
            $reminder = Message::where('kind', 'fee_reminder')->sole();
            $this->assertStringContainsString('₦50,000.00', $reminder->body);
            $this->assertStringContainsString('https://'.$this->school->slug.'.figureedu.test/pay/', str_replace('http://', 'https://', $reminder->body));
            $this->assertStringContainsString('signature=', $reminder->body);
        });

        $this->travel(8)->days();
        $this->artisan('figureedu:fee-reminders');
        $this->assertSame(2, $this->inSchool($this->school, fn () => Message::where('kind', 'fee_reminder')->count()));
    }
}
