<?php

namespace App\Services\Platform;

use App\Models\AiMessage;
use App\Models\Message;
use App\Models\School;
use App\Support\Tenancy\SchoolScope;
use Carbon\CarbonImmutable;

/**
 * WhatsApp, SMS and AI usage per school for a month, against the plan's
 * allowance, with what it cost Figuraid and the plan revenue for the same
 * month, so pricing can be checked against real costs. WhatsApp sent from
 * a school's own number is billed to the school by Meta, so it is counted
 * but not costed.
 */
class PlatformUsage
{
    public function __construct(private PlatformBilling $billing) {}

    /** @return list<array<string, mixed>> */
    public function month(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $usage = config('figureedu.usage');
        $costs = $usage['unit_costs_kobo'];

        $messages = Message::withoutGlobalScope(SchoolScope::class)->where('status', 'sent')->whereBetween('sent_at', [$from, $to])
            ->selectRaw("school_id, channel, coalesce(sender, 'shared') as sender, count(*) as n")->groupBy('school_id', 'channel', 'sender')->get()
            ->groupBy('school_id');

        $ai = AiMessage::withoutGlobalScope(SchoolScope::class)->where('role', 'assistant')->whereBetween('created_at', [$from, $to])
            ->get(['school_id', 'meta'])->groupBy('school_id')
            ->map(fn ($rows) => ['replies' => $rows->count(), 'tokens' => (int) $rows->sum(fn ($r) => ($r->meta['usage']['input'] ?? 0) + ($r->meta['usage']['output'] ?? 0))]);

        return School::orderBy('name')->get()->map(function (School $school) use ($messages, $ai, $usage, $costs) {
            $students = $this->billing->activeStudents($school);
            $m = $messages->get($school->id, collect());
            $sms = (int) $m->where('channel', 'sms')->sum('n');
            $waShared = (int) $m->where('channel', 'whatsapp')->where('sender', '!=', 'own')->sum('n');
            $waOwn = (int) $m->where('channel', 'whatsapp')->where('sender', 'own')->sum('n');
            $aiRow = $ai->get($school->id, ['replies' => 0, 'tokens' => 0]);
            $allow = $usage['allowances'][$school->plan] ?? ['sms' => 0, 'whatsapp' => 0, 'ai' => 0];

            $cost = $sms * $costs['sms'] + $waShared * $costs['whatsapp'] + (int) round($aiRow['tokens'] / 1000 * $costs['ai_per_1k_tokens']);
            $revenue = (int) round($students * (int) config('figureedu.plans.'.$school->plan.'.price_per_student_kobo', 0) / max(1, $usage['months_per_term']));

            return [
                'school' => $school, 'students' => $students,
                'sms' => ['used' => $sms, 'allowance' => $students * $allow['sms']],
                'whatsapp' => ['used' => $waShared, 'own' => $waOwn, 'allowance' => $students * $allow['whatsapp']],
                'ai' => ['used' => $aiRow['replies'], 'tokens' => $aiRow['tokens'], 'allowance' => $students * $allow['ai']],
                'cost_kobo' => $cost, 'revenue_kobo' => $revenue,
                'cost_share' => $revenue > 0 ? round($cost / $revenue * 100, 1) : null,
            ];
        })->all();
    }
}
