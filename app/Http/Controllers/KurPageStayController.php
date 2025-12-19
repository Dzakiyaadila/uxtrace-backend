<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\KurPageStay;
use App\Models\RawPageStay;
use Carbon\Carbon;

class KurPageStayController extends Controller
{
    public function index(Request $request)
    {
        $isEnriched = $request -> query('enriched') == 'true';

        $model = $isEnriched ? KurPageStay::query() :RawPageStay::query();

        $data = $model -> paginate(100);
        
        return response()->json($data);
    }

    public function overview(Request $request)
    {
        $days = (int) $request->query('days', 7);
        $isEnriched = $request->query('enriched') === 'true';

        $model = $isEnriched ? new KurPageStay : new RawPageStay;

        $startDate = now()->subDays($days - 1)->startOfDay();

        $data = $model->newQuery()
            ->selectRaw('
                DATE(created_at) as date,
                page_name,
                COUNT(*) as count
            ')
            ->where('created_at', '>=', $startDate)
            ->groupBy('date', 'page_name')
            ->orderBy('date')
            ->get();

        return response()->json([
            'range_days' => $days,
            'data' => $data
        ]);
    }

    public function stats(Request $request)
    {
        $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        $isEnriched = $request->query('enriched') === 'true';
        $model = $isEnriched ? new KurPageStay : new RawPageStay;

        $date = $request->query('date', now()->toDateString());

        $historyStart = now()->subDays(30)->startOfDay();

        // Count on selected date per page
        $todayCounts = $model->newQuery()
            ->selectRaw('page_name, COUNT(*) as today_count')
            ->whereDate('created_at', $date)
            ->groupBy('page_name')
            ->get()
            ->keyBy('page_name');
        // Daily counts per page (last 30 days)
        $history = $model->newQuery()
            ->selectRaw('
                page_name,
                DATE(created_at) as date,
                COUNT(*) as count
            ')
            ->where('created_at', '>=', $historyStart)
            ->groupBy('page_name', 'date')
            ->get()
            ->groupBy('page_name');

        // Build stats per page
        $stats = [];

        foreach ($history as $page => $rows) {
            $counts = $rows->pluck('count');

            $stats[] = [
                'page' => $page,
                'count' => $todayCounts[$page]->today_count ?? 0,
                'max' => $counts->max() ?? 0,
                'min' => $counts->min() ?? 0,
                'avg' => round($counts->avg() ?? 0, 2),
            ];
        }

        return response()->json([
            'date' => $date,
            'range_days' => 30,
            'data' => $stats
        ]);
    }
}



