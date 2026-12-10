<?php

namespace App\Services\Assistant;

use App\Http\Controllers\Fees\PayController;
use App\Models\AiConversation;
use App\Models\AttendanceRecord;
use App\Models\HandoverTicket;
use App\Models\Instalment;
use App\Models\Invoice;
use App\Models\KnowledgeItem;
use App\Models\PaymentPromise;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\Student;
use App\Models\Term;
use App\Models\UnansweredQuestion;
use App\Services\Fees\Balance;
use App\Services\Fees\FeeClearance;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The only things the assistant can do. Every tool is read-only except
 * logging a promise to pay and creating a handover ticket; none can change
 * scores, fees or records. Child tools only ever see the identified
 * parent's own children: any other student reference is refused.
 */
class AssistantTools
{
    public const CHILD_TOOLS = ['get_my_children', 'get_balance', 'get_pay_link', 'get_attendance', 'get_result_status', 'log_promise_to_pay'];

    public function __construct(private KnowledgeBase $knowledge, private FeeClearance $clearance) {}

    /** Tool definitions for the model; child tools only for a parent we have identified. */
    public function definitions(bool $identifiedParent): array
    {
        $ref = ['type' => 'string', 'description' => 'The student_ref from get_my_children (or the child\'s first name).'];
        $tools = [
            ['name' => 'get_my_children', 'description' => 'List the children linked to this parent, with the student_ref to use in other tools. Call this first for any question about a child.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false]],
            ['name' => 'get_balance', 'description' => 'Outstanding school fees for one of this parent\'s children, with the next instalment if there is one.',
                'inputSchema' => ['type' => 'object', 'properties' => ['student_ref' => $ref], 'required' => ['student_ref'], 'additionalProperties' => false]],
            ['name' => 'get_pay_link', 'description' => 'A secure online payment link for a child\'s open fees invoice.',
                'inputSchema' => ['type' => 'object', 'properties' => ['student_ref' => $ref], 'required' => ['student_ref'], 'additionalProperties' => false]],
            ['name' => 'get_attendance', 'description' => 'Days present, absent and late for a child this week or this term.',
                'inputSchema' => ['type' => 'object', 'properties' => ['student_ref' => $ref, 'period' => ['type' => 'string', 'enum' => ['this_week', 'this_term']]],
                    'required' => ['student_ref', 'period'], 'additionalProperties' => false]],
            ['name' => 'get_result_status', 'description' => 'Whether a child\'s latest term result is published and whether the parent can view it (fee clearance). Does not return scores.',
                'inputSchema' => ['type' => 'object', 'properties' => ['student_ref' => $ref], 'required' => ['student_ref'], 'additionalProperties' => false]],
            ['name' => 'log_promise_to_pay', 'description' => 'Record the parent\'s promise to pay a child\'s fees by a date; the school is told and the parent is reminded on that day.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'student_ref' => $ref,
                    'promised_on' => ['type' => 'string', 'description' => 'Date as YYYY-MM-DD, within the next 60 days.'],
                    'amount_naira' => ['type' => ['number', 'null'], 'description' => 'Amount promised in naira, or null for the full balance.'],
                ], 'required' => ['student_ref', 'promised_on', 'amount_naira'], 'additionalProperties' => false]],
        ];
        $shared = [
            ['name' => 'get_school_calendar', 'description' => 'Current term, its dates and when next term resumes.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false]],
            ['name' => 'search_school_knowledge', 'description' => 'Search the school\'s published knowledge base (fees policy, bank details, uniform, books, hours, transport, rules, FAQs, circulars). Answer only from what it returns.',
                'inputSchema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']], 'required' => ['query'], 'additionalProperties' => false]],
            ['name' => 'create_handover_ticket', 'description' => 'Pass the conversation to school staff: complaints, disputes, sensitive matters, requests to change records, or anything you cannot answer confidently.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'category' => ['type' => 'string', 'enum' => array_keys(HandoverTicket::CATEGORIES)],
                    'summary' => ['type' => 'string', 'description' => 'Two or three sentences for staff: what the parent wants and anything you already told them.'],
                ], 'required' => ['category', 'summary'], 'additionalProperties' => false]],
        ];

        return array_map(fn ($t) => $t + ['strict' => true], $identifiedParent ? [...$tools, ...$shared] : $shared);
    }

    /** Run one tool call. Throws ToolRefused with a message the model may see. */
    public function run(string $name, array $input, AiConversation $conversation): array
    {
        if (in_array($name, self::CHILD_TOOLS, true) && ! $conversation->guardian_id) {
            throw new ToolRefused('This phone number is not linked to a parent at the school, so no child information can be shared.');
        }

        return match ($name) {
            'get_my_children' => ['children' => $this->children($conversation)->map(fn (Student $s) => [
                'student_ref' => $s->ulid, 'first_name' => $s->first_name, 'class' => $s->currentEnrollment?->classArm?->label(),
            ])->values()->all()],
            'get_balance' => $this->balance($this->child($conversation, $input)),
            'get_pay_link' => $this->payLink($this->child($conversation, $input)),
            'get_attendance' => $this->attendance($this->child($conversation, $input), $input['period'] ?? 'this_week'),
            'get_result_status' => $this->resultStatus($this->child($conversation, $input)),
            'log_promise_to_pay' => $this->promise($this->child($conversation, $input), $input, $conversation),
            'get_school_calendar' => $this->calendar(),
            'search_school_knowledge' => $this->search((string) ($input['query'] ?? ''), $conversation),
            'create_handover_ticket' => $this->handover($conversation, $input),
            default => throw new ToolRefused("Unknown tool {$name}."),
        };
    }

    /** @return Collection<int, Student> */
    public function children(AiConversation $conversation): Collection
    {
        return Student::with('currentEnrollment.classArm.schoolClass')->where('status', 'active')
            ->whereHas('guardians', fn ($q) => $q->where('guardians.id', $conversation->guardian_id))
            ->orderBy('first_name')->get();
    }

    private function child(AiConversation $conversation, array $input): Student
    {
        $ref = trim((string) ($input['student_ref'] ?? ''));
        $children = $this->children($conversation);
        $match = $children->firstWhere('ulid', $ref)
            ?? (($byName = $children->filter(fn ($c) => Str::lower($c->first_name) === Str::lower($ref)))->count() === 1 ? $byName->first() : null);

        if (! $match) {
            throw new ToolRefused('That student is not one of this parent\'s children. Information about other families is never shared.');
        }

        return $match;
    }

    private function openInvoice(Student $student): ?Invoice
    {
        return Invoice::with('lines')->where('student_id', $student->id)->open()->latest('id')->first();
    }

    private function balance(Student $student): array
    {
        $balance = Balance::forStudent($student);
        $invoice = $this->openInvoice($student);
        $next = $invoice ? Instalment::where('invoice_id', $invoice->id)->whereDate('due_on', '>=', today())->orderBy('due_on')->first() : null;

        return array_filter([
            'student' => $student->first_name,
            'balance_kobo' => max(0, $balance),
            'balance' => Money::format(max(0, $balance)),
            'credit' => $balance < 0 ? Money::format(-$balance) : null,
            'next_instalment' => $next && $balance > 0 ? ['amount' => Money::format($next->amount_kobo), 'due_on' => $next->due_on->format('j F Y')] : null,
        ], fn ($v) => $v !== null);
    }

    private function payLink(Student $student): array
    {
        $invoice = $this->openInvoice($student);
        $balance = Balance::forStudent($student);
        if (! $invoice || $balance <= 0) {
            return ['student' => $student->first_name, 'message' => 'There is nothing to pay right now.'];
        }

        return ['student' => $student->first_name, 'balance' => Money::format($balance), 'link' => PayController::link($invoice)];
    }

    private function attendance(Student $student, string $period): array
    {
        $term = Term::current();
        $query = AttendanceRecord::where('student_id', $student->id)->when($term, fn ($q) => $q->where('term_id', $term->id));
        if ($period === 'this_week') {
            $start = now(config('figureedu.timezone'))->startOfWeek();
            $query->whereDate('date', '>=', $start->toDateString());
        }
        $records = $query->get();

        return [
            'student' => $student->first_name,
            'period' => $period === 'this_week' ? 'this week' : 'this term',
            'present' => $records->where('status', 'present')->count(),
            'absent' => $records->where('status', 'absent')->count(),
            'late' => $records->where('status', 'late')->count(),
            'absent_dates' => $records->where('status', 'absent')->map(fn ($r) => Carbon::parse($r->date)->format('D j M'))->values()->all(),
        ];
    }

    private function resultStatus(Student $student): array
    {
        $latest = ResultSummary::with('term.academicSession')->where('student_id', $student->id)->get()
            ->filter(fn ($s) => ResultPublication::isLocked($s->term_id, $s->class_arm_id))
            ->sortByDesc(fn ($s) => $s->term->starts_on)->first();
        $current = Term::current();

        if (! $latest) {
            return ['student' => $student->first_name, 'published' => false,
                'message' => "{$student->first_name}'s results have not been published yet".($current ? " for {$current->label()}" : '').'.'];
        }
        $access = $this->clearance->resultAccess($student);

        return [
            'student' => $student->first_name,
            'published' => true,
            'term' => $latest->term->label(),
            'can_view' => $access !== 'none',
            'message' => $access === 'none'
                ? "{$student->first_name}'s {$latest->term->label()} result is published but can be viewed once fees are cleared."
                : "{$student->first_name}'s {$latest->term->label()} result is published. Log in to the parent portal to view it.",
        ];
    }

    private function promise(Student $student, array $input, AiConversation $conversation): array
    {
        try {
            $date = Carbon::createFromFormat('Y-m-d', (string) ($input['promised_on'] ?? ''), config('figureedu.timezone'))->startOfDay();
        } catch (\Throwable) {
            throw new ToolRefused('promised_on must be a date as YYYY-MM-DD.');
        }
        $today = now(config('figureedu.timezone'))->startOfDay();
        if ($date->lt($today) || $date->gt($today->copy()->addDays(60))) {
            throw new ToolRefused('The promised date must be between today and 60 days from now.');
        }
        $balance = Balance::forStudent($student);
        if ($balance <= 0) {
            return ['student' => $student->first_name, 'message' => 'There is no balance owing, so no promise is needed.'];
        }
        $amount = isset($input['amount_naira']) && $input['amount_naira'] !== null ? (int) round(((float) $input['amount_naira']) * 100) : null;

        PaymentPromise::create([
            'guardian_id' => $conversation->guardian_id, 'student_id' => $student->id, 'ai_conversation_id' => $conversation->id,
            'promised_on' => $date->toDateString(), 'amount_kobo' => $amount ? min($amount, $balance) : null, 'balance_kobo' => $balance,
        ]);

        return ['student' => $student->first_name, 'recorded' => true, 'promised_on' => $date->format('l j F Y'),
            'amount' => Money::format($amount ? min($amount, $balance) : $balance)];
    }

    private function calendar(): array
    {
        $term = Term::current()?->load('academicSession');
        if (! $term) {
            return ['current_term' => null, 'next_term_starts_on' => null];
        }
        $next = $term->next_term_starts_on ?? $term->following()?->starts_on;

        return [
            'current_term' => 'Current term: '.$term->label(),
            'term_starts_on' => $term->starts_on?->format('l j F Y'),
            'term_ends_on' => $term->ends_on?->format('l j F Y'),
            'next_term_starts_on' => $next?->format('l j F Y'),
            'calendar_notes' => KnowledgeItem::usable()->where('category', 'calendar')->where('source', '!=', 'system')->pluck('title')->all(),
        ];
    }

    private function search(string $query, AiConversation $conversation): array
    {
        $passages = $this->knowledge->search($query)->values()->all();
        if ($passages === []) {
            $question = $conversation->messages()->where('role', 'parent')->latest('id')->value('body') ?? $query;
            UnansweredQuestion::firstOrCreate(['ai_conversation_id' => $conversation->id, 'question' => Str::limit($question, 1000, '')]);
        }

        return ['passages' => $passages];
    }

    public function handover(AiConversation $conversation, array $input, string $reason = 'asked_by_assistant'): array
    {
        $category = array_key_exists($input['category'] ?? '', HandoverTicket::CATEGORIES) ? $input['category'] : 'other';
        $ticket = $conversation->tickets()->where('status', 'open')->first();
        if (! $ticket) {
            $ticket = HandoverTicket::create([
                'ai_conversation_id' => $conversation->id, 'guardian_id' => $conversation->guardian_id, 'category' => $category,
                'reason' => $reason, 'summary' => Str::limit((string) ($input['summary'] ?? 'Parent asked to speak with staff.'), 2000, ''),
                'assigned_role' => HandoverTicket::ROUTES[$category],
            ]);
        }
        $conversation->update(['status' => 'staff']);

        return ['ticket' => $ticket->ulid, 'passed_to' => str_replace('_', ' ', $ticket->assigned_role),
            'message' => 'Passed to the school. A member of staff will reply in this chat during school hours.'];
    }
}
