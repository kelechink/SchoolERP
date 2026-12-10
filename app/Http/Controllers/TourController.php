<?php

namespace App\Http\Controllers;

use App\Models\ProductTour;
use App\Models\UserTourProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Records tour views and completions, and the user's tour language. */
class TourController extends Controller
{
    public function progress(Request $request, string $tour): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:completed,skipped']]);
        $model = ProductTour::where('key', $tour)->firstOrFail();
        UserTourProgress::updateOrCreate(['user_id' => $request->user()->id, 'tour_key' => $model->key], [
            'version' => $model->version,
            'completed_at' => $data['status'] === 'completed' ? now() : null,
            'skipped_at' => $data['status'] === 'skipped' ? now() : null,
        ]);

        return response()->json(['ok' => true]);
    }

    public function language(Request $request, string $lang): RedirectResponse
    {
        abort_unless(in_array($lang, ['en', 'pcm'], true), 404);

        return back()->withCookie(cookie()->forever('figureedu_lang', $lang));
    }
}
