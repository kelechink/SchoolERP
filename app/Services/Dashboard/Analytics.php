<?php

namespace App\Services\Dashboard;

use App\Models\AttendanceRecord;
use App\Models\Enquiry;
use App\Models\InsightReport;
use App\Models\InvoiceLine;
use App\Models\LeaveRequest;
use App\Models\LessonNote;
use App\Models\Payment;
use App\Models\ResultPublication;
use App\Models\SchoolClass;
use App\Models\SubjectResult;
use App\Models\Term;
use App\Models\User;
use App\Services\Messaging\ParentChat;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The analytics behind the dashboard: trends over a chosen period, the
 * change against the period before it, breakdowns and an attention board.
 * Dates are school time (Lagos); stored timestamps are UTC.
 */
class Analytics
{
    public const RANGES = ['7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'term' => 'This term'];

    private function tz(): string
    {
        return config('figureedu.timezone');
    }

    /** @return array{key: string, label: string, from: Carbon, to: Carbon, prevFrom: Carbon, prevTo: Carbon, weekly: bool} */
    public function range(?string $key, ?Term $term): array
    {
        $key = array_key_exists((string) $key, self::RANGES) ? $key : '30d';
        $to = now()->setTimezone($this->tz())->endOfDay();
        if ($key === 'term' && $term) {
            $from = Carbon::parse($term->starts_on->toDateString(), $this->tz())->startOfDay();
        } else {
            $key = $key === 'term' ? '30d' : $key;
            $from = $to->copy()->subDays((int) $key - 1)->startOfDay();
        }
        $days = (int) $from->diffInDays($to) + 1;

        return ['key' => $key, 'label' => self::RANGES[$key], 'from' => $from, 'to' => $to,
            'prevFrom' => $from->copy()->subDays($days), 'prevTo' => $from->copy()->subSecond(), 'weekly' => $days > 31];
    }

    private function utc(Carbon $c): Carbon
    {
        return $c->copy()->utc();
    }

    private static function change(float|int|null $now, float|int|null $before): ?float
    {
        if ($now === null || $before === null || (float) $before === 0.0) {
            return null;
        }

        return round(($now - $before) / abs($before) * 100, 1);
    }

    /** Buckets (day or ISO week) between two dates, in order, keyed Y-m-d of the bucket start. */
    private function buckets(array $r): array
    {
        $out = [];
        $cursor = $r['weekly'] ? $r['from']->copy()->startOfWeek() : $r['from']->copy();
        while ($cursor->lte($r['to'])) {
            $out[$cursor->toDateString()] = [
                'start' => $cursor->copy(),
                'label' => $r['weekly'] ? 'w/c '.$cursor->format('j M') : $cursor->format('D j M'),
                'short' => $cursor->format('j M'),
                'value' => 0,
            ];
            $cursor->add($r['weekly'] ? '1 week' : '1 day');
        }

        return $out;
    }

    private function bucketKey(Carbon $local, bool $weekly): string
    {
        return ($weekly ? $local->copy()->startOfWeek() : $local)->toDateString();
    }

    /** Money received per day/week in the range. */
    public function collections(array $r): array
    {
        $buckets = $this->buckets($r);
        $rows = Payment::where('status', 'successful')->whereBetween('paid_at', [$this->utc($r['from']), $this->utc($r['to'])])->get(['paid_at', 'amount_kobo']);
        foreach ($rows as $p) {
            $k = $this->bucketKey($p->paid_at->copy()->setTimezone($this->tz()), $r['weekly']);
            if (isset($buckets[$k])) {
                $buckets[$k]['value'] += (int) $p->amount_kobo;
            }
        }
        $total = (int) $rows->sum('amount_kobo');
        $before = (int) Payment::where('status', 'successful')->whereBetween('paid_at', [$this->utc($r['prevFrom']), $this->utc($r['prevTo'])])->sum('amount_kobo');

        return ['series' => array_values($buckets), 'total' => $total, 'count' => $rows->count(), 'previous' => $before, 'change' => self::change($total, $before)];
    }

    /** Daily attendance rate (present or late) on days a register was taken. */
    public function attendance(array $r): array
    {
        $rows = AttendanceRecord::whereBetween('date', [$r['from']->toDateString(), $r['to']->toDateString()])
            ->selectRaw("date, count(*) as n, sum(case when status in ('present','late') then 1 else 0 end) as here")
            ->groupBy('date')->orderBy('date')->get();
        $series = $rows->map(fn ($row) => [
            'label' => Carbon::parse((string) $row->date)->format('D j M'),
            'short' => Carbon::parse((string) $row->date)->format('j M'),
            'value' => $row->n ? round($row->here / $row->n * 100, 1) : 0,
            'n' => (int) $row->n,
        ])->values()->all();
        $rate = fn ($q) => ($x = (clone $q)->selectRaw("count(*) as n, sum(case when status in ('present','late') then 1 else 0 end) as here")->first())->n
            ? round($x->here / $x->n * 100, 1) : null;
        $now = $rate(AttendanceRecord::whereBetween('date', [$r['from']->toDateString(), $r['to']->toDateString()]));
        $before = $rate(AttendanceRecord::whereBetween('date', [$r['prevFrom']->toDateString(), $r['prevTo']->toDateString()]));

        return ['series' => $series, 'rate' => $now, 'previous' => $before, 'points' => $now !== null && $before !== null ? round($now - $before, 1) : null];
    }

    /** Expected and collected fees per class this term, most outstanding first. */
    public function feesByClass(Term $term): Collection
    {
        $rows = InvoiceLine::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->join('enrollments', fn ($j) => $j->on('enrollments.student_id', '=', 'invoices.student_id')->where('enrollments.academic_session_id', $term->academic_session_id))
            ->join('class_arms', 'class_arms.id', '=', 'enrollments.class_arm_id')
            ->where('invoices.term_id', $term->id)->whereIn('invoices.status', ['open', 'paid'])
            ->groupBy('class_arms.school_class_id')
            ->selectRaw('class_arms.school_class_id as class_id, sum(invoice_lines.amount_kobo - invoice_lines.discount_kobo) as expected, sum(invoice_lines.paid_kobo) as collected')
            ->get();
        $classes = SchoolClass::whereIn('id', $rows->pluck('class_id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => [
            'class' => $classes[$r->class_id] ?? null,
            'expected' => (int) $r->expected,
            'collected' => (int) $r->collected,
            'outstanding' => max(0, (int) $r->expected - (int) $r->collected),
        ])->filter(fn ($r) => $r['class'] && $r['expected'] > 0)->sortBy(fn ($r) => $r['class']->level)->values();
    }

    /** How far families get from first contact to enrolment, for enquiries made in the range. */
    public function funnel(array $r): array
    {
        $order = ['new' => 0, 'contacted' => 1, 'visited' => 2, 'applied' => 3, 'enrolled' => 4];
        $stages = Enquiry::whereBetween('created_at', [$this->utc($r['from']), $this->utc($r['to'])])->pluck('stage');
        if ($stages->isEmpty()) {
            $stages = Enquiry::pluck('stage'); // a quiet period: show all-time so the chart still teaches
            $allTime = true;
        }
        $reached = array_fill_keys(array_keys($order), 0);
        foreach ($stages as $s) {
            $level = $order[$s] ?? 0; // lost families count as enquiries only
            foreach ($order as $stage => $i) {
                if ($i <= $level) {
                    $reached[$stage]++;
                }
            }
        }
        $labels = ['new' => 'Enquired', 'contacted' => 'Contacted', 'visited' => 'Visited', 'applied' => 'Applied', 'enrolled' => 'Enrolled'];
        $top = max(1, $reached['new']);

        return [
            'steps' => collect($reached)->map(fn ($n, $k) => ['label' => $labels[$k], 'value' => $n, 'pct' => round($n / $top * 100)])->values()->all(),
            'conversion' => $reached['new'] ? round($reached['enrolled'] / $reached['new'] * 100, 1) : null,
            'open' => Enquiry::open()->count(),
            'all_time' => $allTime ?? false,
        ];
    }

    /** Average score per subject this term (published or not), best first. */
    public function subjects(Term $term): Collection
    {
        return SubjectResult::where('subject_results.term_id', $term->id)
            ->join('subjects', 'subjects.id', '=', 'subject_results.subject_id')
            ->groupBy('subjects.id', 'subjects.name')
            ->selectRaw('subjects.name as name, avg(subject_results.total) as average, count(*) as n')
            ->get()->map(fn ($r) => ['label' => $r->name, 'value' => round((float) $r->average, 1), 'n' => (int) $r->n])
            ->sortByDesc('value')->values();
    }

    /**
     * Things waiting on someone, like a board's "needs attention" column.
     *
     * @return list<array{label: string, count: int, url: string, tone: string, hint: string}>
     */
    public function attention(User $user): array
    {
        $term = Term::current();
        $school = app(CurrentSchool::class)->get();
        $items = [];
        $add = function (bool $allowed, string $label, callable $count, string $url, string $tone, string $hint) use (&$items) {
            if ($allowed && ($n = (int) $count()) > 0) {
                $items[] = compact('label', 'url', 'tone', 'hint') + ['count' => $n];
            }
        };
        $add($user->can('payments.approve') || $user->can('fees.manage'), 'Payments to approve', fn () => Payment::where('status', 'pending_approval')->count(),
            route('fees.payments', ['status' => 'pending_approval']), 'serious', 'Bank transfers with proof, waiting for a check');
        $add($user->can('leave.approve') && $school->hasModule('staff_attendance'), 'Leave requests', fn () => LeaveRequest::where('status', 'pending')->count(),
            route('leave.index'), 'warning', 'Staff waiting for a decision');
        $add($user->can('lesson_notes.review') && $school->hasModule('staff_attendance'), 'Lesson notes to review', fn () => LessonNote::where('status', 'submitted')->count(),
            route('lesson-notes.index', ['status' => 'submitted']), 'warning', 'Submitted by teachers this week');
        $add($user->can('results.approve') && $term !== null, 'Results to approve', fn () => ResultPublication::where(['term_id' => $term?->id, 'status' => 'draft'])->whereNotNull('computed_at')->count(),
            route('results.home'), 'warning', 'Classes with computed results, not yet approved');
        $add($user->can('results.publish') && $term !== null, 'Results to publish', fn () => ResultPublication::where(['term_id' => $term?->id, 'status' => 'approved'])->count(),
            route('results.home'), 'good', 'Approved and ready for parents');
        $add($user->can('enquiries.manage') && $school->hasModule('enquiries'), 'Enquiries to call', fn () => Enquiry::open()->whereNull('next_follow_up_at')->where('updated_at', '<', now()->subDays(7))->count(),
            route('enquiries.index'), 'serious', 'Open families with no contact for a week');
        $add($user->canAny(['chat.manage', 'messages.send']) && $school->hasModule('communication') && \Route::has('chat.index'), 'Unread parent messages',
            fn () => app(ParentChat::class)->staffUnreadDirect($user), route('chat.index'), 'critical', 'Private messages from families');
        $add($user->can('results.review') && $school->hasModule('ai_insights'), 'Students at risk',
            fn () => InsightReport::where('week_starting', '>=', now()->subDays(13)->toDateString())->orderByDesc('week_starting')->first()?->data['at_risk_total'] ?? 0,
            route('insights.index'), 'serious', 'From this week\'s AI insight');

        return $items;
    }

    /** A small daily series for a stat tile's sparkline. */
    public function spark(array $series): array
    {
        return array_map(fn ($p) => (float) $p['value'], $series);
    }

    public function newEnquiries(array $r): array
    {
        $now = Enquiry::whereBetween('created_at', [$this->utc($r['from']), $this->utc($r['to'])])->count();
        $before = Enquiry::whereBetween('created_at', [$this->utc($r['prevFrom']), $this->utc($r['prevTo'])])->count();

        return ['count' => $now, 'previous' => $before, 'change' => self::change($now, $before)];
    }

    /** Families who have paid nothing this term, for the outstanding tile. */
    public function unpaidFamilies(Term $term): int
    {
        return (int) DB::table('invoices')->where('term_id', $term->id)->where('status', 'open')
            ->whereNotExists(fn ($q) => $q->from('invoice_lines')->whereColumn('invoice_lines.invoice_id', 'invoices.id')->where('paid_kobo', '>', 0))
            ->where('school_id', $term->school_id)->count();
    }
}
