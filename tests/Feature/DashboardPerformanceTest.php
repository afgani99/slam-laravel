<?php

namespace Tests\Feature;

use App\Models\Cid;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_yearly_monthly_restitution_matches_per_period_calculations(): void
    {
        $year = now()->year;
        $slaService = app(SlaService::class);

        $cidOk = Cid::create([
            'cid' => 'CID-OK-01',
            'vendor_name' => 'Vendor A',
            'customer_name' => 'Customer OK',
            'service' => 'Internet',
            'sla_percentage' => 99.50,
        ]);

        $cidRestitution = Cid::create([
            'cid' => 'CID-REST-01',
            'vendor_name' => 'Vendor B',
            'customer_name' => 'Customer Restitution',
            'service' => 'Metro',
            'sla_percentage' => 99.50,
        ]);

        // Month 2: large Link Down outage on cidRestitution with a finished pending interval
        $ticketWithPending = Ticket::create([
            'ticket_number' => 'nusa-010226AAA',
            'cid_id' => $cidRestitution->id,
            'case_type' => Ticket::CASE_LINK_DOWN,
            'started_at' => "{$year}-02-10 00:00:00",
            'finished_at' => "{$year}-02-10 20:00:00", // 1200 mins
            'status' => Ticket::STATUS_CLOSED,
            'closed_at' => "{$year}-02-10 20:00:00",
        ]);
        $ticketWithPending->pendingIntervals()->create([
            'started_at' => "{$year}-02-10 02:00:00",
            'ended_at' => "{$year}-02-10 04:00:00", // 120 mins -> 1080 effective mins -> < 99.50%
            'note' => 'Customer window',
        ]);
        // Active (unended) pending interval must not reduce downtime
        $ticketWithPending->pendingIntervals()->create([
            'started_at' => "{$year}-02-10 05:00:00",
            'ended_at' => null,
            'note' => 'Unclosed',
        ]);

        // Month 3: non-Link Down outage must NOT count toward SLA
        Ticket::create([
            'ticket_number' => 'nusa-010326BBB',
            'cid_id' => $cidOk->id,
            'case_type' => Ticket::CASE_LINK_HIGH_LATENCY,
            'started_at' => "{$year}-03-05 00:00:00",
            'finished_at' => "{$year}-03-06 00:00:00",
            'status' => Ticket::STATUS_CLOSED,
            'closed_at' => "{$year}-03-06 00:00:00",
        ]);

        // Month 4: small Link Down outage within SLA target (99.50% of ~43200 mins -> 216 mins allowed)
        Ticket::create([
            'ticket_number' => 'nusa-010426CCC',
            'cid_id' => $cidOk->id,
            'case_type' => Ticket::CASE_LINK_DOWN,
            'started_at' => "{$year}-04-05 00:00:00",
            'finished_at' => "{$year}-04-05 01:00:00", // 60 mins -> Aman
            'status' => Ticket::STATUS_CLOSED,
            'closed_at' => "{$year}-04-05 01:00:00",
        ]);

        $batchResults = $slaService->getMonthlyRestitutionCountsForYear($year);

        $this->assertCount(12, $batchResults);

        for ($month = 1; $month <= 12; $month++) {
            $monthStart = now()->copy()->setDate($year, $month, 1)->startOfDay();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $expectedCount = count($slaService->getRestitutionCidsForPeriod($monthStart, $monthEnd));

            $this->assertSame($monthStart->format('M'), $batchResults[$month - 1]['month']);
            $this->assertSame($expectedCount, $batchResults[$month - 1]['total']);
        }
    }

    public function test_dashboard_executes_bounded_queries_and_serializes_cids_once(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $cids = collect(range(1, 30))->map(fn (int $i) => Cid::create([
            'cid' => sprintf('CID-PERF-%03d', $i),
            'vendor_name' => 'Vendor Test',
            'customer_name' => "Customer {$i}",
            'service' => 'Internet',
            'sla_percentage' => 99.50,
        ]));

        // Create 20 closed Link Down tickets across months with pending intervals
        foreach ($cids->take(20) as $index => $cid) {
            $month = ($index % 6) + 1;
            $ticket = Ticket::create([
                'ticket_number' => sprintf('nusa-perf-%03d', $index + 1),
                'cid_id' => $cid->id,
                'case_type' => Ticket::CASE_LINK_DOWN,
                'started_at' => now()->copy()->setDate(now()->year, $month, 5)->setTime(1, 0),
                'finished_at' => now()->copy()->setDate(now()->year, $month, 5)->setTime(12, 0),
                'status' => Ticket::STATUS_CLOSED,
                'closed_at' => now()->copy()->setDate(now()->year, $month, 5)->setTime(12, 0),
            ]);

            $ticket->pendingIntervals()->create([
                'started_at' => now()->copy()->setDate(now()->year, $month, 5)->setTime(2, 0),
                'ended_at' => now()->copy()->setDate(now()->year, $month, 5)->setTime(3, 0),
                'note' => 'Pending test',
            ]);
        }

        foreach (['month', 'last_month', 'year'] as $filter) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $response = $this->actingAs($user)->get(route('dashboard', ['filter' => $filter]));
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $response->assertOk();
            $this->assertLessThanOrEqual(
                15,
                count($queries),
                "Expected <= 15 queries for dashboard filter={$filter}, got " . count($queries)
            );

            // CID with no tickets should appear only once in the serialized cidsList JSON
            $this->assertSame(1, substr_count($response->getContent(), 'CID-PERF-030'));
        }
    }
}
