<?php

namespace App\Http\Controllers;

use App\Exports\TemplateExport;
use App\Imports\HeadingRows;
use App\Services\Imports\Importer;
use App\Services\Imports\StaffImporter;
use App\Services\Imports\StudentImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportController extends Controller
{
    private const TYPES = ['students' => StudentImporter::class, 'staff' => StaffImporter::class];

    public function create(string $type): View
    {
        return view('imports.create', ['type' => $type, 'importer' => $this->importer($type)]);
    }

    public function template(string $type): BinaryFileResponse
    {
        $importer = $this->importer($type);

        return Excel::download(new TemplateExport($importer->headings(), $importer->examples()), "{$type}-template.xlsx");
    }

    public function store(Request $request, string $type): View|RedirectResponse
    {
        $importer = $this->importer($type);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $headings = (new HeadingRowImport)->toArray($request->file('file'))[0][0] ?? [];
        $missing = array_diff(array_slice($importer->headings(), 0, 4), $headings);

        if ($missing) {
            return back()->withErrors(['file' => 'This file does not match the template. Missing columns: '.implode(', ', $missing).'.']);
        }

        $rows = Excel::toCollection(new HeadingRows, $request->file('file'))->first() ?? collect();

        $count = $importer->run($rows);

        if ($importer->errors()) {
            return view('imports.create', [
                'type' => $type,
                'importer' => $importer,
                'rowErrors' => $importer->errors(),
            ]);
        }

        activity()->event('imported')->withProperties(['type' => $type, 'rows' => $count])->log("Imported {$count} {$type}");

        return redirect()->route($type === 'staff' ? 'staff.index' : 'students.index')
            ->with('status', "Imported {$count} ".($type === 'staff' ? 'staff' : 'students').'.');
    }

    private function importer(string $type): Importer
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return app(self::TYPES[$type]);
    }
}
