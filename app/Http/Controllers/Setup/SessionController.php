<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Term;
use App\Services\StandardStructure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function index(): View
    {
        return view('setup.sessions', [
            'sessions' => AcademicSession::with('terms')->orderByDesc('name')->get(),
        ]);
    }

    public function store(Request $request, StandardStructure $structure): RedirectResponse
    {
        $data = $request->validate(['start_year' => ['required', 'integer', 'between:2020,2100']]);

        $name = $data['start_year'].'/'.($data['start_year'] + 1);
        abort_if(AcademicSession::where('name', $name)->exists(), 422, 'That session already exists.');

        $structure->createSessionAndTerms((int) $data['start_year']);

        return back()->with('status', "Session {$name} created with three terms.");
    }

    public function updateTerm(Request $request, Term $term): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'next_term_starts_on' => ['nullable', 'date', 'after:ends_on'],
        ]);

        $term->update($data);

        return back()->with('status', "{$term->name} dates saved.");
    }

    public function makeCurrent(Term $term): RedirectResponse
    {
        $term->makeCurrent();

        return back()->with('status', $term->label().' is now the current term.');
    }
}
