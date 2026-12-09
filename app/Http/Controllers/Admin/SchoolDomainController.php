<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolDomainController extends Controller
{
    public function store(Request $request, School $school): RedirectResponse
    {
        $request->merge(['domain' => strtolower(trim((string) $request->input('domain')))]);

        $platform = preg_quote(config('figureedu.domain'), '/');

        $data = $request->validate([
            'domain' => [
                'required', 'string', 'max:253',
                'regex:/^(?!-)([a-z0-9-]{1,63}(?<!-)\.)+[a-z]{2,}$/',
                "not_regex:/(^|\\.){$platform}$/",
                Rule::unique('school_domains', 'domain'),
            ],
        ], ['domain.not_regex' => 'Platform subdomains are assigned automatically from the slug.']);

        $domain = $school->domains()->create([
            'domain' => $data['domain'],
            'is_primary' => $school->domains()->doesntExist(),
        ]);

        activity()->performedOn($school)->causedBy($request->user())
            ->withProperties(['domain' => $domain->domain])->event('domain_added')->log('Custom domain added');

        return back()->with('status', "Domain {$domain->domain} added. Point its DNS at the server and issue SSL with AutoSSL.");
    }

    public function destroy(Request $request, School $school, SchoolDomain $domain): RedirectResponse
    {
        $domain->delete();

        activity()->performedOn($school)->causedBy($request->user())
            ->withProperties(['domain' => $domain->domain])->event('domain_removed')->log('Custom domain removed');

        return back()->with('status', "Domain {$domain->domain} removed.");
    }
}
