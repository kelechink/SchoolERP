<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductTour;
use App\Models\UserTourProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Figuraid edits tour text (English and Pidgin) without a code release. */
class TourController extends Controller
{
    public function index(): View
    {
        return view('admin.tours.index', [
            'tours' => ProductTour::orderBy('id')->get(),
            'completed' => UserTourProgress::whereNotNull('completed_at')->selectRaw('tour_key, count(*) as n')->groupBy('tour_key')->pluck('n', 'tour_key'),
        ]);
    }

    public function edit(ProductTour $tour): View
    {
        return view('admin.tours.edit', ['tour' => $tour, 'json' => json_encode($tour->steps, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    public function update(Request $request, ProductTour $tour): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'steps' => ['required', 'json'], 'rerun' => ['boolean']]);
        $steps = json_decode($data['steps'], true);
        $valid = is_array($steps) && array_is_list($steps) && collect($steps)->every(fn ($s) => is_array($s) && isset($s['title'], $s['text']['en']));
        if (! $valid) {
            return back()->withInput()->withErrors(['steps' => 'Each step needs a title and text.en (text.pcm optional; element optional).']);
        }
        $tour->update(['title' => $data['title'], 'steps' => $steps, 'version' => $tour->version + (($data['rerun'] ?? false) ? 1 : 0)]);

        return redirect()->route('admin.tours.index')->with('status', $tour->title.' saved'.(($data['rerun'] ?? false) ? '; it will show again to everyone.' : '.'));
    }
}
