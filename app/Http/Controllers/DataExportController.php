<?php

namespace App\Http\Controllers;

use App\Services\DataExport\SchoolDataExport;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The proprietor downloads everything the school has in FigureEdu. Recorded in the audit log. */
class DataExportController extends Controller
{
    public function show(SchoolDataExport $export): View
    {
        return view('data-export.show', ['tables' => count($export->tables())]);
    }

    public function download(Request $request, CurrentSchool $current, SchoolDataExport $export): BinaryFileResponse
    {
        $school = $current->get();
        $path = $export->build($school);
        activity()->causedBy($request->user())->performedOn($school)->event('data_exported')->log('Downloaded all school data');

        return response()->download($path, Str::slug($school->name).'-data-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
