<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** A school's assistant settings: name, tone, jobs, approvals and limits. */
class AiAssistant extends Model
{
    use BelongsToSchool;

    public const JOBS = [
        'answer_parents' => 'Answer parent questions 24/7',
        'fee_followup' => 'Fee follow-up and promise-to-pay reminders',
        'handover' => 'Hand complaints and anything unsure to staff',
        'morning_summary' => 'Morning summary of parent messages for staff',
    ];

    public const TONES = ['warm' => 'Warm and friendly', 'formal' => 'Formal', 'brief' => 'Brief and to the point'];

    /** Messages only the assistant sends: all of them stop when it is turned off. */
    public const KINDS = ['assistant_reply', 'promise_reminder'];

    protected $fillable = ['enabled', 'name', 'tone', 'jobs', 'approval_kinds', 'monthly_message_cap', 'whatsapp_phone_number_id', 'rate_limit_per_hour'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'jobs' => 'array', 'approval_kinds' => 'array', 'monthly_message_cap' => 'integer', 'rate_limit_per_hour' => 'integer'];
    }

    /** The current school's settings row (created with defaults on first use). */
    public static function forSchool(School $school): self
    {
        return static::where('school_id', $school->id)->first() ?? static::create([
            'name' => str($school->name)->limit(40, '')->append(' Assistant')->toString(),
            'jobs' => array_keys(self::JOBS),
            'approval_kinds' => [],
        ]);
    }

    public function jobOn(string $job): bool
    {
        return $this->enabled && in_array($job, $this->jobs ?? [], true);
    }

    public function needsApproval(string $kind): bool
    {
        return in_array($kind, $this->approval_kinds ?? [], true);
    }

    /** WhatsApp messages the assistant has sent (or queued) this calendar month. */
    public function sentThisMonth(): int
    {
        return Message::whereIn('kind', self::KINDS)->whereIn('status', ['queued', 'sent'])
            ->where('created_at', '>=', now()->setTimezone(config('figureedu.timezone'))->startOfMonth()->utc())->count();
    }

    public function overCap(): bool
    {
        return $this->sentThisMonth() >= $this->monthly_message_cap;
    }
}
