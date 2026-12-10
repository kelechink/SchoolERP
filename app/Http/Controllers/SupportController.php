<?php

namespace App\Http\Controllers;

use App\Models\SiteVisit;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\Support\SupportDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The school's private support room with Figuraid, and the visit log. */
class SupportController extends Controller
{
    private const FILE_RULES = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];

    public function index(Request $request): View
    {
        return view('support.index', [
            'tickets' => SupportTicket::with('raiser')->withCount('messages')
                ->orderByRaw("case when status = 'resolved' then 1 else 0 end")->latest('updated_at')->paginate(20),
            'visits' => SiteVisit::with('signer')->latest('visited_on')->limit(12)->get(),
            'contact' => config('figureedu.support.contact_name'),
        ]);
    }

    public function store(Request $request, SupportDesk $desk): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['nullable', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'body' => ['required', 'string', 'max:5000'],
            'attachment' => self::FILE_RULES,
        ]);
        $ticket = $desk->open($request->user(), $data, $request->file('attachment'));

        return redirect()->route('support.show', $ticket)->with('status', 'Sent to Figuraid. '.($ticket->priority === 'urgent' ? 'Urgent requests are answered within 30 minutes.' : 'We reply within 4 working hours.'));
    }

    public function show(SupportTicket $ticket): View
    {
        return view('support.show', ['ticket' => $ticket->load(['messages.user', 'raiser'])]);
    }

    public function reply(Request $request, SupportTicket $ticket, SupportDesk $desk): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'attachment' => self::FILE_RULES]);
        $desk->post($ticket, $request->user(), $data['body'], false, $request->file('attachment'));

        return back()->with('status', 'Reply sent.');
    }

    public function resolve(SupportTicket $ticket, SupportDesk $desk): RedirectResponse
    {
        $desk->resolve($ticket);

        return back()->with('status', 'Marked as solved. Reply on it any time to reopen it.');
    }

    public function attachment(SupportTicket $ticket, SupportMessage $message): Response
    {
        abort_unless($message->support_ticket_id === $ticket->id && $message->attachment_path, 404);

        return Storage::disk('local')->download($message->attachment_path, $message->attachment_name);
    }

    public function signOff(Request $request, SiteVisit $visit): RedirectResponse
    {
        abort_if($visit->signed_off_at, 422, 'Already signed off.');
        $visit->update(['signed_off_by' => $request->user()->id, 'signed_off_at' => now()]);

        return back()->with('status', 'Visit signed off.');
    }
}
