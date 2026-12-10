<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Security\Devices;
use App\Services\Security\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, TwoFactor $twoFactor, Devices $devices): RedirectResponse
    {
        $request->authenticate();
        $user = $request->user();

        // Password was right; with two-step sign-in on, ask for the code unless this browser is trusted.
        if ($twoFactor->enabled($user) && ! $devices->isTrusted($user, $request)) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put('login.challenge', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        $devices->signedIn($user, $request);

        return redirect()->intended(self::home($user));
    }

    public static function home($user): string
    {
        return $user->isPlatformAdmin() ? route('admin.schools.index') : route('dashboard', absolute: false);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
