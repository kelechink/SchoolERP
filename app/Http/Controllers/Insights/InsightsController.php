<?php

namespace App\Http\Controllers\Insights;

use App\Http\Controllers\Controller;
use App\Models\InsightReport;
use App\Services\Insights\WeeklyInsights;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The weekly AI insight: students at risk, weak subjects and a written briefing. */
class InsightsController extends Controller
{
    public function index(Request $request): View
    {
        $reports = InsightReport::orderByDesc('week_starting')->limit(12)->get(['id', 'ulid', 'week_starting']);
        $report = $request->filled('week')
            ? InsightReport::where('ulid', $request->string('week'))->firstOrFail()
            : InsightReport::orderByDesc('week_starting')->first();

        return view('insights.index', ['report' => $report, 'reports' => $reports]);
    }

    public function refresh(WeeklyInsights $insights): RedirectResponse
    {
        $report = $insights->run();
        abort_if($report === null, 422, 'Set a current term in Setup first.');

        return redirect()->route('insights.index')->with('status', 'Insights updated for the week of '.$report->week_starting->format('j M').'.');
    }
}
