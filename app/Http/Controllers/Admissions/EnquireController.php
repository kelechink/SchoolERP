<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Services\Admissions\EnquiryDesk;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** The public "Enquire" form on the school's address: parents leave their number, the school follows up. */
class EnquireController extends Controller
{
    public function create(): View
    {
        return view('enquiries.public', ['classes' => SchoolClass::orderBy('level')->pluck('name', 'id')]);
    }

    public function store(Request $request, EnquiryDesk $desk): RedirectResponse
    {
        // Bots fill the hidden field; pretend all is well.
        if (filled($request->input('website'))) {
            return redirect()->route('enquire.create')->with('thanks', true);
        }
        $data = $request->validate([
            'parent_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:160'],
            'child_name' => ['nullable', 'string', 'max:120'],
            'school_class_id' => ['nullable', Rule::exists('school_classes', 'id')->where('school_id', app(CurrentSchool::class)->id())],
            'notes' => ['nullable', 'string', 'max:1000'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Please agree to be contacted.']);
        unset($data['consent']);
        try {
            $desk->record($data + ['source' => 'website']);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['phone' => $e->getMessage()]);
        }

        return redirect()->route('enquire.create')->with('thanks', true);
    }
}
