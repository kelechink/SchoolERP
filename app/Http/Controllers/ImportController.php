<?php

namespace App\Http\Controllers;

use App\Exports\TemplateExport;
use App\Imports\HeadingRows;
use App\Services\Imports\Importer;
use App\Services\Imports\OpeningBalanceImporter;
use App\Services\Imports\PastResultImporter;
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
    private const TYPES = ['students' => StudentImporter::class, 'staff' => StaffImporter::class,
        'balances' => OpeningBalanceImporter::class, 'results' => PastResultImporter::class];

    /** Extra permission each import needs on top of imports.run. */
    private const NEEDS = ['balances' => 'fees.manage', 'results' => 'results.override'];

    /** Where to go after a successful import, and what to call the rows. */
    private const DONE = ['students' => ['students.index', 'students'], 'staff' => ['staff.index', 'staff'],
        'balances' => ['fees.debtors', 'opening balances'], 'results' => ['results.home', 'result rows']];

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
        $missing = array_diff(array_slice($importer->headings(), 0, 5), $headings);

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

        [$route, $noun] = self::DONE[$type];

        return redirect()->route($route)->with('status', "Imported {$count} {$noun}.");
    }

    private function importer(string $type): Importer
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        abort_if(isset(self::NEEDS[$type]) && ! request()->user()->can(self::NEEDS[$type]), 403);

        return app(self::TYPES[$type]);
    }
}
