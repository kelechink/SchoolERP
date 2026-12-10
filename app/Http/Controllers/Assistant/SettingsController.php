<?php

namespace App\Http\Controllers\Assistant;

use App\Http\Controllers\Controller;
use App\Models\AiAssistant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $assistant = AiAssistant::forSchool($request->user()->school);

        return view('assistant.settings', [
            'assistant' => $assistant,
            'usedThisMonth' => $assistant->sentThisMonth(),
            'quiet' => $request->user()->school->setting('quiet_hours'),
            'usingClaude' => (bool) config('services.anthropic.key'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $assistant = AiAssistant::forSchool($request->user()->school);
        $data = $request->validate([
            'enabled' => ['boolean'],
            'name' => ['required', 'string', 'max:60'],
            'tone' => ['required', Rule::in(array_keys(AiAssistant::TONES))],
            'jobs' => ['array'], 'jobs.*' => [Rule::in(array_keys(AiAssistant::JOBS))],
            'approve_replies' => ['boolean'],
            'monthly_message_cap' => ['required', 'integer', 'min:0', 'max:1000000'],
            'rate_limit_per_hour' => ['required', 'integer', 'min:1', 'max:200'],
            'whatsapp_phone_number_id' => ['nullable', 'string', 'max:40', Rule::unique('ai_assistants')->ignore($assistant->id)],
            'quiet_start' => ['required', 'date_format:H:i'],
            'quiet_end' => ['required', 'date_format:H:i'],
        ]);

        $assistant->update([
            'enabled' => $request->boolean('enabled'),
            'name' => $data['name'], 'tone' => $data['tone'], 'jobs' => array_values($data['jobs'] ?? []),
            'approval_kinds' => $request->boolean('approve_replies') ? ['assistant_reply'] : [],
            'monthly_message_cap' => $data['monthly_message_cap'], 'rate_limit_per_hour' => $data['rate_limit_per_hour'],
            'whatsapp_phone_number_id' => ($data['whatsapp_phone_number_id'] ?? null) ?: null,
        ]);
        $request->user()->school->putSettings(['quiet_hours' => ['start' => $data['quiet_start'], 'end' => $data['quiet_end']]]);
        activity()->performedOn($assistant)->causedBy($request->user())->log($assistant->enabled ? 'Assistant settings saved (on)' : 'Assistant settings saved (off)');

        return back()->with('status', 'Assistant settings saved.');
    }
}
