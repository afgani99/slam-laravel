<?php

namespace App\Services;

use App\Models\Cid;
use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class SlaService
{
    /**
     * Hitung effective downtime (menit) untuk satu ticket.
     * Hanya ticket closed dengan case_type = Link Down.
     * Clamp ke 0 jika hasil negatif.
     * Pending interval tanpa ended_at tidak dihitung.
     */
    public function calculateEffectiveDowntime(Ticket $ticket): int
    {
        if (! $ticket->countsForSla() || ! $ticket->finished_at) {
            return 0;
        }

        $durationMinutes = $ticket->started_at->diffInMinutes($ticket->finished_at);

        $pendingIntervals = $ticket->relationLoaded('pendingIntervals')
            ? $ticket->pendingIntervals->whereNotNull('ended_at')
            : $ticket->pendingIntervals()->whereNotNull('ended_at')->get();

        $totalPendingMinutes = $pendingIntervals
            ->sum(fn ($interval) => $interval->started_at->diffInMinutes($interval->ended_at));

        $effective = $durationMinutes - $totalPendingMinutes;

        return max(0, $effective);
    }

    /**
     * Hitung SLA untuk rentang waktu tertentu.
     * Hanya ticket closed + Link Down.
     */
    public function calculateSlaForPeriod(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return $this->calculateSlaForPeriodInternal($startDate, $endDate, true);
    }

    /**
     * Hitung SLA untuk rentang waktu tertentu (semua case_type).
     * Hanya ticket closed, tanpa filter case_type.
     */
    public function calculateSlaForPeriodAllTickets(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return $this->calculateSlaForPeriodInternal($startDate, $endDate, false);
    }

    /**
     * Dapatkan daftar CID yang perlu restitusi pada rentang waktu tertentu.
     */
    public function getRestitutionCidsForPeriod(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return array_values(
            array_filter(
                $this->calculateSlaForPeriod($startDate, $endDate),
                fn ($item) => $item['status'] === 'Perlu Restitusi'
            )
        );
    }

    /**
     * Hitung jumlah CID perlu restitusi per bulan (Jan–Des) untuk satu tahun dalam sekali query batch.
     *
     * @return list<array{month: string, total: int}>
     */
    public function getMonthlyRestitutionCountsForYear(int $year): array
    {
        $yearStart = now()->copy()->setDate($year, 1, 1)->startOfDay();
        $yearEnd = $yearStart->copy()->endOfYear();

        $tickets = Ticket::query()
            ->with([
                'cid:id,sla_percentage',
                'pendingIntervals' => fn ($query) => $query->whereNotNull('ended_at'),
            ])
            ->where('status', Ticket::STATUS_CLOSED)
            ->where('case_type', Ticket::CASE_LINK_DOWN)
            ->whereBetween('started_at', [$yearStart, $yearEnd])
            ->get();

        $ticketsByMonth = $tickets->groupBy(fn (Ticket $ticket) => (int) $ticket->started_at->month);

        $monthlyRestitution = [];

        for ($month = 1; $month <= 12; $month++) {
            $monthStart = now()->copy()->setDate($year, $month, 1)->startOfDay();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $totalMinutesInPeriod = $monthStart->diffInMinutes($monthEnd);

            $restitutionCount = 0;
            $monthTickets = $ticketsByMonth->get($month, collect());

            foreach ($monthTickets->groupBy('cid_id') as $cidTickets) {
                $cid = $cidTickets->first()?->cid;
                if (! $cid) {
                    continue;
                }

                $summary = $this->summarizeCidTickets($cidTickets, $totalMinutesInPeriod, (float) $cid->sla_percentage);
                if ($summary['status'] === 'Perlu Restitusi') {
                    $restitutionCount++;
                }
            }

            $monthlyRestitution[] = [
                'month' => $monthStart->format('M'),
                'total' => $restitutionCount,
            ];
        }

        return $monthlyRestitution;
    }

    /**
     * Statistik untuk dashboard.
     */
    public function getDashboardStats(CarbonInterface $startDate, CarbonInterface $endDate, ?int $restitutionCount = null): array
    {
        $statusCounts = Ticket::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->whereIn('status', [Ticket::STATUS_OPEN, Ticket::STATUS_PENDING, Ticket::STATUS_CLOSED])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $resolvedRestitutionCount = $restitutionCount ?? count($this->getRestitutionCidsForPeriod($startDate, $endDate));

        return [
            'opened_count' => (int) ($statusCounts[Ticket::STATUS_OPEN] ?? 0),
            'pending_count' => (int) ($statusCounts[Ticket::STATUS_PENDING] ?? 0),
            'closed_count' => (int) ($statusCounts[Ticket::STATUS_CLOSED] ?? 0),
            'restitution_count' => $resolvedRestitutionCount,
        ];
    }

    private function calculateSlaForPeriodInternal(CarbonInterface $startDate, CarbonInterface $endDate, bool $onlyLinkDown): array
    {
        $totalMinutesInPeriod = $startDate->diffInMinutes($endDate);

        $ticketFilter = function ($query) use ($startDate, $endDate, $onlyLinkDown): void {
            $query->where('status', Ticket::STATUS_CLOSED)
                ->when($onlyLinkDown, fn ($q) => $q->where('case_type', Ticket::CASE_LINK_DOWN))
                ->whereBetween('started_at', [$startDate, $endDate]);
        };

        $cids = Cid::query()
            ->whereHas('tickets', $ticketFilter)
            ->with([
                'tickets' => function ($query) use ($ticketFilter): void {
                    $ticketFilter($query);
                    $query->with(['pendingIntervals' => fn ($pq) => $pq->whereNotNull('ended_at')]);
                },
            ])
            ->get();

        $results = [];

        foreach ($cids as $cid) {
            if ($cid->tickets->isEmpty()) {
                continue;
            }

            $summary = $this->summarizeCidTickets($cid->tickets, $totalMinutesInPeriod, (float) $cid->sla_percentage);

            $results[] = [
                'id' => $cid->id,
                'cid' => $cid->cid,
                'vendor_name' => $cid->vendor_name,
                'customer_name' => $cid->customer_name,
                'service' => $cid->service,
                'sla_target' => (float) $cid->sla_percentage,
                ...$summary,
            ];
        }

        return $results;
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     * @return array{total_downtime: int, total_pending: int, effective_downtime: int, sla_achieved: float, status: string}
     */
    private function summarizeCidTickets(Collection $tickets, int|float $totalMinutesInPeriod, float $slaTarget): array
    {
        $totalDuration = 0;
        $totalPending = 0;

        foreach ($tickets as $ticket) {
            if (! $ticket->finished_at) {
                continue;
            }

            $totalDuration += (int) $ticket->started_at->diffInMinutes($ticket->finished_at);

            $pendingCollection = $ticket->relationLoaded('pendingIntervals')
                ? $ticket->pendingIntervals->whereNotNull('ended_at')
                : $ticket->pendingIntervals()->whereNotNull('ended_at')->get();

            $totalPending += (int) $pendingCollection
                ->sum(fn ($interval) => (int) $interval->started_at->diffInMinutes($interval->ended_at));
        }

        $effectiveDowntime = max(0, $totalDuration - $totalPending);
        $slaAchieved = $totalMinutesInPeriod > 0
            ? round((($totalMinutesInPeriod - $effectiveDowntime) / $totalMinutesInPeriod) * 100, 2)
            : 100.00;

        $status = $slaAchieved >= $slaTarget ? 'Aman' : 'Perlu Restitusi';

        return [
            'total_downtime' => $totalDuration,
            'total_pending' => $totalPending,
            'effective_downtime' => $effectiveDowntime,
            'sla_achieved' => $slaAchieved,
            'status' => $status,
        ];
    }
}
