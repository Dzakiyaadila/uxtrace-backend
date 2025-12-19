<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\KurButtonClick;
use App\Models\RawButtonClick;

class KurButtonClickController extends Controller
{
    public function index(Request $request)
    {
        $isEnriched = $request -> query('enriched') == 'true';

        $model = $isEnriched ? KurButtonClick::query() : RawButtonClick::query();

        $data = $model -> paginate(100);
        
        return response()->json($data);
    }

            public function overview(Request $request)
    {
        $days = (int) $request->query('days', 7);
        $isEnriched = $request->query('enriched') === 'true';

        $model = $isEnriched ? new KurButtonClick : new RawButtonClick;

        $startDate = now()->subDays($days - 1)->startOfDay();

        $data = $model->newQuery()
            ->selectRaw('
                DATE(created_at) as date,
                button_name,
                COUNT(*) as count
            ')
            ->where('created_at', '>=', $startDate)
            ->groupBy('date', 'button_name')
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
        $model = $isEnriched ? new KurButtonClick : new RawButtonClick;

        $date = $request->query('date', now()->toDateString());

        $historyStart = now()->subDays(30)->startOfDay();

        // Count on selected date per button
        $todayCounts = $model->newQuery()
            ->selectRaw('button_name, COUNT(*) as today_count')
            ->whereDate('created_at', $date)
            ->groupBy('button_name')
            ->get()
            ->keyBy('button_name');
        // Daily counts per button (last 30 days)
        $history = $model->newQuery()
            ->selectRaw('
                button_name,
                DATE(created_at) as date,
                COUNT(*) as count
            ')
            ->where('created_at', '>=', $historyStart)
            ->groupBy('button_name', 'date')
            ->get()
            ->groupBy('button_name');

        // Build stats per button
        $stats = [];

        foreach ($history as $button => $rows) {
            $counts = $rows->pluck('count');

            $stats[] = [
                'button' => $button,
                'count' => $todayCounts[$button]->today_count ?? 0,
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
