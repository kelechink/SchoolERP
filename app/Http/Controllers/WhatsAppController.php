<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\WhatsAppAccount;
use App\Services\Messaging\WhatsAppConnector;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Communication > WhatsApp number. A school either uses the shared FigureEdu
 * number (nothing to set up) or connects its own WhatsApp Business number so
 * parents see the school's name and the school pays Meta directly.
 */
class WhatsAppController extends Controller
{
    public function show(CurrentSchool $current): View
    {
        $account = WhatsAppAccount::first();
        $month = now()->startOfMonth();
        $usage = Message::where('channel', 'whatsapp')->where('status', 'sent')->where('sent_at', '>=', $month)
            ->selectRaw("coalesce(sender, 'shared') as via, count(*) as n")->groupBy('via')->pluck('n', 'via');

        return view('messages.whatsapp', [
            'account' => $account,
            'usage' => $usage,
            'sms' => Message::where('channel', 'sms')->where('status', 'sent')->where('sent_at', '>=', $month)->count(),
            'platformNumber' => config('services.whatsapp.phone_number_id') ? (config('figureedu.platform_whatsapp_display') ?: 'FigureEdu') : null,
            'webhookUrl' => $account ? route('webhooks.whatsapp.school', $account->webhook_key) : null,
        ]);
    }

    public function save(Request $request, WhatsAppConnector $connector): RedirectResponse
    {
        $account = WhatsAppAccount::first();
        $data = $request->validate([
            'phone_number_id' => ['required', 'regex:/^\d{6,30}$/', Rule::unique('whatsapp_accounts')->ignore($account?->id)],
            'business_account_id' => ['nullable', 'regex:/^\d{6,30}$/'],
            'access_token' => [$account ? 'nullable' : 'required', 'string', 'min:20', 'max:1000'],
            'app_secret' => ['nullable', 'string', 'max:100'],
            'template' => ['nullable', 'regex:/^[a-z0-9_]{1,80}$/'],
            'template_language' => ['required', 'string', 'max:10'],
        ], ['phone_number_id.regex' => 'The phone number ID is the long number Meta shows under the phone number (digits only), not the phone number itself.',
            'phone_number_id.unique' => 'Another school has already connected this number.',
            'template.regex' => 'Template names use lowercase letters, numbers and underscores.']);

        $fields = array_filter([
            'phone_number_id' => $data['phone_number_id'],
            'business_account_id' => $data['business_account_id'] ?? null,
            'template' => $data['template'] ?? null,
            'template_language' => $data['template_language'],
        ], fn ($v) => $v !== null) + ['business_account_id' => $data['business_account_id'] ?? null, 'template' => $data['template'] ?? null];
        if (filled($data['access_token'] ?? null)) {
            $fields['access_token'] = trim($data['access_token']);
        }
        if (filled($data['app_secret'] ?? null)) {
            $fields['app_secret'] = trim($data['app_secret']);
        }

        $account = $account ? tap($account)->fill($fields) : new WhatsAppAccount($fields);
        $account->status = 'draft';
        $account->save();
        activity()->performedOn($account)->log('WhatsApp number details saved');

        $result = $connector->check($account);

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function check(WhatsAppConnector $connector): RedirectResponse
    {
        $result = $connector->check(WhatsAppAccount::firstOrFail());

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function test(Request $request, WhatsAppConnector $connector, CurrentSchool $current): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $phone = Phone::normalize($data['phone']);
        if (! $phone) {
            return back()->with('error', 'Enter a valid Nigerian phone number.');
        }
        try {
            $connector->sendTest(WhatsAppAccount::firstOrFail(), $phone, $current->get()->name);
        } catch (RuntimeException $e) {
            return back()->with('error', 'The test did not send: '.$e->getMessage());
        }

        return back()->with('status', 'Test message sent to '.Phone::local($phone).'.');
    }

    /** Pause (fall back to the shared number) or resume. */
    public function toggle(WhatsAppConnector $connector): RedirectResponse
    {
        $account = WhatsAppAccount::firstOrFail();
        if ($account->status === 'paused') {
            $result = $connector->check($account);

            return back()->with($result['ok'] ? 'status' : 'error', $result['ok'] ? 'Resumed. '.$result['message'] : $result['message']);
        }
        $account->update(['status' => 'paused']);
        activity()->performedOn($account)->log('WhatsApp number paused');

        return back()->with('status', 'Paused. Messages go out from the shared FigureEdu number until you resume.');
    }

    public function destroy(): RedirectResponse
    {
        $account = WhatsAppAccount::firstOrFail();
        activity()->log('WhatsApp number disconnected: '.($account->display_phone ?: $account->phone_number_id));
        $account->delete();

        return back()->with('status', 'Disconnected. Your saved token has been deleted and messages go out from the shared FigureEdu number.');
    }
}
