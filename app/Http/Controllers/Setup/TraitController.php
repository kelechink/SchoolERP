<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Support\SchoolTraits;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The behaviour and skills class teachers rate on report cards, and the rating words. */
class TraitController extends Controller
{
    public function edit(): View
    {
        return view('setup.traits', ['lists' => SchoolTraits::lists(), 'headings' => SchoolTraits::headings(), 'scale' => SchoolTraits::scale()]);
    }

    public function update(Request $request, CurrentSchool $current): RedirectResponse
    {
        if ($request->boolean('reset')) {
            $current->get()->putSettings(['traits' => null, 'trait_headings' => null, 'trait_scale' => null]);

            return back()->with('status', 'Back to the standard list.');
        }
        $data = $request->validate([
            'headings' => ['required', 'array'],
            'headings.*' => ['required', 'string', 'max:40'],
            'lists' => ['required', 'array'],
            'lists.*' => ['nullable', 'string', 'max:1000'],
            'scale' => ['required', 'array'],
            'scale.*' => ['required', 'string', 'max:20'],
        ]);
        $lists = [];
        foreach (array_keys(SchoolTraits::DOMAINS) as $domain) {
            $items = collect(preg_split('/\R/', (string) ($data['lists'][$domain] ?? '')))->map(fn ($t) => mb_substr(trim($t), 0, 40))->filter()->unique()->values();
            if ($items->count() > 15) {
                return back()->withInput()->withErrors(["lists.{$domain}" => 'Keep each list to 15 items or fewer so it fits on the report card.']);
            }
            $lists[$domain] = $items->all();
        }
        $current->get()->putSettings([
            'traits' => $lists,
            'trait_headings' => collect(SchoolTraits::DOMAINS)->mapWithKeys(fn ($h, $d) => [$d => $data['headings'][$d] ?? $h])->all(),
            'trait_scale' => collect(config('figureedu.trait_scale'))->mapWithKeys(fn ($l, $n) => [$n => $data['scale'][$n] ?? $l])->all(),
        ]);
        activity()->causedBy($request->user())->event('traits_changed')->withProperties($lists)->log('Changed the behaviour and skills list');

        return back()->with('status', 'Saved. Class teachers see the new list straight away; ratings already given are kept.');
    }
}
