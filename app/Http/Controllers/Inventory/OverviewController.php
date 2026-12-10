<?php

namespace App\Http\Controllers\Inventory;

use App\Exports\ReportSectionsExport;
use App\Http\Controllers\Controller;
use App\Models\InventoryCategory;
use App\Models\InventoryRequest;
use App\Services\Inventory\InventoryReports;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** The proprietor's inventory view: one screen, nine views, filters, Excel and PDF. */
class OverviewController extends Controller
{
    private function filters(Request $request): array
    {
        return $request->validate([
            'view' => ['nullable', 'in:'.implode(',', array_keys(InventoryReports::VIEWS))],
            'category' => ['nullable', 'integer'], 'class' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }

    public function index(Request $request): View
    {
        InventoryCategory::ensureDefaults();
        $filters = $this->filters($request);
        $view = $filters['view'] ?? 'stock';
        $reports = new InventoryReports($filters);
        $alerts = $reports->alertData();

        return view('inventory.index', [
            'view' => $view, 'sections' => $reports->view($view), 'filters' => $filters + $reports->range(),
            'categories' => InventoryCategory::orderBy('sort')->pluck('name', 'id'), 'classes' => InventoryReports::classes(),
            'alertCount' => $alerts['low']->count() + $alerts['out']->count() + $alerts['before_resumption']->count() + $alerts['uncollected']->count(),
            'pending' => InventoryRequest::where('status', 'pending')->count(),
        ]);
    }

    public function export(Request $request): Response
    {
        $filters = $this->filters($request);
        $view = $filters['view'] ?? 'stock';
        $reports = new InventoryReports($filters);
        $title = InventoryReports::VIEWS[$view].' ('.$reports->range()['from'].' to '.$reports->range()['to'].')';
        $sections = $reports->view($view);
        $name = 'inventory-'.$view.'-'.now()->format('Y-m-d');
        activity()->event('exported')->withProperties(['view' => $view])->log('Inventory report exported');

        if ($request->query('format') === 'pdf') {
            return Pdf::loadView('pdf.inventory', ['title' => $title, 'sections' => $sections])->setPaper('a4', 'landscape')->download($name.'.pdf');
        }

        return Excel::download(new ReportSectionsExport($title, $sections), $name.'.xlsx');
    }
}
