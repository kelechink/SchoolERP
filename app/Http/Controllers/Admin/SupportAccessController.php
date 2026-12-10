<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Security\SupportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SupportAccessController extends Controller
{
    public function __construct(private SupportAccess $access) {}

    public function store(Request $request, School $school): RedirectResponse
    {
        if (! $this->access->allowed($school)) {
            return back()->with('error', "{$school->name} has turned off support access. Ask the proprietor to turn it on under Sign-in and security, or to share their screen.");
        }
        $data = $request->validate([
            'as_user' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:15', 'max:500'],
            'ticket_ref' => ['nullable', 'string', 'max:60'],
        ], ['reason.min' => 'Say why in a sentence: the school will read it.']);

        $as = $this->access->candidates($school)->firstWhere('ulid', $data['as_user'])
            ?? throw ValidationException::withMessages(['as_user' => 'Pick a staff account at this school.']);
        ['token' => $token] = $this->access->start($request->user(), $school, $as, $data['reason'], $data['ticket_ref'] ?? null);

        $port = in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort();

        return redirect()->away($request->getScheme().'://'.$school->platformHost().$port.'/support-access/enter/'.$token);
    }
}
