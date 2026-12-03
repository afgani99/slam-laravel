<?php

namespace Tests\Feature;

use App\Models\Cid;
use App\Models\Gamas;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GamasManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_gamas_pages_render_cid_selector_with_hidden_inputs_for_selected_cids(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMIN]);

        Cid::create([
            'cid' => 'CID-APOSTROPHE',
            'vendor_name' => 'Vendor Test',
            'customer_name' => "PT D'Best Nusantara",
            'service' => 'Metro',
            'sla_percentage' => 99.50,
        ]);

        foreach (['dashboard', 'gamas.index', 'gamas.create'] as $routeName) {
            $response = $this->actingAs($user)->get(route($routeName));

            $response->assertOk();
            $response->assertSee('name="cid_ids[]" :value="id"', false);
            $response->assertDontSee('name="cid_ids[]" :value="cid.id"', false);
            $response->assertSee('selectedCids: ([]).map(Number)', false);
            $response->assertSee(':count CID terpilih', false);
        }
    }

    public function test_creating_gamas_creates_tickets_for_all_selected_cids_and_deduplicates(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_OPERATOR]);

        $customers = [
            'Sejahtera Agro Nusa',
            'Sriwijaya anugrah perkasa',
            'beltindo',
            'yanto',
            'Khairul',
        ];

        $cids = collect($customers)->map(function (string $name, int $index) {
            return Cid::create([
                'cid' => sprintf('CID-%03d', $index + 1),
                'vendor_name' => 'Vendor Test',
                'customer_name' => $name,
                'service' => 'Dedicated Internet',
                'sla_percentage' => 99.50,
            ]);
        });

        $cidIds = $cids->pluck('id')->all();

        $response = $this->actingAs($user)->post(route('gamas.store'), [
            'vendor_ticket_number' => 'VND-GMS-01',
            'case_type' => Ticket::CASE_LINK_DOWN,
            'started_at' => '2026-12-03 09:00:00',
            // Include a duplicate ID to verify server-side deduplication
            'cid_ids' => [...$cidIds, $cidIds[0]],
        ]);

        $gamas = Gamas::firstOrFail();

        $response->assertRedirect(route('gamas.show', $gamas));
        $this->assertSame(5, $gamas->tickets()->count());
        $this->assertEqualsCanonicalizing($cidIds, $gamas->tickets()->pluck('cid_id')->all());
    }
}
