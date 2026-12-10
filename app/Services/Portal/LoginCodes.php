<?php

namespace App\Services\Portal;

use App\Models\Guardian;
use App\Models\LoginCode;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Parent sign-in by a 6-digit code sent to the phone the school has on file.
 * Codes are hashed, last 10 minutes, allow 5 tries, and at most 3 are sent
 * per phone per 15 minutes. The response never reveals whether a number is
 * on file.
 */
class LoginCodes
{
    public function __construct(private Messenger $messenger, private CurrentSchool $current) {}

    /** Guardians at this school with that phone who have a current student. */
    public static function guardiansFor(string $phone)
    {
        return Guardian::where('phone', $phone)->whereHas('students', fn ($q) => $q->where('status', 'active'))->get();
    }

    public function request(string $rawPhone, ?string $ip = null): ?string
    {
        $phone = Phone::normalize($rawPhone);
        if (! $phone || self::guardiansFor($phone)->isEmpty()) {
            return $phone;
        }
        if (LoginCode::where('phone', $phone)->where('created_at', '>=', now()->subMinutes(15))->count() >= 3) {
            return $phone;
        }

        $code = (string) random_int(100000, 999999);
        LoginCode::create(['phone' => $phone, 'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(10), 'ip_address' => $ip]);

        $school = $this->current->get();
        $this->messenger->send($phone, Templates::render('otp', ['code' => $code, 'school' => $school->name]), 'otp', ['channel' => 'sms']);

        return $phone;
    }

    /** The parent's user if the code is right, else null. */
    public function verify(string $phone, string $code): ?User
    {
        $login = LoginCode::where('phone', $phone)->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first();
        if (! $login || $login->attempts >= 5) {
            return null;
        }
        if (! Hash::check($code, $login->code_hash)) {
            $login->increment('attempts');

            return null;
        }
        $login->update(['used_at' => now()]);

        return $this->userFor($phone);
    }

    public function userFor(string $phone): ?User
    {
        $guardians = self::guardiansFor($phone);
        if ($guardians->isEmpty()) {
            return null;
        }

        $user = $guardians->firstWhere('user_id', '!=', null)?->user
            ?? User::where('phone', $phone)->whereHas('roles', fn ($q) => $q->where('name', 'parent'))->first();

        if (! $user) {
            $first = $guardians->first();
            $user = User::create([
                'name' => $first->name, 'phone' => $phone, 'email' => $first->email ?: null, 'password' => Str::password(40),
            ]);
            $user->assignRole('parent');
        }
        if (! $user->is_active) {
            return null;
        }

        Guardian::whereIn('id', $guardians->pluck('id'))->whereNull('user_id')->update(['user_id' => $user->id]);
        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }
}
