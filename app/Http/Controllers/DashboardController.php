<?php

namespace App\Http\Controllers;

use App\Models\Cid;
use App\Models\Ticket;
use App\Services\SlaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, SlaService $slaService): View
    {
        $filter = $request->string('filter')->toString();
        $filter = in_array($filter, ['last_month', 'month', 'year'], true) ? $filter : 'month';

        [$startDate, $endDate] = match ($filter) {
            'last_month' => [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()],
            'year' => [now()->startOfYear(), now()->endOfYear()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };

        $stats = $slaService->getDashboardStats($startDate, $endDate);

        $recentTickets = Ticket::with('cid')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

        $topCidIssues = Ticket::selectRaw('cid_id, COUNT(*) as total')
            ->with('cid')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('cid_id')
            ->groupBy('cid_id')
            ->orderByDesc('total')
            ->take(2)
            ->get();

        $topCategoryIssues = Ticket::selectRaw('case_type, COUNT(*) as total')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('case_type')
            ->orderByDesc('total')
            ->take(2)
            ->get();

        $monthlyRestitution = [];
        $yearlyRestitutionCids = [];
        for ($month = 1; $month <= 12; $month++) {
            $monthStart = now()->copy()->year($startDate->year)->month($month)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
            
            $restitutions = $slaService->getRestitutionCidsForPeriod($monthStart, $monthEnd);
            
            foreach ($restitutions as $r) {
                $yearlyRestitutionCids[] = $r['id'];
            }

            $monthlyRestitution[] = [
                'month' => $monthStart->format('M'),
                'total' => count($restitutions),
            ];
        }

        if ($filter === 'year') {
            $stats['restitution_count'] = array_sum(array_column($monthlyRestitution, 'total'));
        }

        $cids = Cid::orderBy('cid')->get();
        $caseTypes = Ticket::CASE_TYPES;

        return view('dashboard', compact(
            'stats',
            'filter',
            'recentTickets',
            'topCidIssues',
            'topCategoryIssues',
            'monthlyRestitution',
            'cids',
            'caseTypes'
        ));
    }
}
