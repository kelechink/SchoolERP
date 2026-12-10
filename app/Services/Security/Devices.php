<?php

namespace App\Services\Security;

use App\Mail\NewDeviceSignIn;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Known browsers per person: new-device emails, "trust this device", and signing out elsewhere. */
class Devices
{
    public const TRUST_COOKIE = 'fe_trusted_device';

    public const TRUST_DAYS = 30;

    /** Record the browser after a successful sign-in; email the person if it is new. */
    public function signedIn(User $user, Request $request): UserDevice
    {
        $agent = (string) $request->userAgent();
        $fingerprint = hash('sha256', $agent);
        $existing = $user->devices()->where('fingerprint', $fingerprint)->first();
        $isFirstEver = ! $user->devices()->exists();

        $device = $existing ?? $user->devices()->make(['fingerprint' => $fingerprint, 'first_seen_at' => now()]);
        $device->fill(['label' => self::label($agent), 'ip_address' => $request->ip(), 'last_seen_at' => now(), 'school_id' => $user->school_id])->save();

        if (! $existing && ! $isFirstEver && $user->email) {
            Mail::to($user->email)->queue(new NewDeviceSignIn($user, $device, $request->getSchemeAndHttpHost()));
            activity()->causedBy($user)->performedOn($user)->event('new_device')->withProperties(['device' => $device->label, 'ip' => $request->ip()])->log('Signed in from a new device');
        }

        return $device;
    }

    /** Skip the code on this browser for a while (set by the person, after a good code). */
    public function trust(UserDevice $device): void
    {
        $token = Str::random(40);
        $device->update(['trust_token_hash' => hash('sha256', $token), 'trusted_until' => now()->addDays(self::TRUST_DAYS)]);
        Cookie::queue(Cookie::make(self::TRUST_COOKIE, $device->user_id.'|'.$token, self::TRUST_DAYS * 24 * 60, null, null, null, true, false, 'lax'));
    }

    public function isTrusted(User $user, Request $request): bool
    {
        [$id, $token] = array_pad(explode('|', (string) $request->cookie(self::TRUST_COOKIE), 2), 2, '');
        if ((int) $id !== $user->id || $token === '') {
            return false;
        }

        return $user->devices()->where('fingerprint', hash('sha256', (string) $request->userAgent()))
            ->where('trust_token_hash', hash('sha256', $token))->where('trusted_until', '>', now())->exists();
    }

    /** Open sessions for a person (database session driver), newest first. */
    public function sessions(User $user, ?string $currentId = null): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn ($s) => ['id' => $s->id, 'label' => self::label((string) $s->user_agent), 'ip' => $s->ip_address, 'last_active' => Carbon::createFromTimestamp($s->last_activity), 'current' => $s->id === $currentId])
            ->all();
    }

    /**
     * Sign out everywhere but here: other sessions are deleted, remember-me
     * cookies stop working (new remember token) and device trust is dropped.
     */
    public function signOutOthers(User $user, ?string $currentId): int
    {
        $count = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $user->devices()->update(['trust_token_hash' => null, 'trusted_until' => null]);
        activity()->causedBy($user)->performedOn($user)->event('signed_out_others')->withProperties(['sessions' => $count])->log('Signed out of other devices');

        return $count;
    }

    /** "Chrome on Android" from a user agent, without a parsing library. */
    public static function label(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'A browser',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone/iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'an unknown system',
        };

        return "{$browser} on {$os}";
    }
}
