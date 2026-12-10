<?php

namespace App\Services\Platform;

use App\Models\HandoverTicket;
use App\Models\InvoiceLine;
use App\Models\School;
use App\Models\Score;
use App\Models\SiteVisit;
use App\Models\StoreOrder;
use App\Models\SupportTicket;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;

/**
 * Figuraid's view of how each school is doing: last login by role, scores
 * entered vs expected, fees collected vs expected this term, open support
 * tickets and parent handovers, and days since the last visit.
 */
class SchoolHealth
{
    public const ROLES = ['proprietor', 'principal', 'bursar', 'class_teacher', 'subject_teacher', 'parent'];

    public function __construct(private CurrentSchool $current) {}

    public function for(School $school): array
    {
        return $this->current->run($school, function () use ($school) {
            $term = Term::current();

            $logins = User::query()->join('model_has_roles', fn ($j) => $j->on('model_has_roles.model_id', '=', 'users.id')
                ->where('model_has_roles.model_type', User::class))
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->whereIn('roles.name', self::ROLES)
                ->groupBy('roles.name')->selectRaw('roles.name as role, max(users.last_login_at) as last')->pluck('last', 'role');

            $expectedGrids = TeacherAssignment::count();
            $startedGrids = $term ? Score::where('term_id', $term->id)->whereNotNull('value')
                ->select('class_arm_id', 'subject_id')->distinct()->get()->count() : 0;

            $fees = $term ? InvoiceLine::query()->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
                ->where('invoices.term_id', $term->id)->where('invoices.status', '!=', 'void')
                ->selectRaw('sum(invoice_lines.amount_kobo - invoice_lines.discount_kobo) as expected, sum(invoice_lines.paid_kobo) as collected')->first() : null;

            $lastVisit = SiteVisit::max('visited_on');

            return [
                'school' => $school,
                'logins' => collect(self::ROLES)->mapWithKeys(fn ($r) => [$r => $logins[$r] ?? null])->all(),
                'grids' => ['started' => $startedGrids, 'expected' => $expectedGrids],
                'fees' => ['collected' => (int) ($fees->collected ?? 0), 'expected' => (int) ($fees->expected ?? 0)],
                'open_tickets' => SupportTicket::where('status', '!=', 'resolved')->count(),
                'open_handovers' => HandoverTicket::where('status', 'open')->count(),
                // Usage only: how many store orders, never their value (stock and sales stay private to the school).
                'store_orders' => $school->hasModule('inventory') ? StoreOrder::where('created_at', '>=', now()->subDays(30))->count() : null,
                'days_since_visit' => $lastVisit ? (int) now()->startOfDay()->diffInDays($lastVisit, true) : null,
            ];
        });
    }
}
