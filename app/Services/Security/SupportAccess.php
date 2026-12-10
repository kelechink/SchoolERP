<?php

namespace App\Services\Security;

use App\Mail\SupportAccessStarted;
use App\Models\School;
use App\Models\SupportSession;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Platform support opens a school as one of its users: read-only, time-limited,
 * with a reason on record, an audit entry in the school's log and an email to
 * the school's owners. Schools can turn it off.
 */
class SupportAccess
{
    public const SESSION_KEY = 'support_session';

    private const HOP_SECONDS = 60;

    public function __construct(private CurrentSchool $current) {}

    public function allowed(School $school): bool
    {
        return (bool) $school->setting('support_access', true);
    }

    /** Staff accounts support may view as (never parents or students). */
    public function candidates(School $school)
    {
        return $this->current->run($school, fn () => User::where('is_active', true)->with('roles')->orderBy('name')->get()
            ->reject(fn (User $u) => $u->hasAnyRole(['parent', 'student']))->values());
    }

    /** @return array{session: SupportSession, token: string} */
    public function start(User $admin, School $school, User $as, string $reason, ?string $ticket): array
    {
        $session = $this->current->run($school, function () use ($admin, $school, $as, $reason, $ticket) {
            $session = SupportSession::create([
                'school_id' => $school->id, 'admin_id' => $admin->id, 'as_user_id' => $as->id,
                'reason' => $reason, 'ticket_ref' => $ticket,
                'expires_at' => now()->addMinutes((int) config('figureedu.security.support_minutes', 30)),
            ]);
            activity()->causedBy($admin)->performedOn($session)->event('support_access')
                ->tap(fn ($a) => $a->school_id = $school->id)
                ->withProperties(['as_user_id' => $as->id, 'reason' => $reason, 'ticket' => $ticket])
                ->log("Figuraid support ({$admin->name}) opened a read-only visit as {$as->name}");

            $owners = User::where('is_active', true)->get()->filter(fn (User $u) => $u->can('school.settings') && $u->email);
            foreach ($owners as $owner) {
                Mail::to($owner->email)->queue(new SupportAccessStarted($school->name, $admin->name, $as->name, $reason, $ticket,
                    $session->expires_at->timezone('Africa/Lagos')->format('j M Y, g:i a')));
            }

            return $session;
        });

        $token = Str::random(48);
        Cache::put('support-hop:'.hash('sha256', $token), $session->id, self::HOP_SECONDS);

        return ['session' => $session, 'token' => $token];
    }

    /** One use, one minute, this school only. */
    public function redeem(string $token): ?SupportSession
    {
        $id = Cache::pull('support-hop:'.hash('sha256', $token));
        $session = $id ? SupportSession::find($id) : null; // school-scoped: another school's visit is not found

        return $session?->isLive() ? $session : null;
    }

    public function end(SupportSession $session, string $why = 'ended'): void
    {
        if ($session->ended_at) {
            return;
        }
        $session->update(['ended_at' => now()]);
        activity()->causedBy($session->admin)->performedOn($session)->event('support_access')
            ->tap(fn ($a) => $a->school_id = $session->school_id)
            ->withProperties(['why' => $why])->log('Figuraid support visit '.$why);
    }
}
