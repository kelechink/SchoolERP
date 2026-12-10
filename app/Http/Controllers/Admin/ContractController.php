<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Signed service and data processing agreements per school, with renewal dates. */
class ContractController extends Controller
{
    public function index(): View
    {
        $schools = School::with('contracts')->orderBy('name')->get();

        return view('admin.contracts.index', [
            'schools' => $schools,
            'due' => SchoolContract::with('school')->whereNotNull('renews_on')->where('renews_on', '<=', today()->addDays(60))->orderBy('renews_on')->get(),
            'missing' => $schools->filter(fn ($s) => $s->contracts->where('kind', 'service_agreement')->isEmpty() || $s->contracts->where('kind', 'dpa')->isEmpty()),
        ]);
    }

    public function store(Request $request, School $school): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(SchoolContract::KINDS))],
            'title' => ['nullable', 'string', 'max:120'],
            'signed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'renews_on' => ['nullable', 'date', 'after_or_equal:signed_on'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $file = $request->file('file');
        $path = $file?->storeAs('platform/contracts/'.$school->id, Str::ulid().'.'.$file->extension(), 'local');

        $contract = $school->contracts()->create([
            'kind' => $data['kind'], 'title' => ($data['title'] ?? null) ?: SchoolContract::KINDS[$data['kind']],
            'signed_on' => $data['signed_on'] ?? null, 'renews_on' => $data['renews_on'] ?? null, 'notes' => $data['notes'] ?? null,
            'path' => $path, 'original_name' => $file ? mb_substr($file->getClientOriginalName(), 0, 255) : null, 'uploaded_by' => $request->user()->id,
        ]);
        activity()->performedOn($contract)->event('contract')->withProperties(['school' => $school->name, 'kind' => $contract->kind])->log('Contract uploaded for '.$school->name);

        return back()->with('status', $contract->title.' saved.');
    }

    public function download(School $school, SchoolContract $contract): StreamedResponse
    {
        abort_unless($contract->school_id === $school->id && $contract->path && Storage::disk('local')->exists($contract->path), 404);

        return Storage::disk('local')->download($contract->path, $contract->original_name ?: 'contract.pdf');
    }

    public function destroy(School $school, SchoolContract $contract): RedirectResponse
    {
        abort_unless($contract->school_id === $school->id, 404);
        $contract->path && Storage::disk('local')->delete($contract->path);
        $contract->delete();
        activity()->event('contract')->withProperties(['school' => $school->name, 'kind' => $contract->kind])->log('Contract removed for '.$school->name);

        return back()->with('status', 'Contract removed.');
    }
}
