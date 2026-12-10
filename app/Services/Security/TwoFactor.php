<?php

namespace App\Services\Security;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Authenticator-app codes on top of the password, with one-use recovery codes. */
class TwoFactor
{
    /** Roles that may not use the system without it, unless the school says otherwise. */
    public const RECOMMENDED_ROLES = ['proprietor', 'bursar', 'finance_manager', 'accountant'];

    public function __construct(private Totp $totp) {}

    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null;
    }

    /** Must this person turn it on before carrying on? */
    public function required(User $user): bool
    {
        if ($user->isPlatformAdmin()) {
            return (bool) config('figureedu.security.platform_two_factor');
        }
        $school = $user->school_id ? School::find($user->school_id) : null;
        $roles = (array) ($school?->setting('two_factor_roles') ?? []);

        return $roles !== [] && $user->roles->pluck('name')->intersect($roles)->isNotEmpty();
    }

    /** Start setting up: a fresh secret, not yet in force until confirmed with a code. */
    public function begin(User $user): string
    {
        $secret = $this->totp->newSecret();
        $user->forceFill(['two_factor_secret' => Crypt::encryptString($secret), 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return $secret;
    }

    public function secret(User $user): ?string
    {
        return $user->two_factor_secret ? Crypt::decryptString($user->two_factor_secret) : null;
    }

    /** Confirm with the first code from the app. Returns the recovery codes to show once. */
    public function confirm(User $user, string $code): ?array
    {
        $secret = $this->secret($user);
        if (! $secret || ! $this->totp->verify($secret, $code, 'u'.$user->id)) {
            return null;
        }
        $codes = $this->newRecoveryCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        activity()->causedBy($user)->performedOn($user)->event('two_factor_on')->log('Turned on two-step sign-in');

        return $codes;
    }

    public function newRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, 8))->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill(['two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_map(fn ($c) => Hash::make($c), $codes)))])->save();

        return $codes;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return $user->two_factor_recovery_codes ? count(json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true)) : 0;
    }

    /** A code from the app, or a recovery code (used up on success). */
    public function check(User $user, string $input): bool
    {
        $secret = $this->secret($user);
        if (! $secret || ! $this->enabled($user)) {
            return false;
        }
        if (preg_match('/^\s*\d{3}\s?\d{3}\s*$/', $input)) {
            return $this->totp->verify($secret, $input, 'u'.$user->id);
        }

        $hashes = $user->two_factor_recovery_codes ? json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true) : [];
        $input = Str::upper(trim($input));
        foreach ($hashes as $i => $hash) {
            if (Hash::check($input, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes)))])->save();
                activity()->causedBy($user)->performedOn($user)->event('two_factor_recovery')->withProperties(['left' => count($hashes)])->log('Signed in with a recovery code');

                return true;
            }
        }

        return false;
    }

    public function disable(User $user, ?User $by = null): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $user->devices()->update(['trust_token_hash' => null, 'trusted_until' => null]);
        activity()->causedBy($by ?? $user)->performedOn($user)->event('two_factor_off')->log($by && $by->id !== $user->id ? 'Two-step sign-in reset by '.$by->name : 'Turned off two-step sign-in');
    }

    public function qr(User $user, string $secret): string
    {
        $issuer = $user->school_id ? (School::find($user->school_id)?->name ?? 'FigureEdu') : 'FigureEdu admin';

        return $this->totp->qrSvg($this->totp->uri($secret, $user->email, $issuer));
    }
}
