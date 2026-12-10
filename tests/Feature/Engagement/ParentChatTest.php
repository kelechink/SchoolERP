<?php

namespace Tests\Feature\Engagement;

use App\Models\ChatPost;
use App\Models\ChatThread;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\Student;
use App\Services\Messaging\ParentChat;
use App\Services\People\StudentRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ParentChatTest extends TestCase
{
    use RefreshDatabase;

    private $school;

    private Student $ada;

    private Student $kemi;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(now()->setTimezone('Africa/Lagos')->setTime(12, 0)->utc());
        $this->school = $this->schoolWithStructure();
        $this->inSchool($this->school, function () {
            $reg = app(StudentRegistrar::class);
            [$a, $b] = ClassArm::orderBy('id')->take(2)->get()->all();
            $this->ada = $reg->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], $a, [['name' => 'Mrs Obi', 'phone' => '08031111111']]);
            $this->kemi = $reg->register(['first_name' => 'Kemi', 'last_name' => 'Ade', 'gender' => 'female'], $b, [['name' => 'Mr Ade', 'phone' => '08032222222']]);
        });
    }

    private function signInParent(): void
    {
        $this->onSchool($this->school);
        $this->post(route('portal.login.send'), ['phone' => '0803 111 1111']);
        $body = $this->inSchool($this->school, fn () => Message::where('kind', 'otp')->latest('id')->value('body'));
        preg_match('/\d{6}/', $body, $m);
        $this->post(route('portal.verify.check'), ['code' => $m[0]])->assertRedirect(route('portal.home'));
    }

    public function test_school_posts_and_private_messages_reach_the_right_parents(): void
    {
        $principal = $this->schoolUser($this->school, 'principal');
        [$general, $adaClass, $kemiClass, $obiThread, $adeThread] = $this->inSchool($this->school, function () {
            $chat = app(ParentChat::class);

            return [$chat->general(), $chat->forArm($this->ada->currentEnrollment->classArm), $chat->forArm($this->kemi->currentEnrollment->classArm),
                $chat->forFamily($this->ada->guardians->first()), $chat->forFamily($this->kemi->guardians->first())];
        });

        // Staff post to everyone and to Ada's class, then message Mrs Obi privately.
        $this->onSchool($this->school)->actingAs($principal);
        $this->get(route('chat.index'))->assertRedirect();
        $this->get(route('chat.show', $general))->assertOk()->assertSee('Parent chat')->assertSee('Parents can post');
        $this->postJson(route('chat.store', $general), ['body' => 'Mid-term break starts Friday.'])->assertOk()->assertJsonPath('post.mine', true);
        $this->postJson(route('chat.store', $adaClass), ['body' => 'Bring your art aprons on Monday.'])->assertOk();
        $obi = $this->inSchool($this->school, fn () => Guardian::where('name', 'Mrs Obi')->first());
        $this->post(route('chat.start'), ['guardian' => $obi->ulid])->assertRedirect(route('chat.show', $obiThread));
        $this->getJson(route('chat.families', ['q' => 'obi']))->assertOk()->assertJsonPath('results.0.name', 'Mrs Obi');
        $this->postJson(route('chat.store', $obiThread), ['body' => 'Ada did very well in her maths test today.'])->assertOk();
        $this->assertSame(0, $this->inSchool($this->school, fn () => Message::where('kind', 'chat')->count())); // all free so far
        auth()->logout();

        // Mrs Obi sees everyone, her child's class and her own thread, and nothing of the Ades.
        $this->signInParent();
        $this->get(route('portal.home'))->assertSee('Inbox');
        $this->get(route('portal.inbox'))->assertOk()->assertSee('Message the school')->assertSee('Mid-term break');
        $this->get(route('portal.inbox.show', $adaClass))->assertOk()->assertSee('Only the school posts here');
        $this->get(route('portal.inbox.show', $kemiClass))->assertNotFound();
        $this->get(route('portal.inbox.show', $adeThread))->assertNotFound();
        $this->getJson(route('portal.inbox.poll', $obiThread))->assertOk()->assertJsonPath('posts.0.body', 'Ada did very well in her maths test today.');
        $this->postJson(route('portal.inbox.store', $general), ['body' => 'Hello all'])->assertStatus(422);
        $this->postJson(route('portal.inbox.store', $obiThread), ['body' => 'Thank you! We are proud of her.'])->assertOk()->assertJsonPath('post.mine', true);
        $this->get(route('chat.index'))->assertForbidden();
        auth()->logout();

        // Staff see the reply as unread in the menu.
        $this->onSchool($this->school)->actingAs($principal)->get(route('chat.show', $general))->assertSee('Mrs Obi');
        $this->assertSame(1, $this->inSchool($this->school, fn () => app(ParentChat::class)->staffUnreadDirect($principal)));
    }

    public function test_unread_private_messages_get_one_whatsapp_reminder(): void
    {
        $principal = $this->schoolUser($this->school, 'principal');
        $thread = $this->inSchool($this->school, fn () => app(ParentChat::class)->forFamily($this->kemi->guardians->first()));
        $this->onSchool($this->school)->actingAs($principal)->postJson(route('chat.store', $thread), ['body' => 'Please see me about the PTA levy.'])->assertOk();

        $nudge = fn () => $this->inSchool($this->school, fn () => app(ParentChat::class)->nudgeUnread());
        $this->assertSame(0, $nudge()); // too soon
        $this->travel(61)->minutes();
        $this->assertSame(1, $nudge());
        $this->assertSame(0, $nudge()); // only once
        $sms = $this->inSchool($this->school, fn () => Message::where('kind', 'chat')->sole());
        $this->assertSame('+2348032222222', $sms->to);
        $this->assertStringContainsString('Please see me about the PTA levy.', $sms->body);
        $this->assertStringContainsString(route('portal.inbox'), $sms->body);

        // Another post the same day doesn't trigger a second reminder.
        $this->postJson(route('chat.store', $thread), ['body' => 'Any time after 2pm.'])->assertOk();
        $this->travel(2)->hours();
        $this->artisan('figureedu:chat-nudge', ['--school' => $this->school->slug])->assertSuccessful();
        $this->assertSame(1, $this->inSchool($this->school, fn () => Message::where('kind', 'chat')->count()));

        // Ticking "also send by WhatsApp" on a class channel reaches the class's parents straight away.
        $arm = $this->inSchool($this->school, fn () => app(ParentChat::class)->forArm($this->ada->currentEnrollment->classArm));
        $this->postJson(route('chat.store', $arm), ['body' => 'Sports day is on Saturday.', 'whatsapp' => true])->assertOk();
        $this->assertSame(['+2348031111111'], $this->inSchool($this->school, fn () => Message::where('kind', 'chat')->where('body', 'like', 'Sports day%')->pluck('to')->all()));

        // Removing a message hides it from the conversation.
        $post = $this->inSchool($this->school, fn () => ChatPost::where('body', 'Any time after 2pm.')->sole());
        $this->post(route('chat.hide', $post))->assertRedirect();
        $this->getJson(route('chat.poll', $thread))->assertJsonMissing(['body' => 'Any time after 2pm.']);

        // Another school's staff can't open the thread.
        $other = $this->schoolWithStructure(['jss'], ['slug' => 'other']);
        $this->onSchool($other)->actingAs($this->schoolUser($other, 'principal'))->get('/chat/'.$thread->ulid)->assertNotFound();
        $this->assertSame(0, $this->inSchool($other, fn () => ChatThread::count()));
    }
}
