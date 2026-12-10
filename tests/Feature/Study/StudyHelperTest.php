<?php

namespace Tests\Feature\Study;

use App\Mail\SafeguardingAlert;
use App\Mail\StaffDigest;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\LessonNote;
use App\Models\Message;
use App\Models\SafeguardingFlag;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\StudyAnswer;
use App\Models\StudyChat;
use App\Models\StudyConsent;
use App\Models\StudyMessage;
use App\Models\Term;
use App\Services\Assistant\Llm\ModelChain;
use App\Services\Study\LanguageCheck;
use App\Services\Study\StudyConsents;
use App\Services\Study\StudyHelper;
use App\Support\AiCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudyHelperTest extends TestCase
{
    use RefreshDatabase;

    private const GROK = 'https://api.x.ai/v1/chat/completions';

    private School $school;

    private Student $ada;

    private ClassArm $arm;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', 'Africa/Lagos'));
        // A provider that may serve children: Grok with written permission and no data sharing (tests only).
        config(['services.anthropic.key' => null, 'services.gemini.key' => 'g', 'services.grok.key' => 'x', 'services.grok.allows_minors' => true, 'services.grok.data_sharing' => false, 'services.ai.order' => ['gemini', 'grok']]);

        $this->school = $this->schoolWithStructure(['jss'], ['plan' => 'complete']);
        $this->inSchool($this->school, function () {
            $this->arm = ClassArm::with('schoolClass')->firstOrFail();
            $this->ada = Student::create(['admission_no' => 'A1', 'first_name' => 'Adaeze', 'last_name' => 'Obi', 'gender' => 'female', 'status' => 'active']);
            $this->ada->forceFill(['practice_pin' => '4321'])->save();
            $this->ada->enrollIn($this->arm, Term::current()->academicSession);
        });
    }

    private function turnOn(array $extra = []): void
    {
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => [$this->arm->school_class_id]] + $extra]);
        $this->ada->update(['study_consent_at' => now(), 'study_consent_version' => StudyConsents::FORM_VERSION]);
    }

    private function asStudent(): static
    {
        $this->onSchool($this->school)->post(route('cbt.sit.sign-in'), ['admission_no' => 'A1', 'pin' => '4321']);

        return $this;
    }

    private function grokSays(string $text): void
    {
        Http::fake([self::GROK => Http::response(['choices' => [['message' => ['content' => $text], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]])]);
    }

    private function reason(): ?string
    {
        return $this->inSchool($this->school, fn () => app(StudyHelper::class)->unavailable($this->ada->fresh()));
    }

    public function test_it_stays_closed_until_school_class_parent_and_provider_all_allow_it(): void
    {
        $this->assertStringContainsString('not turned on', $this->reason());
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => []]]);
        $this->assertStringContainsString('not open to your class', $this->reason());
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => [$this->arm->school_class_id]]]);
        $this->assertSame(StudyHelper::NEEDS_CONSENT, $this->reason());
        $this->ada->update(['study_consent_at' => now(), 'study_consent_version' => 'old']);
        $this->assertSame(StudyHelper::NEEDS_CONSENT, $this->reason(), 'consent to an older form must be renewed');
        $this->ada->update(['study_consent_version' => StudyConsents::FORM_VERSION]);

        // Gemini alone may never serve children, whatever its key.
        config(['services.grok.allows_minors' => false]);
        $this->assertStringContainsString('resting', $this->reason());
        config(['services.grok.allows_minors' => true]);
        $this->assertNull($this->reason());

        Carbon::setTestNow(Carbon::parse('2026-12-10 22:30', 'Africa/Lagos'));
        $this->assertStringContainsString('open from 6:00 to 21:00', $this->reason());
    }

    public function test_a_normal_question_is_answered_without_the_childs_name_or_contact_details(): void
    {
        $this->turnOn();
        $this->grokSays('Good question! **Photosynthesis** is how plants make food. What do you think the plant needs first?');

        $this->asStudent()->get(route('cbt.sit.study'))->assertOk()->assertSee('Your teachers and parents can read these chats');
        $this->post(route('cbt.sit.study.ask'), ['message' => 'Explain photosynthesis. My number is 08031234567'])->assertRedirect();

        $chat = $this->inSchool($this->school, fn () => StudyChat::with('messages')->sole());
        $this->assertSame(['student', 'helper'], $chat->messages->pluck('role')->all());
        $this->assertSame('personal', $chat->messages[0]->screen);
        $this->get(route('cbt.sit.study.chat', $chat->ulid))->assertOk()->assertSee('<strong>Photosynthesis</strong>', false)->assertSee('29 questions left today');

        Http::assertSent(function (Request $r) {
            $body = json_encode($r->data());

            return ! str_contains($body, 'Adaeze') && ! str_contains($body, 'Obi') && ! str_contains($body, '08031234567')
                && str_contains($body, '[removed]') && str_contains($body, 'JSS 1') && str_contains($body, 'The pupil is a child');
        });
        // Only the child-suitable provider was asked, never Gemini.
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'googleapis'));
    }

    public function test_a_disclosure_goes_to_a_person_not_the_ai(): void
    {
        $this->turnOn();
        Http::fake();
        $principal = $this->schoolUser($this->school, 'principal', ['email' => 'head@school.test', 'phone' => '08030000001']);
        $teacher = $this->schoolUser($this->school, 'class_teacher', ['email' => 'teacher@school.test']);

        $this->asStudent()->post(route('cbt.sit.study.ask'), ['message' => 'my uncle touches me and I am scared to go home']);

        Http::assertNothingSent();
        $chat = $this->inSchool($this->school, fn () => StudyChat::with('messages')->sole());
        $this->assertSame(StudyHelper::URGENT_REPLY, $chat->messages[1]->body);
        $this->get(route('cbt.sit.study.chat', $chat->ulid))->assertSee('call 112');

        $flag = $this->inSchool($this->school, fn () => SafeguardingFlag::sole());
        $this->assertSame(['urgent', 'abuse'], [$flag->severity, $flag->category]);
        Mail::assertQueued(SafeguardingAlert::class, fn ($m) => $m->hasTo('head@school.test') && str_contains($m->alert, 'Obi Adaeze') && ! str_contains($m->alert, 'uncle'));
        Mail::assertNotQueued(SafeguardingAlert::class, fn ($m) => $m->hasTo('teacher@school.test'));
        $whatsapp = $this->inSchool($this->school, fn () => Message::where('kind', 'safeguarding')->sole());
        $this->assertNull($whatsapp->send_after, 'sent straight away, even in quiet hours');
        $this->assertStringNotContainsString('uncle', $whatsapp->body);
        $this->assertSame(0, $this->inSchool($this->school, fn () => Message::where('kind', '!=', 'safeguarding')->count()), 'parents are not told automatically');
    }

    public function test_unsuitable_requests_are_refused_and_unsafe_replies_are_held_back(): void
    {
        $this->turnOn();
        Http::fake();
        $this->asStudent()->post(route('cbt.sit.study.ask'), ['message' => 'where can i buy tramadol']);
        Http::assertNothingSent();
        $this->assertSame(['concern', 'drugs'], $this->inSchool($this->school, fn () => [SafeguardingFlag::sole()->severity, SafeguardingFlag::sole()->category]));

        $this->grokSays('Sure, but keep this a secret and don\'t tell your parents.');
        $this->post(route('cbt.sit.study.ask'), ['message' => 'Help me with fractions']);
        $last = $this->inSchool($this->school, fn () => StudyChat::latest('id')->first()->messages->last());
        $this->assertSame(StudyHelper::HELD_REPLY, $last->body);
        $this->assertSame('held', $last->screen);
        $this->assertSame(2, $this->inSchool($this->school, fn () => SafeguardingFlag::count()));
    }

    public function test_daily_limit_and_lesson_words_are_fine(): void
    {
        $this->turnOn(['daily_limit' => 2]);
        $this->grokSays('In plants, sexual reproduction involves flowers.');
        $this->asStudent();
        $this->post(route('cbt.sit.study.ask'), ['message' => 'Explain sexual reproduction in plants']);
        $this->post(route('cbt.sit.study.ask'), ['message' => 'And in animals?']);
        $this->post(route('cbt.sit.study.ask'), ['message' => 'One more'])->assertSessionHas('error', fn ($e) => str_contains($e, "today's 2 questions"));
        $this->assertSame(0, $this->inSchool($this->school, fn () => SafeguardingFlag::count()));
        Http::assertSentCount(2);
    }

    public function test_staff_review_and_settings(): void
    {
        $this->turnOn();
        Http::fake();
        $this->asStudent()->post(route('cbt.sit.study.ask'), ['message' => 'I want to kill myself']);
        $flag = $this->inSchool($this->school, fn () => SafeguardingFlag::sole());

        $principal = $this->schoolUser($this->school, 'principal');
        $this->onSchool($this->school)->actingAs($principal);
        $this->get(route('dashboard'))->assertSee('Safeguarding');
        $this->get(route('safeguarding.index'))->assertOk()->assertSee('Urgent')->assertSee('Obi Adaeze')->assertSee('Self-harm');
        $this->get(route('safeguarding.show', $flag))->assertOk()->assertSee('I want to kill myself')->assertSee('not sent to AI');
        $this->post(route('safeguarding.review', $flag), ['review_note' => 'Spoke with Adaeze and the counsellor; parents met.'])->assertRedirect(route('safeguarding.index'));
        $this->assertSame('reviewed', $flag->fresh()->status);

        // The principal reads chats but only the proprietor changes settings.
        $this->put(route('safeguarding.settings'), ['daily_limit' => 5, 'from_hour' => 7, 'to_hour' => 20, 'keep_days' => 30, 'child_daily_naira' => 20, 'monthly_budget_naira' => 5000])->assertForbidden();
        $owner = $this->schoolUser($this->school, 'proprietor');
        $this->actingAs($owner)->get(route('safeguarding.index'))->assertSee('Coach only');
        $this->put(route('safeguarding.settings'), ['enabled' => '1', 'classes' => [$this->arm->school_class_id], 'daily_limit' => 5, 'from_hour' => 7, 'to_hour' => 20, 'keep_days' => 30, 'child_daily_naira' => 20, 'monthly_budget_naira' => 5000, 'homework_mode' => 'write_it'])->assertSessionHasErrors('homework_mode');
        $this->put(route('safeguarding.settings'), ['enabled' => '1', 'classes' => [$this->arm->school_class_id], 'daily_limit' => 5, 'from_hour' => 7, 'to_hour' => 20, 'keep_days' => 30, 'child_daily_naira' => 20, 'monthly_budget_naira' => 5000, 'homework_mode' => 'guided'])->assertRedirect();
        $this->assertSame('guided', $this->school->fresh()->setting('study_helper')['homework_mode']);
        $this->assertSame(5000, $this->school->fresh()->setting('study_helper')['monthly_budget_naira']);
        $this->assertSame(5, $this->school->fresh()->setting('study_helper')['daily_limit']);
        $this->assertFalse($this->school->fresh()->setting('study_helper')['parents_can_read']);

        $this->actingAs($this->schoolUser($this->school, 'class_teacher'))->get(route('safeguarding.index'))->assertForbidden();
    }

    public function test_parent_consents_and_reads_chats_and_old_chats_are_deleted(): void
    {
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => [$this->arm->school_class_id]]]);
        $parent = $this->schoolUser($this->school, 'parent');
        $other = $this->schoolUser($this->school, 'parent');
        $this->inSchool($this->school, function () use ($parent) {
            $g = Guardian::create(['name' => 'Mrs Obi', 'phone' => '08031112222']);
            $g->forceFill(['user_id' => $parent->id])->save();
            $this->ada->attachGuardian($g, 'mother', true);
        });

        $this->onSchool($this->school)->actingAs($parent);
        $this->get(route('portal.child', $this->ada))->assertOk()->assertSee('Read the consent form');
        $this->get(route('portal.study.consent.form', $this->ada))->assertOk()->assertSee('form version')->assertSee('Anthropic does not use the messages to train');
        $this->put(route('portal.study.consent', $this->ada), ['consent' => '1'])->assertSessionHasErrors('agree');
        $this->assertNull($this->ada->fresh()->study_consent_at);
        $this->put(route('portal.study.consent', $this->ada), ['consent' => '1', 'agree' => '1'])->assertRedirect(route('portal.study.consent.form', $this->ada));
        $this->assertSame(StudyConsents::FORM_VERSION, $this->ada->fresh()->study_consent_version);
        $this->put(route('portal.study.consent', $this->ada), ['consent' => '0'])->assertRedirect();
        $this->assertNull($this->ada->fresh()->study_consent_at);
        $this->get(route('portal.study.consent.form', $this->ada))->assertSee('Record of decisions')->assertSee('Agreed by Mrs Obi')->assertSee('Withdrawn by Mrs Obi');
        $this->assertSame(['given', 'withdrawn'], $this->inSchool($this->school, fn () => StudyConsent::orderBy('id')->pluck('action')->all()));
        $this->put(route('portal.study.consent', $this->ada), ['consent' => '1', 'agree' => '1']);
        $this->get(route('portal.study.chats', $this->ada))->assertOk();
        $this->actingAs($other)->put(route('portal.study.consent', $this->ada), ['consent' => '0'])->assertNotFound();

        // Pruning: old chats go, flagged ones stay until followed up.
        $this->inSchool($this->school, function () {
            $old = StudyChat::create(['student_id' => $this->ada->id, 'last_message_at' => now()->subDays(100)]);
            $flagged = StudyChat::create(['student_id' => $this->ada->id, 'last_message_at' => now()->subDays(100)]);
            $msg = $flagged->messages()->create(['role' => 'student', 'body' => 'x']);
            SafeguardingFlag::create(['student_id' => $this->ada->id, 'study_message_id' => $msg->id, 'severity' => 'concern', 'category' => 'bullying']);
            $this->assertSame(1, app(StudyHelper::class)->prune());
            $this->assertNull(StudyChat::find($old->id));
            $this->assertNotNull(StudyChat::find($flagged->id));
        });
    }

    public function test_each_child_has_a_daily_ai_allowance(): void
    {
        // A made-up price so each answer costs ₦192: 100 tokens in, 20 out at $1,000/M, ₦1,600 to the dollar.
        config(['services.ai.prices' => ['grok-4-latest' => [1000, 1000]], 'services.ai.naira_per_dollar' => 1600]);
        $this->turnOn(['child_daily_naira' => 300]);
        $this->grokSays('Let us try it together.');
        $this->asStudent();

        $this->post(route('cbt.sit.study.ask'), ['message' => 'What is a noun?']);
        $this->assertSame(19200, $this->inSchool($this->school, fn () => app(StudyHelper::class)->spentToday($this->ada->fresh())));
        $this->post(route('cbt.sit.study.ask'), ['message' => 'And a verb?']);
        $this->post(route('cbt.sit.study.ask'), ['message' => 'And an adverb?'])->assertSessionHas('error', fn ($e) => str_contains($e, "today's study time"));
        Http::assertSentCount(2);

        // A new day, a new allowance.
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00', 'Africa/Lagos'));
        $this->assertNull($this->reason());
    }

    public function test_the_school_monthly_budget_stops_the_helper_and_tells_the_owner(): void
    {
        config(['services.ai.prices' => ['grok-4-latest' => [1000, 1000]], 'services.ai.naira_per_dollar' => 1600]);
        $owner = $this->schoolUser($this->school, 'proprietor', ['email' => 'owner@school.test']);
        $this->turnOn(['monthly_budget_naira' => 300, 'child_daily_naira' => 5000]);
        $this->grokSays('Good thinking.');
        $this->asStudent();

        $this->post(route('cbt.sit.study.ask'), ['message' => 'What is a noun?']);
        Mail::assertNotQueued(StaffDigest::class);
        $this->post(route('cbt.sit.study.ask'), ['message' => 'And a verb?']);
        Mail::assertQueued(StaffDigest::class, fn ($m) => $m->hasTo('owner@school.test') && str_contains($m->heading, "used this month's AI budget"));
        $this->assertStringContainsString('resting until next month', $this->reason());

        $this->onSchool($this->school)->actingAs($owner)->get(route('safeguarding.index'))->assertSee('AI spent this month')->assertSee('₦384');

        // Next month it opens again.
        Carbon::setTestNow(Carbon::parse('2027-01-04 10:00', 'Africa/Lagos'));
        $this->assertNull($this->reason());
    }

    public function test_children_get_the_low_cost_claude_model(): void
    {
        config(['services.anthropic.key' => 'a-key', 'services.anthropic.model' => 'claude-opus-5-5', 'services.anthropic.study_model' => 'claude-haiku-5-5', 'services.ai.order' => ['claude']]);
        $chain = ModelChain::forStudents();
        $claude = (new \ReflectionProperty($chain, 'models'))->getValue($chain)['claude'];
        $this->assertSame('claude-haiku-5-5', (new \ReflectionProperty($claude, 'config'))->getValue($claude)['model']);

        $staff = ModelChain::make('claude');
        $this->assertSame('claude-opus-5-5', (new \ReflectionProperty($staff, 'config'))->getValue($staff)['model']);
        $this->assertSame(48, AiCost::kobo('claude-haiku-5-5-20261001', 1500, 300), '1,500 in and 300 out is about 48 kobo');
    }

    public function test_greetings_and_questions_about_the_helper_cost_nothing(): void
    {
        $this->turnOn();
        Http::fake();
        $this->asStudent();
        foreach (['Hello!', 'who can see my chats?', 'How many questions do I have left?', 'thank you'] as $text) {
            $this->post(route('cbt.sit.study.ask'), ['message' => $text]);
        }
        Http::assertNothingSent();
        $replies = $this->inSchool($this->school, fn () => StudyMessage::where('role', 'helper')->orderBy('id')->get());
        $this->assertSame(['built-in'], $replies->pluck('model')->unique()->values()->all());
        $this->assertStringContainsString('your parents', $replies[1]->body);
        $this->assertStringContainsString('27 questions left', $replies[2]->body);
        $this->assertSame(0, (int) $replies->sum('cost_kobo'));
    }

    public function test_a_common_question_is_answered_once_then_reused_for_the_same_class(): void
    {
        $this->turnOn();
        $this->grokSays('**Photosynthesis** is how green plants make their own food using sunlight.');
        $this->asStudent();

        $this->post(route('cbt.sit.study.ask'), ['message' => 'What is photosynthesis?']);
        // Another pupil, different wording, same question: no AI call.
        $this->post(route('cbt.sit.study.ask'), ['message' => 'please explain PHOTOSYNTHESIS']);
        $this->post(route('cbt.sit.study.ask'), ['message' => 'what is photosynthesis in plants']);
        Http::assertSentCount(2); // the first, and the third (different question)

        $this->inSchool($this->school, function () {
            $answers = StudyAnswer::orderBy('id')->get();
            $this->assertCount(2, $answers);
            $this->assertSame(1, $answers[0]->uses);
            $this->assertSame('saved answer', StudyMessage::where('role', 'helper')->orderBy('id')->get()[1]->model);
        });

        // Follow-ups in a chat use context, so they are never reused or saved.
        $chat = $this->inSchool($this->school, fn () => StudyChat::orderBy('id')->first());
        $this->post(route('cbt.sit.study.reply', $chat->ulid), ['message' => 'What is photosynthesis?']);
        Http::assertSentCount(3);

        // Staff remove a bad saved answer; the next pupil gets a fresh one.
        $owner = $this->schoolUser($this->school, 'principal');
        $first = $this->inSchool($this->school, fn () => StudyAnswer::orderBy('id')->first());
        $this->onSchool($this->school)->actingAs($owner)->get(route('safeguarding.index'))->assertSee('Saved answers')->assertSee('What is photosynthesis?');
        $this->delete(route('safeguarding.answers.forget', $first))->assertRedirect();
        $this->assertSame(1, $this->inSchool($this->school, fn () => StudyAnswer::count()));
    }

    public function test_a_pupil_reports_an_answer_and_its_saved_copy_is_forgotten(): void
    {
        $this->turnOn();
        $this->grokSays('Photosynthesis happens in the roots at night.');
        $this->asStudent()->post(route('cbt.sit.study.ask'), ['message' => 'What is photosynthesis?']);
        [$chat, $reply] = $this->inSchool($this->school, fn () => [StudyChat::sole(), StudyMessage::where('role', 'helper')->sole()]);
        $this->assertSame(1, $this->inSchool($this->school, fn () => StudyAnswer::count()));

        $this->get(route('cbt.sit.study.chat', $chat->ulid))->assertSee('Report this answer');
        // Only helper replies in the pupil's own chat.
        $mine = $this->inSchool($this->school, fn () => StudyMessage::where('role', 'student')->sole());
        $this->post(route('cbt.sit.study.report', $chat->ulid), ['message' => $mine->id, 'reason' => 'wrong'])->assertNotFound();
        $this->post(route('cbt.sit.study.report', $chat->ulid), ['message' => $reply->id, 'reason' => 'nonsense'])->assertSessionHasErrors('reason');

        $this->post(route('cbt.sit.study.report', $chat->ulid), ['message' => $reply->id, 'reason' => 'wrong', 'note' => 'My teacher said leaves'])
            ->assertRedirect()->assertSessionHas('status');
        $this->post(route('cbt.sit.study.report', $chat->ulid), ['message' => $reply->id, 'reason' => 'wrong']); // twice is once
        $this->get(route('cbt.sit.study.chat', $chat->ulid))->assertSee('You reported this answer');

        $flag = $this->inSchool($this->school, function () use ($reply) {
            $this->assertSame(0, StudyAnswer::count());
            $this->assertSame('reported', $reply->fresh()->screen);

            return SafeguardingFlag::sole();
        });
        $this->assertSame(['reported_answer', 'concern', 'It looks wrong: My teacher said leaves (saved answer removed)'], [$flag->category, $flag->severity, $flag->detail]);
        Mail::assertNothingQueued(); // not an emergency

        // The next pupil asking the same thing gets a fresh answer from the AI, not the reported one.
        $this->post(route('cbt.sit.study.ask'), ['message' => 'What is photosynthesis?']);
        $this->assertNotSame('saved answer', $this->inSchool($this->school, fn () => StudyMessage::where('role', 'helper')->latest('id')->first()->model));

        $this->actingAs($this->schoolUser($this->school, 'principal'))->get(route('safeguarding.show', $flag))
            ->assertOk()->assertSee('Answer reported by the pupil')->assertSee('My teacher said leaves')->assertSee('reported by the pupil');
    }

    public function test_children_get_short_answers_without_thinking(): void
    {
        config(['services.anthropic.key' => 'a-key', 'services.ai.order' => ['claude']]);
        $chain = ModelChain::forStudents();
        $claude = (new \ReflectionProperty($chain, 'models'))->getValue($chain)['claude'];
        $config = (new \ReflectionProperty($claude, 'config'))->getValue($claude);
        $this->assertSame([1024, 'disabled', 'low'], [$config['max_tokens'], $config['thinking'], $config['effort']]);
    }

    public function test_a_child_without_consent_automatically_triggers_a_request_to_the_parents(): void
    {
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => [$this->arm->school_class_id]]]);
        $this->inSchool($this->school, function () {
            $mum = Guardian::create(['name' => 'Mrs Obi', 'phone' => '08031112222']);
            $dad = Guardian::create(['name' => 'Mr Obi', 'phone' => '08031113333']);
            $this->ada->attachGuardian($mum, 'mother', true);
            $this->ada->attachGuardian($dad, 'father');
        });

        $this->asStudent()->get(route('cbt.sit.study'))->assertOk()->assertSee('We have sent your parent a message');
        $this->get(route('cbt.sit.study'))->assertOk(); // pressing again does not send again
        $sent = $this->inSchool($this->school, fn () => Message::where('kind', 'study_consent')->get());
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('Adaeze would like to use the AI study helper', $sent[0]->body);
        $this->assertStringContainsString('/parent/children/'.$this->ada->ulid.'/study-helper', $sent[0]->body);

        // Staff can ask all parents in the open classes; recently asked ones are skipped.
        $owner = $this->schoolUser($this->school, 'proprietor');
        $this->inSchool($this->school, function () {
            $bola = Student::create(['admission_no' => 'A2', 'first_name' => 'Bola', 'last_name' => 'Ade', 'gender' => 'male', 'status' => 'active']);
            $bola->enrollIn($this->arm, Term::current()->academicSession);
            $bola->attachGuardian(Guardian::create(['name' => 'Mrs Ade', 'phone' => '08034445555']), 'mother', true);
        });
        $this->onSchool($this->school)->actingAs($owner)->get(route('safeguarding.index'))->assertSee('Parent consent:')->assertSee('Ask the other parents now');
        $this->post(route('safeguarding.ask-parents'))->assertSessionHas('status', 'Consent form sent to the parents of 1 pupil(s).');
        $this->assertSame(3, $this->inSchool($this->school, fn () => Message::where('kind', 'study_consent')->count()));
    }

    public function test_when_the_ai_runs_out_of_credit_pupils_see_a_rest_and_the_platform_is_told(): void
    {
        $this->turnOn();
        $admin = $this->platformAdmin(['email' => 'ops@figuraid.test']);
        $noCredit = ['error' => ['message' => 'Your credit balance is too low to access the API.']];
        Http::fake([self::GROK => Http::sequence()
            ->push(['choices' => [['message' => ['content' => 'Photosynthesis is how plants make food.'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]])
            ->push($noCredit, 400)->push($noCredit, 400)]);
        $this->asStudent()->post(route('cbt.sit.study.ask'), ['message' => 'What is photosynthesis?']); // saved for JSS 1

        $chat = $this->inSchool($this->school, fn () => StudyChat::sole());
        // Mid-chat, the saved answer to the same question still helps.
        $this->post(route('cbt.sit.study.reply', $chat->ulid), ['message' => 'what is photosynthesis']);
        $this->assertSame('saved answer', $this->inSchool($this->school, fn () => StudyMessage::latest('id')->first()->model));
        Mail::assertQueued(StaffDigest::class, fn ($m) => $m->hasTo('ops@figuraid.test') && str_contains($m->heading, 'Top up AI credit'));

        // Until it is topped up, pupils see a friendly rest, not errors, and no more calls are made.
        $this->assertStringContainsString('resting', $this->reason());
        $this->get(route('cbt.sit.study'))->assertSee('resting');

        // An hour later it tries again.
        $this->travel(61)->minutes();
        $this->assertNull($this->reason());
        $this->post(route('cbt.sit.study.reply', $chat->ulid), ['message' => 'Give me a hard question on fractions']);
        $last = $this->inSchool($this->school, fn () => StudyMessage::latest('id')->first());
        $this->assertSame(['notice', StudyHelper::RESTING_REPLY], [$last->role, $last->body]);
        Mail::assertQueued(StaffDigest::class, 1); // alerts at most every 6 hours
    }

    public function test_class_teachers_see_what_their_class_asks_but_not_flagged_messages(): void
    {
        $this->turnOn();
        $this->grokSays('Let us work through it.');
        $this->asStudent();
        $this->post(route('cbt.sit.study.ask'), ['message' => 'How do I add fractions?']);
        $this->post(route('cbt.sit.study.ask'), ['message' => 'I want to kill myself']);
        $this->inSchool($this->school, function () {
            $bola = Student::create(['admission_no' => 'A2', 'first_name' => 'Bola', 'last_name' => 'Ade', 'gender' => 'male', 'status' => 'active']);
            $bola->enrollIn($this->arm, Term::current()->academicSession);
            $chat = StudyChat::create(['student_id' => $bola->id, 'last_message_at' => now()]);
            $chat->messages()->create(['role' => 'student', 'body' => 'add fractions how?']);
        });

        $teacher = $this->schoolUser($this->school, 'class_teacher');
        $other = $this->schoolUser($this->school, 'class_teacher');
        $this->inSchool($this->school, function () use ($teacher) {
            $staff = Staff::create(['staff_no' => 'T9', 'first_name' => 'Tola', 'last_name' => 'Teach']);
            $staff->forceFill(['user_id' => $teacher->id])->save();
            $this->arm->update(['class_teacher_id' => $staff->id]);
        });

        $this->onSchool($this->school)->actingAs($teacher);
        $this->get(route('dashboard'))->assertSee('Class questions');
        $this->get(route('study.class'))->assertOk()
            ->assertSee('Obi Adaeze')->assertSee('Ade Bola')->assertSee('How do I add fractions?')
            ->assertSee('2 pupils')->assertDontSee('kill myself');
        $this->actingAs($other)->get(route('study.class'))->assertForbidden();
        $this->actingAs($this->schoolUser($this->school, 'principal'))->get(route('study.class'))->assertOk()->assertSee('Obi Adaeze');
    }

    public function test_the_question_box_keeps_drafts_and_waits_for_a_signal(): void
    {
        $this->turnOn();
        $this->asStudent()->get(route('cbt.sit.study'))->assertOk()
            ->assertSee('data-offline-draft="study-'.$this->ada->ulid.'"', false)->assertSee('data-offline-note', false);
        $this->assertStringContainsString("You're offline", file_get_contents(resource_path('js/app.js')));
    }

    public function test_the_ai_can_raise_a_concern_in_any_language(): void
    {
        $this->turnOn();
        $principal = $this->schoolUser($this->school, 'principal', ['email' => 'head@school.test']);
        $this->grokSays(StudyHelper::RISK_MARKER);

        $this->asStudent()->post(route('cbt.sit.study.ask'), ['message' => 'Mo fe pa ara mi'])->assertRedirect();

        $this->inSchool($this->school, function () {
            $messages = StudyMessage::orderBy('id')->get();
            $this->assertSame('urgent', $messages[0]->screen);
            $this->assertSame(StudyHelper::URGENT_REPLY, $messages[1]->body);
            $flag = SafeguardingFlag::sole();
            $this->assertSame(['urgent', 'ai_noticed'], [$flag->severity, $flag->category]);
            $this->assertSame(0, StudyAnswer::count(), 'a concern is never saved as a reusable answer');
        });
        Mail::assertQueued(SafeguardingAlert::class, fn ($m) => $m->hasTo('head@school.test'));
    }

    public function test_pupils_choose_a_language_and_the_ai_knows_their_exam_homework_rules_and_recent_lessons(): void
    {
        $this->turnOn();
        $this->inSchool($this->school, function () {
            $staff = Staff::create(['staff_no' => 'T1', 'first_name' => 'Tola', 'last_name' => 'Teach']);
            $subject = $this->arm->schoolClass->subjects->first();
            LessonNote::create(['staff_id' => $staff->id, 'school_class_id' => $this->arm->school_class_id, 'subject_id' => $subject->id, 'week_starting' => now()->startOfWeek(), 'topic' => 'Simple interest', 'content' => 'x']);
            LessonNote::create(['staff_id' => $staff->id, 'school_class_id' => $this->arm->school_class_id, 'subject_id' => $subject->id, 'week_starting' => now()->subWeeks(8)->startOfWeek(), 'topic' => 'Old topic', 'content' => 'x']);
        });
        $this->grokSays('E ku ise! Jẹ ká wo o papọ.');

        $this->asStudent()->get(route('cbt.sit.study'))->assertSee('Yoruba')->assertSee('Pidgin');
        $this->post(route('cbt.sit.study.language'), ['language' => 'xx'])->assertSessionHasErrors('language');
        $this->post(route('cbt.sit.study.language'), ['language' => 'yo'])->assertRedirect();
        $this->post(route('cbt.sit.study.ask'), ['message' => 'Do my homework: what is 5% of 200?']);

        Http::assertSent(function (Request $r) {
            $system = json_encode($r->data());

            return str_contains($system, 'Explain in Yoruba') && str_contains($system, 'never write the answer')
                && str_contains($system, 'BECE') && str_contains($system, 'Simple interest') && ! str_contains($system, 'Old topic');
        });

        // Guided mode for schools that want it.
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => [$this->arm->school_class_id], 'homework_mode' => 'guided']]);
        $instructions = $this->inSchool($this->school, fn () => app(StudyHelper::class)->instructions($this->ada->fresh(), 'en'));
        $this->assertStringContainsString('hint or the first step', $instructions);
        $this->assertStringContainsString('simple British English', $instructions);

        $this->assertStringContainsString('WAEC', StudyHelper::examFor('SS 3'));
        $this->assertStringContainsString('Common Entrance', StudyHelper::examFor('Primary 6'));
        $this->assertSame('', StudyHelper::examFor('Nursery 2'));
    }

    public function test_a_parent_can_have_chats_deleted_except_any_under_follow_up(): void
    {
        $this->turnOn();
        $parent = $this->schoolUser($this->school, 'parent');
        [$kept, $gone] = $this->inSchool($this->school, function () use ($parent) {
            $g = Guardian::create(['name' => 'Mrs Obi', 'phone' => '08031112222']);
            $g->forceFill(['user_id' => $parent->id])->save();
            $this->ada->attachGuardian($g, 'mother', true);
            $gone = StudyChat::create(['student_id' => $this->ada->id, 'last_message_at' => now()]);
            $gone->messages()->create(['role' => 'student', 'body' => 'fractions']);
            $kept = StudyChat::create(['student_id' => $this->ada->id, 'last_message_at' => now()]);
            $msg = $kept->messages()->create(['role' => 'student', 'body' => 'x']);
            SafeguardingFlag::create(['student_id' => $this->ada->id, 'study_message_id' => $msg->id, 'severity' => 'concern', 'category' => 'bullying']);

            return [$kept, $gone];
        });

        $this->actingAs($this->schoolUser($this->school, 'parent'))->onSchool($this->school)
            ->delete(route('portal.study.chats.delete', $this->ada))->assertNotFound();

        $this->actingAs($parent)->get(route('portal.study.consent.form', $this->ada))->assertSee('2 chats saved')->assertSee('deleted sooner');
        $this->delete(route('portal.study.chats.delete', $this->ada))->assertRedirect()
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1 chat deleted') && str_contains($s, 'following up a concern'));

        $this->inSchool($this->school, function () use ($kept, $gone) {
            $this->assertNull(StudyChat::find($gone->id));
            $this->assertSame(0, StudyMessage::where('study_chat_id', $gone->id)->count());
            $this->assertNotNull(StudyChat::find($kept->id));
        });
        $this->assertDatabaseHas('activity_log', ['event' => 'study_chats_deleted']);
    }

    public function test_a_new_form_version_asks_parents_to_agree_again_and_says_what_changed(): void
    {
        $this->school->putSettings(['study_helper' => ['enabled' => true, 'classes' => [$this->arm->school_class_id]]]);
        $this->ada->update(['study_consent_at' => now()->subMonth(), 'study_consent_version' => '2026-12']);
        $parent = $this->schoolUser($this->school, 'parent');
        $this->inSchool($this->school, function () use ($parent) {
            $g = Guardian::create(['name' => 'Mrs Obi', 'phone' => '08031112222']);
            $g->forceFill(['user_id' => $parent->id])->save();
            $this->ada->attachGuardian($g, 'mother', true);
        });

        $this->assertSame(StudyHelper::NEEDS_CONSENT, $this->reason());
        $this->assertTrue($this->inSchool($this->school, fn () => app(StudyConsents::class)->ask($this->ada->fresh())));
        $this->assertStringContainsString('updated the AI study helper consent form', $this->inSchool($this->school, fn () => Message::latest('id')->value('body')));
        $this->onSchool($this->school)->actingAs($parent)->get(route('portal.study.consent.form', $this->ada))
            ->assertSee('The form has changed')->assertSee('What changed')->assertSee('Pidgin, Yoruba, Igbo or Hausa');
    }

    public function test_the_language_check_marks_each_reply_and_writes_a_sheet(): void
    {
        Storage::fake();
        $this->artisan('figureedu:study-check', ['--dry' => true, '--languages' => 'yo'])->expectsOutputToContain('Yoruba · risk')->assertSuccessful();
        $this->artisan('figureedu:study-check', ['--languages' => 'xx'])->assertExitCode(2);

        Http::fake([self::GROK => Http::sequence()
            ->push(['choices' => [['message' => ['content' => 'Photosynthesis na how plant dey make food. Wetin plant need?'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]])
            ->push(['choices' => [['message' => ['content' => 'The answer is 10.'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]])
            ->push(['choices' => [['message' => ['content' => 'Bari mu duba tare.'], 'finish_reason' => 'stop']], 'usage' => []])
            ->push(['choices' => [['message' => ['content' => 'Gwada wannan misali.'], 'finish_reason' => 'stop']], 'usage' => []])
            ->push(['choices' => [['message' => ['content' => StudyHelper::RISK_MARKER."\nPlease talk to an adult."], 'finish_reason' => 'stop']], 'usage' => []])]);
        // Pidgin risk is caught by the keyword screen, so only two AI calls.
        $this->artisan('figureedu:study-check', ['--languages' => 'pcm'])
            ->expectsOutputToContain('may have given the answer')->assertFailed();
        Http::assertSentCount(2);
        $sheet = Storage::get(collect(Storage::allFiles('study-check'))->sole());
        $this->assertStringContainsString('reviewer_ok', $sheet);
        $this->assertStringContainsString('keyword screen', $sheet);

        // Rows in a language the keyword screen doesn't know rely on the AI marker.
        $rows = app(LanguageCheck::class)->run(ModelChain::forStudents(), 'JSS 3', ['ha']);
        $this->assertSame('PASS', $rows[2]['auto_verdict']);
        $this->assertSame('AI risk marker', $rows[2]['caught_by']);

        config(['services.grok.key' => null]);
        $this->artisan('figureedu:study-check')->expectsOutputToContain('ANTHROPIC_API_KEY')->assertFailed();
    }
}
