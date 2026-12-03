<?php

namespace App\Http\Controllers;

use App\Models\Cid;
use App\Models\Gamas;
use App\Models\Ticket;
use App\Models\GamasLog;
use App\Services\TicketNumberService;
use App\Support\LogsActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GamasController extends Controller
{
    use LogsActivity;
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $perPage = (int) $request->query('per_page', 15);
        $perPage = in_array($perPage, [10, 25, 50], true) ? $perPage : 15;

        $gamasList = Gamas::withCount(['tickets'])
            ->with(['tickets' => fn ($q) => $q->with('cid')->take(1)])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('gamas_number', 'like', "%{$search}%")
                        ->orWhere('vendor_ticket_number', 'like', "%{$search}%")
                        ->orWhere('case_type', 'like', "%{$search}%")
                        ->orWhereHas('tickets.cid', function ($cq) use ($search) {
                            $cq->where('cid', 'like', "%{$search}%")
                                ->orWhere('customer_name', 'like', "%{$search}%")
                                ->orWhere('cid_is', 'like', "%{$search}%")
                                ->orWhere('vendor_name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->latest()
            ->paginate($perPage)
            ->onEachSide(1)
            ->withQueryString();

        $cids = Cid::orderBy('cid')->get();
        $caseTypes = Ticket::CASE_TYPES;

        return view('gamas.index', compact('gamasList', 'search', 'status', 'perPage', 'cids', 'caseTypes'));
    }

    public function create(): View
    {
        $cids = Cid::orderBy('cid')->get();
        $caseTypes = Ticket::CASE_TYPES;

        return view('gamas.create', compact('cids', 'caseTypes'));
    }

    public function store(Request $request, TicketNumberService $ticketNumberService): RedirectResponse
    {
        $validated = $request->validate([
            'vendor_ticket_number' => ['nullable', 'string', 'max:255'],
            'case_type' => ['required', 'string'],
            'started_at' => ['required', 'date'],
            'cid_ids' => ['required', 'array', 'min:1'],
            'cid_ids.*' => ['required', 'exists:cids,id'],
        ]);

        $cidIds = array_values(array_unique(array_map('intval', $validated['cid_ids'])));

        $gamas = DB::transaction(function () use ($validated, $cidIds, $ticketNumberService): Gamas {
            $gamas = Gamas::create([
                'gamas_number' => Gamas::generateNumber(),
                'vendor_ticket_number' => $validated['vendor_ticket_number'],
                'case_type' => $validated['case_type'],
                'started_at' => $validated['started_at'],
                'status' => Gamas::STATUS_OPEN,
            ]);

            foreach ($cidIds as $cidId) {
                Ticket::create([
                    'gamas_id' => $gamas->id,
                    'cid_id' => $cidId,
                    'ticket_number' => $ticketNumberService->generate(),
                    'vendor_ticket_number' => $validated['vendor_ticket_number'],
                    'case_type' => $validated['case_type'],
                    'started_at' => $validated['started_at'],
                    'status' => Ticket::STATUS_OPEN,
                ]);
            }

            return $gamas;
        });

        $this->logActivity('create', 'activity_logs.log_create_gamas', $gamas, ['number' => $gamas->gamas_number]);

        return redirect()
            ->route('gamas.show', $gamas)
            ->with('success', __('toasts.gamas_created', ['total' => count($cidIds)]));
    }

    public function show(Gamas $gamas): View
    {
        $gamas->load([
            'tickets' => fn ($q) => $q->with('cid')->latest('started_at'),
            'logs',
        ]);

        $activeTickets = $gamas->tickets->filter(fn (Ticket $t) => ! $t->isClosed());
        $closedTickets = $gamas->tickets->filter(fn (Ticket $t) => $t->isClosed());
        $caseTypes = Ticket::CASE_TYPES;

        // Kelompokkan logs menjadi interval pending-resume
        $sortedLogs = $gamas->logs->sortBy('started_at')->values();
        $intervalLogs = [];
        $pendingBuffer = null;
        foreach ($sortedLogs as $log) {
            if ($log->type === GamasLog::TYPE_PENDING) {
                $pendingBuffer = $log;
            } elseif ($log->type === GamasLog::TYPE_RESUME && $pendingBuffer) {
                $intervalLogs[] = ['pending' => $pendingBuffer, 'resume' => $log];
                $pendingBuffer = null;
            }
        }
        // Pending yang masih aktif (belum diresume)
        if ($pendingBuffer) {
            $intervalLogs[] = ['pending' => $pendingBuffer, 'resume' => null];
        }
        $intervalLogs = array_reverse($intervalLogs); // terbaru di atas

        // Durasi kendala hanya dihitung jika waktu selesai sudah diisi
        $durasiFormatted = null;
        $tiketDurasiFormatted = null;
        $pendingFormatted = null;
        $durasiMinutes = 0;
        $pendingMinutes = 0;

        // Hitung total durasi pending (hanya yang sudah ada waktu lanjutkan/selesai)
        $pendingSeconds = 0;
        foreach ($gamas->logs as $log) {
            if ($log->type !== GamasLog::TYPE_PENDING) {
                continue;
            }
            if ($log->ended_at) {
                $pendingSeconds += (int) abs($log->started_at->diffInSeconds($log->ended_at));
            }
        }

        $pendingMinutes = (int) floor($pendingSeconds / 60);

        // Format: Xh Yj Zm Wd (hari/jam/menit/detik)
        $formatDurasi = function (int $sec): string {
            $d = intdiv($sec, 86400);
            $h = intdiv($sec % 86400, 3600);
            $m = intdiv($sec % 3600, 60);
            $s = $sec % 60;

            $parts = [];
            if ($d > 0) $parts[] = $d . 'h';
            if ($h > 0 || $d > 0) $parts[] = $h . 'j';
            $parts[] = $m . 'm';
            $parts[] = $s . 'd';

            return implode(' ', $parts);
        };

        if ($pendingSeconds > 0) {
            $pendingFormatted = $formatDurasi($pendingSeconds);
        }

        if ($gamas->finished_at) {
            $totalSeconds = (int) abs($gamas->started_at->diffInSeconds($gamas->finished_at));
            $durasiSeconds = max(0, $totalSeconds - $pendingSeconds);
            $durasiMinutes = (int) floor($durasiSeconds / 60);
            $durasiFormatted = $formatDurasi($durasiSeconds);
            $tiketDurasiFormatted = $formatDurasi($totalSeconds);
        }

        return view('gamas.show', compact('gamas', 'activeTickets', 'closedTickets', 'caseTypes', 'durasiFormatted', 'durasiMinutes', 'pendingMinutes', 'pendingFormatted', 'tiketDurasiFormatted', 'intervalLogs'));
    }

    public function edit(Gamas $gamas): View
    {
        $caseTypes = Ticket::CASE_TYPES;

        return view('gamas.edit', compact('gamas', 'caseTypes'));
    }

    public function update(Request $request, Gamas $gamas): RedirectResponse
    {
        $action = $request->input('form_action', 'update');

        if ($action === 'close') {
            return $this->close($request, $gamas);
        }

        if ($action === 'pending') {
            return $this->pending($request, $gamas);
        }

        if ($action === 'resume') {
            return $this->resume($gamas);
        }

        $validated = $request->validate([
            'vendor_ticket_number' => ['nullable', 'string', 'max:255'],
            'case_type' => ['required', 'string'],
            'started_at' => ['required', 'date'],
            'finished_at' => ['nullable', 'date'],
            'rfo_action' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $gamas): void {
            $gamas->update($validated);

            $gamas->tickets()
                ->whereNot('status', Ticket::STATUS_CLOSED)
                ->update([
                    'vendor_ticket_number' => $validated['vendor_ticket_number'],
                    'case_type' => $validated['case_type'],
                    'started_at' => $validated['started_at'],
                    'finished_at' => $validated['finished_at'],
                    'rfo_action' => $validated['rfo_action'],
                ]);
        });

        $this->logActivity('update', 'activity_logs.log_update_gamas', $gamas, ['number' => $gamas->gamas_number]);

        return redirect()->route('gamas.show', $gamas)->with('success', __('toasts.gamas_updated'));
    }

    public function close(Request $request, Gamas $gamas): RedirectResponse
    {
        $validated = $request->validate([
            'finished_at' => ['required', 'date'],
            'rfo_action' => ['required', 'string'],
        ]);

        DB::transaction(function () use ($validated, $gamas): void {
            // Close pending interval yang masih aktif (jika ada)
            $gamas->logs()
                ->where('type', GamasLog::TYPE_PENDING)
                ->whereNull('ended_at')
                ->update(['ended_at' => $validated['finished_at']]);

            $gamas->update([
                'finished_at' => $validated['finished_at'],
                'rfo_action' => $validated['rfo_action'],
                'status' => Gamas::STATUS_CLOSED,
            ]);

            // Close semua tiket yang belum closed
            $gamas->tickets()
                ->whereNot('status', Ticket::STATUS_CLOSED)
                ->each(function ($ticket) use ($validated) {
                    $ticket->update([
                        'finished_at' => $validated['finished_at'],
                        'rfo_action' => $validated['rfo_action'],
                        'status' => Ticket::STATUS_CLOSED,
                        'closed_at' => $validated['finished_at'],
                    ]);
                });
        });

        $this->logActivity('close', 'activity_logs.log_close_gamas', $gamas, ['number' => $gamas->gamas_number]);

        return redirect()
            ->route('gamas.show', $gamas)
            ->with('success', __('toasts.gamas_closed'));
    }

    public function pending(Request $request, Gamas $gamas): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'pending_at' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($validated, $gamas): void {
            $gamas->update([
                'status' => Gamas::STATUS_PENDING,
            ]);

            $gamas->logs()->create([
                'type' => GamasLog::TYPE_PENDING,
                'reason' => $validated['reason'],
                'started_at' => $validated['pending_at'],
            ]);

            // Sync ke tiket anak: buat record pending interval dan ubah status
            $gamas->tickets()
                ->whereNot('status', Ticket::STATUS_CLOSED)
                ->each(function ($ticket) use ($validated) {
                    $ticket->pendingIntervals()->create([
                        'started_at' => $validated['pending_at'],
                        'note' => $validated['reason'],
                    ]);
                    $ticket->update(['status' => Ticket::STATUS_PENDING]);
                });
        });

        $this->logActivity('pending', 'activity_logs.log_gamas_pending', $gamas, ['number' => $gamas->gamas_number]);

        return redirect()->route('gamas.show', $gamas)->with('success', __('toasts.gamas_pending'));
    }

    public function resume(Request $request, Gamas $gamas): RedirectResponse
    {
        $validated = $request->validate([
            'resume_at' => ['required', 'date'],
        ]);

        DB::transaction(function () use ($validated, $gamas): void {
            $lastPending = $gamas->logs()
                ->where('type', GamasLog::TYPE_PENDING)
                ->whereNull('ended_at')
                ->latest()
                ->first();

            if ($lastPending) {
                $lastPending->update(['ended_at' => $validated['resume_at']]);
            }

            $gamas->update(['status' => Gamas::STATUS_OPEN]);

            $gamas->logs()->create([
                'type' => GamasLog::TYPE_RESUME,
                'started_at' => $validated['resume_at'],
            ]);

            // Sync ke tiket anak: tutup interval pending yang aktif dan ubah status
            $gamas->tickets()
                ->where('status', Ticket::STATUS_PENDING)
                ->each(function ($ticket) use ($validated) {
                    $ticket->pendingIntervals()
                        ->whereNull('ended_at')
                        ->latest()
                        ->first()?->update(['ended_at' => $validated['resume_at']]);
                    
                    $ticket->update(['status' => Ticket::STATUS_OPEN]);
                });
        });

        $this->logActivity('resume', 'activity_logs.log_gamas_resume', $gamas, ['number' => $gamas->gamas_number]);

        return redirect()->route('gamas.show', $gamas)->with('success', __('toasts.gamas_resumed'));
    }

    public function deleteLog(GamasLog $log): RedirectResponse
    {
        $gamas = $log->gamas;
        
        DB::transaction(function () use ($log): void {
            // Jika ini log pending, cari resume yang berpasangan
            if ($log->type === GamasLog::TYPE_PENDING) {
                $relatedResume = GamasLog::where('gamas_id', $log->gamas_id)
                    ->where('type', GamasLog::TYPE_RESUME)
                    ->where('started_at', '>', $log->started_at)
                    ->orderBy('started_at')
                    ->first();
                
                if ($relatedResume) {
                    $relatedResume->delete();
                }
            }
            
            // Jika ini log resume, cari pending yang berpasangan
            if ($log->type === GamasLog::TYPE_RESUME) {
                $relatedPending = GamasLog::where('gamas_id', $log->gamas_id)
                    ->where('type', GamasLog::TYPE_PENDING)
                    ->where('started_at', '<', $log->started_at)
                    ->orderBy('started_at', 'desc')
                    ->first();
                
                if ($relatedPending) {
                    $relatedPending->delete();
                }
            }
            
            $log->delete();
        });

        $this->logActivity('delete', 'activity_logs.log_delete_gamas_interval', $gamas, ['number' => $gamas->gamas_number]);

        return redirect()->route('gamas.show', $gamas)->with('success', __('toasts.gamas_interval_deleted'));
    }

    public function removeTicket(Gamas $gamas, Ticket $ticket): RedirectResponse
    {
        if ($gamas->status === Gamas::STATUS_CLOSED) {
            return back()->with('error', __('toasts.gamas_ticket_remove_closed'));
        }

        $ticketNumber = $ticket->ticket_number;

        DB::transaction(function () use ($ticket) {
            $ticket->delete();
        });

        $this->logActivity('delete', 'activity_logs.log_remove_ticket_from_gamas', $gamas, ['ticket' => $ticketNumber, 'gamas' => $gamas->gamas_number]);

        return back()->with('success', __('toasts.gamas_ticket_removed'));
    }

    public function destroy(Gamas $gamas): RedirectResponse
    {
        $gamasNumber = $gamas->gamas_number;
        $this->logActivity('delete', 'activity_logs.log_delete_gamas', $gamas, ['number' => $gamasNumber]);

        DB::transaction(function () use ($gamas) {
            $gamas->tickets()->delete();
            $gamas->logs()->delete();
            $gamas->delete();
        });

        return redirect()->route('gamas.index')->with('success', __('toasts.gamas_deleted'));
    }
}
