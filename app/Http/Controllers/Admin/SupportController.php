<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SiteVisit;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Support\SupportDesk;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Figuraid's view of every school's support room, the ticket log and visit reports. */
class SupportController extends Controller
{
    private function ticket(string $ulid): SupportTicket
    {
        return SupportTicket::withoutGlobalScope(SchoolScope::class)->with('school')->where('ulid', $ulid)->firstOrFail();
    }

    public function index(Request $request): View
    {
        $tickets = SupportTicket::withoutGlobalScope(SchoolScope::class)->with(['school', 'raiser' => fn ($q) => $q->withoutGlobalScopes()])
            ->when($request->string('status')->value() ?: 'active', fn ($q, $s) => $s === 'active' ? $q->where('status', '!=', 'resolved') : ($s === 'all' ? $q : $q->where('status', $s)))
            ->when($request->filled('school'), fn ($q) => $q->whereHas('school', fn ($s) => $s->where('slug', $request->string('school'))))
            ->orderByRaw("case priority when 'urgent' then 0 when 'normal' then 1 else 2 end")->oldest()->paginate(30)->withQueryString();

        $resolved = SupportTicket::withoutGlobalScope(SchoolScope::class)->whereNotNull('first_response_at')->where('created_at', '>=', now()->subDays(30))->get();

        return view('admin.support.index', [
            'tickets' => $tickets,
            'avgResponse' => $resolved->isEmpty() ? null : (int) round($resolved->avg(fn ($t) => $t->responseMinutes())),
            'avgResolve' => ($done = $resolved->whereNotNull('resolved_at'))->isEmpty() ? null : round($done->avg(fn ($t) => $t->created_at->diffInMinutes($t->resolved_at)) / 60, 1),
        ]);
    }

    public function show(string $ticket): View
    {
        $ticket = $this->ticket($ticket);
        $ticket->setRelation('messages', SupportMessage::withoutGlobalScope(SchoolScope::class)->with('user')->where('support_ticket_id', $ticket->id)->orderBy('id')->get());

        return view('admin.support.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, string $ticket, CurrentSchool $current): RedirectResponse
    {
        $ticket = $this->ticket($ticket);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'], 'resolve' => ['boolean']]);
        $current->run($ticket->school, function () use ($ticket, $request, $data) {
            $desk = app(SupportDesk::class);
            $desk->post($ticket, $request->user(), $data['body'], true, $request->file('attachment'));
            if ($data['resolve'] ?? false) {
                $desk->resolve($ticket);
            }
        });

        return back()->with('status', 'Reply sent.');
    }

    public function attachment(string $ticket, int $message): Response
    {
        $ticket = $this->ticket($ticket);
        $msg = SupportMessage::withoutGlobalScope(SchoolScope::class)->where(['support_ticket_id' => $ticket->id, 'id' => $message])->whereNotNull('attachment_path')->firstOrFail();

        return Storage::disk('local')->download($msg->attachment_path, $msg->attachment_name);
    }

    public function visits(Request $request): View
    {
        return view('admin.support.visits', [
            'visits' => SiteVisit::withoutGlobalScope(SchoolScope::class)->with('school')->latest('visited_on')->paginate(30),
            'schools' => School::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function storeVisit(Request $request, CurrentSchool $current): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'exists:schools,id'],
            'visited_on' => ['required', 'date', 'before_or_equal:today'],
            'visitor' => ['required', 'string', 'max:120'],
            'work_done' => ['required', 'string', 'max:5000'],
            'follow_ups' => ['nullable', 'string', 'max:2000'],
        ]);
        $current->run(School::findOrFail($data['school_id']), fn () => SiteVisit::create(collect($data)->except('school_id')->all()));

        return back()->with('status', 'Visit recorded. The school can sign it off from its support page.');
    }
}
