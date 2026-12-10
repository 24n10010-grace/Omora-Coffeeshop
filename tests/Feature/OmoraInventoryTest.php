<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\Inventory\VarianceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OmoraInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login_and_can_authenticate(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('InvenKopi');

        $response = $this->post('/login', [
            'username' => 'supervisor_omora',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('t_log_aktivitas', [
            'aksi'  => 'LOGIN',
            'modul' => 'M01 Autentikasi',
        ]);
    }

    public function test_proto_variance_and_proto_bom_calculations_match_excel_100_percent(): void
    {
        $service = app(VarianceService::class);
        $rows = collect($service->hitungVariance(1, '2026-11', 7, null, null, 7))->keyBy('sku');

        // DRY001: Biji Kopi House Blend
        $this->assertEquals(11520, $rows['DRY001']['usage']);
        $this->assertEquals(2440, $rows['DRY001']['std_end_stock']);
        $this->assertEquals(2350, $rows['DRY001']['pi_count']);
        $this->assertEquals(-90, $rows['DRY001']['variance']);
        $this->assertEquals(-3.7, $rows['DRY001']['persen_variance']);
        $this->assertEquals('Low Var', $rows['DRY001']['status']);
        $this->assertEquals(1.4, $rows['DRY001']['doi_hari']);

        // DRY004: Gula Aren Cair (High Var.)
        $this->assertEquals(5000, $rows['DRY004']['usage']);
        $this->assertEquals(900, $rows['DRY004']['std_end_stock']);
        $this->assertEquals(700, $rows['DRY004']['pi_count']);
        $this->assertEquals(-200, $rows['DRY004']['variance']);
        $this->assertEquals(-22.2, $rows['DRY004']['persen_variance']);
        $this->assertEquals('High Var', $rows['DRY004']['status']);
        $this->assertEquals(1.0, $rows['DRY004']['doi_hari']);

        // FRS001: Susu UHT Full Cream (Medium Var.)
        $this->assertEquals(74600, $rows['FRS001']['usage']);
        $this->assertEquals(4800, $rows['FRS001']['std_end_stock']);
        $this->assertEquals(4200, $rows['FRS001']['pi_count']);
        $this->assertEquals(-600, $rows['FRS001']['variance']);
        $this->assertEquals(-12.5, $rows['FRS001']['persen_variance']);
        $this->assertEquals('Medium Var', $rows['FRS001']['status']);
        $this->assertEquals(0.4, $rows['FRS001']['doi_hari']);

        // Summary counts match Proto Variance row 3: No=2, Low=5, Medium=2, High=1
        $summary = $service->getDashboardSummary(1, '2026-11', 7, 7);
        $this->assertEquals(2, $summary['variance_counts']['no_var']);
        $this->assertEquals(5, $summary['variance_counts']['low_var']);
        $this->assertEquals(2, $summary['variance_counts']['medium_var']);
        $this->assertEquals(1, $summary['variance_counts']['high_var']);
    }

    public function test_rbac_enforcement_and_opname_approval_workflow(): void
    {
        $owner = User::where('username', 'owner_omora')->firstOrFail();
        $supervisor = User::where('username', 'supervisor_omora')->firstOrFail();
        $barista = User::where('username', 'barista_omora')->firstOrFail();
        $item = Item::where('sku', 'DRY001')->firstOrFail();

        // Owner & Barista cannot create master item (Supervisor full access only)
        $this->actingAs($owner)
            ->postJson('/app-api/items', [
                'sku'           => 'DRY099',
                'nama_item'     => 'Test Item Owner',
                'tipe_material' => 'DRY',
                'satuan_ecer'   => 'G',
                'satuan_utuh'   => 'PAC',
                'pack_standard' => 500,
                'stok_minimum'  => 100,
            ])
            ->assertStatus(403);

        $this->actingAs($barista)
            ->postJson('/app-api/items', [
                'sku'           => 'DRY099',
                'nama_item'     => 'Test Item Barista',
                'tipe_material' => 'DRY',
                'satuan_ecer'   => 'G',
                'satuan_utuh'   => 'PAC',
                'pack_standard' => 500,
                'stok_minimum'  => 100,
            ])
            ->assertStatus(403);

        // Owner cannot create/toggle user (Supervisor full access only)
        $this->actingAs($owner)
            ->patchJson('/app-api/users/' . $barista->id . '/toggle')
            ->assertStatus(403);

        // Supervisor has full access including creating master item & managing users
        $this->actingAs($supervisor)
            ->postJson('/app-api/items', [
                'sku'           => 'DRY099',
                'nama_item'     => 'Test Item Supervisor',
                'tipe_material' => 'DRY',
                'satuan_ecer'   => 'G',
                'satuan_utuh'   => 'PAC',
                'pack_standard' => 500,
                'stok_minimum'  => 100,
            ])
            ->assertStatus(201);

        // Barista submits PI -> saved as draft awaiting Supervisor approval
        $this->actingAs($barista)
            ->postJson('/app-api/stock-opnames', [
                'tanggal'   => '2026-11-20',
                'outlet_id' => 1,
                'status'    => 'posted',
                'catatan'   => 'PI shift malam',
                'items'     => [
                    ['item_id' => $item->id, 'sisa_utuh' => 2, 'sisa_ecer' => 440],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('status', 'draft');

        $draftOpname = StockOpname::where('status', 'draft')->latest('id')->firstOrFail();

        // Barista cannot approve own draft
        $this->actingAs($barista)
            ->patchJson('/app-api/stock-opnames/' . $draftOpname->id . '/approve')
            ->assertStatus(403);

        // Supervisor approves draft -> becomes posted
        $this->actingAs($supervisor)
            ->patchJson('/app-api/stock-opnames/' . $draftOpname->id . '/approve')
            ->assertOk();

        $this->assertEquals('posted', $draftOpname->fresh()->status);

        // Export CSV works cleanly
        $this->actingAs($owner)
            ->get('/reports/variance/export?outlet_id=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        // Role-based menu & route visibility: Owner sees all (read-only), Supervisor sees all (full access)
        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-section="users"', false)
            ->assertSee('data-section="stock-opname"', false)
            ->assertSee('data-section="items"', false)
            ->assertSee('data-section="suppliers-outlets"', false);

        $this->actingAs($owner)->get('/stock-opname')->assertOk();

        $this->actingAs($supervisor)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-section="items"', false)
            ->assertSee('data-section="stock-opname"', false)
            ->assertSee('data-section="users"', false);

        $this->actingAs($supervisor)->get('/users')->assertOk();

        $this->actingAs($barista)
            ->get('/')
            ->assertOk()
            ->assertSee('data-section="dashboard"', false)
            ->assertSee('data-section="stock-opname"', false)
            ->assertDontSee('data-section="variance"', false)
            ->assertDontSee('data-section="rekomendasi-order"', false)
            ->assertDontSee('data-section="users"', false);

        $this->actingAs($barista)->get('/variance')->assertRedirect('/dashboard');
    }
}

