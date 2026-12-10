<?php

namespace App\Services\Admissions;

use App\Models\Application;
use App\Models\Enquiry;
use App\Models\EnquiryActivity;
use App\Models\MessageOptOut;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Enquiries from prospective parents. Each one gets a short sequence of
 * friendly follow-up messages (thank you, come and visit, apply, spaces are
 * filling, then a monthly check-in) until the family applies, enrols, says
 * STOP, or the school marks it lost. Applications and admissions move the
 * enquiry along on their own, matched by phone number.
 */
class EnquiryDesk
{
    public function __construct(private Messenger $messenger, private CurrentSchool $current) {}

    private function settings(): array
    {
        return (array) $this->current->get()->setting('enquiries');
    }

    /** A new enquiry, or the same family enquiring again. */
    public function record(array $data, ?User $by = null): Enquiry
    {
        $phone = Phone::normalize($data['phone']) ?? throw new RuntimeException('Enter a valid Nigerian phone number.');
        $data['phone'] = $phone;

        $enquiry = DB::transaction(function () use ($data, $by, $phone) {
            $existing = Enquiry::open()->where('phone', $phone)->latest('id')->first();
            if ($existing) {
                $existing->update(array_filter([
                    'child_name' => $data['child_name'] ?? null, 'school_class_id' => $data['school_class_id'] ?? null,
                    'email' => $data['email'] ?? null,
                ]) + ['notes' => trim(($existing->notes ? $existing->notes."\n" : '').($data['notes'] ?? '')) ?: null]);
                $this->log($existing, 'note', 'Enquired again ('.(Enquiry::SOURCES[$data['source'] ?? 'other'] ?? 'other').').'.(! empty($data['notes']) ? ' '.$data['notes'] : ''), $by);

                return $existing;
            }
            $auto = ($this->settings()['auto_follow_up'] ?? true) && ($data['auto_follow_up'] ?? true);
            $enquiry = Enquiry::create($data + [
                'stage' => 'new', 'follow_ups_sent' => 0, 'created_by' => $by?->id, 'auto_follow_up' => $auto,
                'next_follow_up_at' => $auto ? now() : null,
            ]);
            $this->log($enquiry, 'note', 'Enquiry recorded ('.(Enquiry::SOURCES[$enquiry->source] ?? $enquiry->source).').', $by);

            return $enquiry;
        });

        // The thank-you goes out straight away (the messenger holds it until quiet hours end).
        if ($enquiry->wasRecentlyCreated && $enquiry->auto_follow_up) {
            $this->followUp($enquiry);
        }

        return $enquiry;
    }

    /** Send every follow-up that is due. @return int sent */
    public function sendDue(): int
    {
        if (! ($this->settings()['auto_follow_up'] ?? true)) {
            return 0;
        }
        $sent = 0;
        Enquiry::due()->where('auto_follow_up', true)->whereIn('stage', ['new', 'contacted', 'visited'])->get()
            ->each(function (Enquiry $e) use (&$sent) {
                $sent += $this->followUp($e) ? 1 : 0;
            });

        return $sent;
    }

    /** The next message in the sequence. False if nothing was sent. */
    public function followUp(Enquiry $enquiry): bool
    {
        $settings = $this->settings();
        $sequence = $settings['sequence'] ?? [];
        $n = (int) $enquiry->follow_ups_sent;

        if (! $enquiry->isOpen() || $enquiry->stage === 'applied' || $n >= (int) ($settings['max_messages'] ?? 8)) {
            $enquiry->update(['next_follow_up_at' => null]);

            return false;
        }
        if (MessageOptOut::where('phone', $enquiry->phone)->exists()) {
            $enquiry->update(['next_follow_up_at' => null, 'auto_follow_up' => false]);
            $this->log($enquiry, 'note', 'Follow-ups stopped: the parent replied STOP.');

            return false;
        }

        $template = $sequence[$n][1] ?? 'enquiry_checkin';
        $body = $this->render($enquiry, $template);
        $this->messenger->send($enquiry->phone, $body, 'enquiry', ['enquiry_id' => $enquiry->id]);

        $enquiry->forceFill([
            'follow_ups_sent' => $n + 1,
            'last_contacted_at' => now(),
            'stage' => $enquiry->stage === 'new' ? 'contacted' : $enquiry->stage,
        ]);
        $enquiry->next_follow_up_at = $this->nextAt($enquiry);
        $enquiry->save();
        $this->log($enquiry, 'message', 'Automatic follow-up sent: '.(config('figureedu.message_templates.'.$template.'.name') ?? $template).'.');

        return true;
    }

    /** When the next automatic message is due, or null when the sequence is over. */
    public function nextAt(Enquiry $enquiry): ?Carbon
    {
        $settings = $this->settings();
        $sequence = $settings['sequence'] ?? [];
        $n = $enquiry->follow_ups_sent;
        if ($n >= (int) ($settings['max_messages'] ?? 8)) {
            return null;
        }
        if (isset($sequence[$n])) {
            return $enquiry->created_at->copy()->addDays((int) $sequence[$n][0])->max(now()->addHour());
        }
        $every = (int) ($settings['then_every_days'] ?? 30);

        return $every > 0 ? now()->addDays($every) : null;
    }

    public function render(Enquiry $enquiry, string $template): string
    {
        $school = $this->current->get();
        $apply = $school->hasModule('admissions') && $school->setting('admissions.open') ? ' Apply online: '.route('apply.create') : '';

        return Templates::render($template, [
            'name' => $enquiry->parent_name, 'school' => $school->name, 'phone' => $school->phone ? Phone::local($school->phone) : '',
            'class' => $enquiry->schoolClass?->name ?? 'the new session',
            'child' => $enquiry->child_name ? ' '.$enquiry->child_name : '',
            'apply' => $apply,
        ]);
    }

    /** A message typed by staff. */
    public function message(Enquiry $enquiry, string $body, User $by): void
    {
        $this->messenger->send($enquiry->phone, $body, 'enquiry', ['enquiry_id' => $enquiry->id]);
        $enquiry->update(['last_contacted_at' => now(), 'stage' => $enquiry->stage === 'new' ? 'contacted' : $enquiry->stage]);
        $this->log($enquiry, 'message', $body, $by);
    }

    public function move(Enquiry $enquiry, string $stage, User $by, ?string $reason = null): void
    {
        if (! array_key_exists($stage, Enquiry::STAGES)) {
            throw new RuntimeException('Unknown stage.');
        }
        if ($stage === $enquiry->stage) {
            return;
        }
        $from = Enquiry::STAGES[$enquiry->stage];
        $enquiry->update([
            'stage' => $stage,
            'lost_reason' => $stage === 'lost' ? $reason : null,
            'next_follow_up_at' => in_array($stage, ['new', 'contacted', 'visited'], true) && $enquiry->auto_follow_up ? ($enquiry->next_follow_up_at ?? $this->nextAt($enquiry)) : null,
            'converted_at' => $stage === 'enrolled' ? ($enquiry->converted_at ?? now()) : $enquiry->converted_at,
        ]);
        $this->log($enquiry, 'stage', "{$from} → ".Enquiry::STAGES[$stage].($reason ? ": {$reason}" : '').'.', $by);
    }

    public function log(Enquiry $enquiry, string $kind, string $body, ?User $by = null): EnquiryActivity
    {
        return $enquiry->activities()->create(['kind' => $kind, 'body' => $body, 'user_id' => $by?->id]);
    }

    /** An application from the same phone moves the enquiry to "applied". */
    public function applied(Application $application): void
    {
        $phone = Phone::normalize($application->parent_phone) ?? $application->parent_phone;
        $enquiry = Enquiry::open()->where('phone', $phone)->latest('id')->first();
        if (! $enquiry) {
            return;
        }
        $enquiry->update(['stage' => 'applied', 'application_id' => $application->id, 'next_follow_up_at' => null]);
        $this->log($enquiry, 'stage', 'Applied online: application '.$application->number.' for '.$application->fullName().'.');
    }

    /** Admission closes the enquiry as enrolled; no more follow-ups. */
    public function enrolled(Application $application, Student $student): void
    {
        $phone = Phone::normalize($application->parent_phone) ?? $application->parent_phone;
        $enquiry = Enquiry::where(fn ($q) => $q->where('application_id', $application->id)->orWhere(fn ($q) => $q->open()->where('phone', $phone)))
            ->latest('id')->first();
        if (! $enquiry) {
            return;
        }
        $enquiry->update(['stage' => 'enrolled', 'student_id' => $student->id, 'application_id' => $application->id, 'converted_at' => now(), 'next_follow_up_at' => null]);
        $this->log($enquiry, 'stage', 'Enrolled: '.$student->fullName().' ('.$student->admission_no.').');
    }

    /**
     * Conversion and pipeline numbers for the board and the dashboard.
     *
     * @return array{open: int, due: int, this_month: int, enrolled_this_month: int, conversion: ?int, by_source: array<string, array{total: int, enrolled: int}>}
     */
    public function stats(): array
    {
        $since = now(config('figureedu.timezone'))->startOfMonth()->utc();
        $closed = Enquiry::whereIn('stage', ['enrolled', 'lost'])->count();
        $enrolled = Enquiry::where('stage', 'enrolled')->count();
        $bySource = Enquiry::selectRaw("source, count(*) as total, sum(case when stage = 'enrolled' then 1 else 0 end) as enrolled")
            ->groupBy('source')->get()->mapWithKeys(fn ($r) => [$r->source => ['total' => (int) $r->total, 'enrolled' => (int) $r->enrolled]])->all();

        return [
            'open' => Enquiry::open()->count(),
            'due' => Enquiry::due()->count(),
            'this_month' => Enquiry::where('created_at', '>=', $since)->count(),
            'enrolled_this_month' => Enquiry::where('stage', 'enrolled')->where('converted_at', '>=', $since)->count(),
            'conversion' => $closed ? (int) round($enrolled / $closed * 100) : null,
            'by_source' => $bySource,
        ];
    }
}
