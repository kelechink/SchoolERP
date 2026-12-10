<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\Devices;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Second step of signing in: a code from the authenticator app, or a recovery code. */
class TwoFactorChallengeController extends Controller
{
    private const MINUTES = 5;

    public function create(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor-challenge') : redirect()->route('login');
    }

    public function store(Request $request, TwoFactor $twoFactor, Devices $devices): RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Please sign in again.']);
        }
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $key = '2fa:'.$pending['id'];
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $request->session()->forget('login.challenge');

            return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Wait a few minutes, then sign in again.']);
        }

        $user = User::where('id', $pending['id'])->where('is_active', true)->first();
        if (! $user || ! $twoFactor->check($user, (string) $request->input('code'))) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['code' => 'That code did not work. Check the time on your phone and try the newest code.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget('login.challenge');
        Auth::login($user, $pending['remember']);
        $request->session()->regenerate();
        $device = $devices->signedIn($user, $request);
        if ($request->boolean('trust')) {
            $devices->trust($device);
        }

        return redirect()->intended(AuthenticatedSessionController::home($user));
    }

    /** @return array{id: int, remember: bool, at: int}|null */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('login.challenge');

        return $pending && $pending['at'] > time() - self::MINUTES * 60 ? $pending : null;
    }
}
