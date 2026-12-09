<?php

namespace App\Services\People;

use App\Models\Staff;
use App\Models\User;
use App\Services\Security\SessionRevoker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StaffRegistrar
{
    public function __construct(private NumberGenerator $numbers) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $roles  school roles for a login; empty = no login
     */
    public function register(array $data, array $roles = [], bool $invite = true): Staff
    {
        $staff = DB::transaction(function () use ($data, $roles) {
            $data['staff_no'] = ($data['staff_no'] ?? null) ?: $this->numbers->staffNo();
            $staff = Staff::create($data);

            if ($roles && ! empty($data['email'])) {
                $this->giveLogin($staff, $roles, false);
            }

            return $staff;
        });

        if ($invite && $staff->user) {
            Password::broker()->sendResetLink(['email' => $staff->user->email]);
        }

        return $staff;
    }

    /** Create (or reuse) the staff member's login and set their roles. */
    public function giveLogin(Staff $staff, array $roles, bool $invite = true): User
    {
        $email = strtolower((string) $staff->email);
        abort_if($email === '', 422, 'A login needs an email address.');

        $user = $staff->user ?? User::where('email', $email)->first() ?? User::create([
            'name' => $staff->fullName(),
            'email' => $email,
            'phone' => $staff->phone,
            'password' => Str::password(32),
        ]);

        $user->forceFill(['is_active' => true])->save();
        $user->syncRoles($roles);
        $staff->user()->associate($user)->save();

        if ($invite) {
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        return $user;
    }

    /** Exit: the login is disabled and every session signed out the same day. */
    public function exit(Staff $staff, string $date, ?string $reason = null): void
    {
        DB::transaction(function () use ($staff, $date) {
            $staff->update(['status' => 'exited', 'exited_on' => $date]);

            if ($staff->user) {
                $staff->user->forceFill(['is_active' => false])->save();
                app(SessionRevoker::class)->revokeAll($staff->user);
            }
        });

        activity()->performedOn($staff)->withProperties(['reason' => $reason, 'date' => $date])
            ->event('exited')->log('Staff exit recorded');
    }
}
