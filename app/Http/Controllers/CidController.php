<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCidRequest;
use App\Http\Requests\UpdateCidRequest;
use App\Models\Cid;
use App\Models\Ticket;
use App\Services\SlaService;
use App\Exports\CidExport;
use App\Support\LogsActivity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CidController extends Controller
{
    use LogsActivity;
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->has('export')) {
            $cids = Cid::orderBy('is_dismantled', 'asc') // Active (0) first, then Dismantled (1)
                ->orderBy('customer_name', 'asc') // Sort by customer_name alphabetically
                ->get();
            return (new CidExport($cids))->download('Master_CID_' . date('Y-m-d') . '.xlsx');
        }

        $search = trim((string) $request->query('search'));
        $status = $request->query('status', 'active'); // 'all', 'active', 'dismantled'
        $perPage = (int) $request->query('per_page', 10);
        $perPage = in_array($perPage, [10, 25, 50], true) ? $perPage : 10;

        $cids = Cid::query()
            ->when($status === 'active', fn ($q) => $q->where('is_dismantled', false))
            ->when($status === 'dismantled', fn ($q) => $q->where('is_dismantled', true))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('cid', 'like', "%{$search}%")
                        ->orWhere('vendor_name', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('service', 'like', "%{$search}%");
                });
            })
            ->withCount('tickets')
            ->latest()
            ->paginate($perPage)
            ->onEachSide(1)
            ->withQueryString();

        $allCids = Cid::where('is_dismantled', false)->orderBy('cid')->get();
        $caseTypes = Ticket::CASE_TYPES;

        return view('cids.index', compact('cids', 'search', 'status', 'perPage', 'allCids', 'caseTypes'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('cids.create', [
            'cid' => new Cid(['sla_percentage' => 99.00]),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCidRequest $request): RedirectResponse
    {
        $data = $request->validated();
        
        // Cek duplikasi manual (unique rule dipindah dari FormRequest ke sini)
        // supaya bisa: modal tertutup + toast error + tercatat di log aktivitas
        if (Cid::where('cid', $data['cid'])->exists()) {
            $this->logActivity('failed', 'activity_logs.log_failed_create_cid', null, ['number' => $data['cid']]);
            
            $redirect = $request->has('_from_dashboard')
                ? redirect()->route('dashboard')
                : redirect()->route('cids.index');

            return $redirect->with('error', __('toasts.cid_exists_error', ['cid' => $data['cid']]));
        }
        
        if (!empty($data['is_dismantled']) && in_array(auth()->user()->role, ['admin', 'operator'])) {
            $data['dismantled_at'] = now();
            $data['dismantled_by'] = auth()->id();
        } else {
            $data['is_dismantled'] = false;
        }

        $cid = Cid::create($data);

        $this->logActivity('create', 'activity_logs.log_create_cid', $cid, ['number' => $cid->cid]);

        if ($request->has('_modal')) {
            $redirect = $request->has('_from_dashboard')
                ? redirect()->route('dashboard')
                : redirect()->route('cids.index');

            return $redirect->with('success', __('toasts.cid_created'));
        }

        return redirect()
            ->route('cids.show', $cid)
            ->with('success', __('toasts.cid_created'));
    }

    /**
     * Display the specified resource.
     */
    public function show(Cid $cid, SlaService $slaService): View
    {
        $cid->loadCount([
            'tickets',
            'tickets as open_tickets_count' => fn ($query) => $query->where('status', 'open'),
            'tickets as pending_tickets_count' => fn ($query) => $query->where('status', 'pending'),
            'tickets as closed_tickets_count' => fn ($query) => $query->where('status', 'closed'),
        ]);

        $recentTickets = $cid->tickets()
            ->with('cid')
            ->latest('started_at')
            ->limit(10)
            ->get();

        $slaHistory = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonthsNoOverflow($i);
            $startOfMonth = $date->copy()->startOfMonth();
            $endOfMonth = $date->copy()->endOfMonth();
            $monthResult = collect($slaService->calculateSlaForPeriod($startOfMonth, $endOfMonth))
                ->firstWhere('cid', $cid->cid);

            $slaHistory[] = [
                'label' => $date->format('M Y'),
                'sla_achieved' => (float) ($monthResult['sla_achieved'] ?? 100.00),
                'status' => $monthResult['status'] ?? 'Aman',
            ];
        }

        return view('cids.show', compact('cid', 'recentTickets', 'slaHistory'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Cid $cid): View
    {
        return view('cids.edit', compact('cid'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCidRequest $request, Cid $cid): RedirectResponse
    {
        $data = $request->validated();

        if (in_array(auth()->user()->role, ['admin', 'operator'])) {
            if (!empty($data['is_dismantled']) && !$cid->is_dismantled) {
                $data['dismantled_at'] = now();
                $data['dismantled_by'] = auth()->id();
            } elseif (empty($data['is_dismantled'])) {
                $data['is_dismantled'] = false;
                $data['dismantled_at'] = null;
                $data['dismantled_by'] = null;
            }
        } else {
            unset($data['is_dismantled']);
        }

        $cid->update($data);

        $this->logActivity('update', 'activity_logs.log_update_cid', $cid, ['number' => $cid->cid]);

        if ($request->has('_modal')) {
            return redirect()
                ->route('cids.index')
                ->with('success', __('toasts.cid_updated'));
        }

        return redirect()
            ->route('cids.show', $cid)
            ->with('success', __('toasts.cid_updated'));
    }

    public function destroy(Cid $cid): RedirectResponse
    {
        $cidNumber = $cid->cid;
        $this->logActivity('delete', 'activity_logs.log_delete_cid', $cid, ['number' => $cidNumber]);

        DB::transaction(function () use ($cid): void {
            // Hapus semua interval pending dari tiket-tiket milik CID ini
            \App\Models\TicketPendingInterval::whereIn('ticket_id', function ($query) use ($cid) {
                $query->select('id')->from('tickets')->where('cid_id', $cid->id);
            })->delete();

            // Hapus semua tiket milik CID ini
            $cid->tickets()->delete();

            // Hapus CID
            $cid->delete();
        });

        return redirect()
            ->route('cids.index')
            ->with('success', __('toasts.cid_deleted'));
    }
}
