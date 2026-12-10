<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Assistant\Llm\ModelChain;
use App\Services\Platform\PlatformUsage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** WhatsApp, SMS and AI usage and cost per school against plan allowances. */
class UsageController extends Controller
{
    public function index(Request $request, PlatformUsage $usage): View
    {
        $month = $request->filled('month') && preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? CarbonImmutable::createFromFormat('Y-m-d', $request->input('month').'-01')
            : CarbonImmutable::now();
        $rows = $usage->month($month);

        return view('admin.usage.index', [
            'month' => $month,
            'months' => collect(range(0, 11))->map(fn ($i) => CarbonImmutable::now()->startOfMonth()->subMonths($i)),
            'rows' => $rows,
            'providers' => ModelChain::providers(),
            'totals' => [
                'sms' => array_sum(array_map(fn ($r) => $r['sms']['used'], $rows)),
                'whatsapp' => array_sum(array_map(fn ($r) => $r['whatsapp']['used'], $rows)),
                'own' => array_sum(array_map(fn ($r) => $r['whatsapp']['own'], $rows)),
                'ai' => array_sum(array_map(fn ($r) => $r['ai']['used'], $rows)),
                'cost' => array_sum(array_column($rows, 'cost_kobo')),
                'revenue' => array_sum(array_column($rows, 'revenue_kobo')),
            ],
        ]);
    }
}
