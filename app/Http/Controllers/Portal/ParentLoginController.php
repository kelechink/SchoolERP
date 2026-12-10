<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\Portal\LoginCodes;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Phone-first parent sign-in: number, then a 6-digit code by SMS. */
class ParentLoginController extends Controller
{
    public function create(): View
    {
        return view('portal.login');
    }

    public function send(Request $request, LoginCodes $codes): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        if (! Phone::isValid($data['phone'])) {
            return back()->withErrors(['phone' => 'Enter a valid Nigerian phone number, e.g. 0803 123 4567.'])->onlyInput('phone');
        }
        $phone = $codes->request($data['phone'], $request->ip());
        $request->session()->put('parent_login_phone', $phone);

        // The same answer whether or not the number is on file.
        return redirect()->route('portal.verify')->with('status', 'If this number is registered with the school, a code is on its way by SMS.');
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('parent_login_phone')) {
            return redirect()->route('portal.login');
        }

        return view('portal.verify', ['phone' => Phone::local($request->session()->get('parent_login_phone'))]);
    }

    public function verify(Request $request, LoginCodes $codes): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $phone = $request->session()->get('parent_login_phone');
        $user = $phone ? $codes->verify($phone, $data['code']) : null;

        if (! $user) {
            return back()->withErrors(['code' => 'That code is wrong or has expired. Check the SMS or ask for a new code.']);
        }

        Auth::login($user);
        $request->session()->forget('parent_login_phone');
        $request->session()->regenerate();
        activity()->causedBy($user)->event('login')->log('Parent signed in with a phone code');

        return redirect()->route('portal.home');
    }
}
