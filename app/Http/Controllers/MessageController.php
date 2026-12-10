<?php

namespace App\Http\Controllers;

use App\Models\Broadcast;
use App\Models\Message;
use App\Models\MessageOptOut;
use App\Models\MessageTemplate;
use App\Services\Messaging\Broadcaster;
use App\Services\Messaging\Templates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(Request $request): View
    {
        return view('messages.index', [
            'messages' => Message::with(['guardian', 'student'])
                ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->string('kind')))
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->when($request->filled('q'), fn ($q) => $q->where('to', 'like', '%'.preg_replace('/\D/', '', (string) $request->string('q')).'%'))
                ->latest('id')->paginate(50)->withQueryString(),
            'stats' => Message::where('created_at', '>=', now()->subDays(30))->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'broadcasts' => Broadcast::with('creator')->latest('id')->limit(10)->get(),
        ]);
    }

    public function compose(Broadcaster $broadcaster): View
    {
        return view('messages.compose', ['audiences' => Broadcaster::audiences()]);
    }

    public function preview(Request $request, Broadcaster $broadcaster): JsonResponse
    {
        $request->validate(['audience' => ['required', Rule::in(array_keys(Broadcaster::audiences()))]]);

        return response()->json(['count' => $broadcaster->recipients($request->string('audience'))->count()]);
    }

    public function broadcast(Request $request, Broadcaster $broadcaster): RedirectResponse
    {
        $data = $request->validate([
            'audience' => ['required', Rule::in(array_keys(Broadcaster::audiences()))],
            'channel' => ['required', Rule::in(['whatsapp', 'sms'])],
            'body' => ['required', 'string', 'max:900'],
        ]);
        $broadcast = $broadcaster->send($request->user(), $data['audience'], $data['body'], $data['channel']);

        return redirect()->route('messages.index')->with('status', "Message queued for {$broadcast->recipients_count} recipient(s). Messages are held during quiet hours.");
    }

    public function templates(): View
    {
        return view('messages.templates', [
            'templates' => collect(config('figureedu.message_templates'))->map(fn ($t, $key) => $t + ['current' => Templates::body($key), 'custom' => MessageTemplate::where('key', $key)->exists()]),
            'optOuts' => MessageOptOut::latest('id')->limit(50)->get(),
        ]);
    }

    public function updateTemplate(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, config('figureedu.message_templates')), 404);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:900']]);

        if (blank($data['body']) || trim($data['body']) === config('figureedu.message_templates.'.$key.'.body')) {
            MessageTemplate::where('key', $key)->delete();
        } else {
            MessageTemplate::updateOrCreate(['key' => $key], ['body' => trim($data['body'])]);
        }
        activity()->event('template_updated')->withProperties(['key' => $key])->log('Message wording changed');

        return back()->with('status', 'Saved.');
    }

    public function removeOptOut(MessageOptOut $optOut): RedirectResponse
    {
        $optOut->delete();
        activity()->event('opt_in')->withProperties(['phone' => $optOut->phone])->log('Parent opted back in to messages');

        return back()->with('status', 'Messages will be sent to this number again.');
    }
}
