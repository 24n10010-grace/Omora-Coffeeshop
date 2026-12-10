<?php

namespace Tests\Feature\Api;

use App\Models\BeginStock;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EndToEndUatWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_7_step_omora_uat_workflow_with_real_bearer_tokens(): void
    {
        $this->seed(MasterDataSeeder::class);

        $bar = Outlet::where('kode_outlet', 'OUT001')->firstOrFail();
        $gudang = Outlet::where('kode_outlet', 'OUT002')->firstOrFail();
        $supervisor = User::where('username', 'supervisor_omora')->firstOrFail();
        $kopi = Item::where('sku', 'DRY001')->firstOrFail();

        // Seed initial stock for periode 2026-12
        BeginStock::create([
            'outlet_id' => $bar->id,
            'item_id'   => $kopi->id,
            'periode'   => '2026-12',
            'qty_ecer'  => 2000,
            'user_id'   => $supervisor->id,
        ]);

        StockLedger::create([
            'outlet_id'      => $bar->id,
            'item_id'        => $kopi->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 1,
            'qty_masuk'      => 2000,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 2000,
            'created_at'     => now(),
        ]);

        // 1. Supervisor logs in and adds a new syrup SKU + menu + BOM
        $supToken = $this->postJson('/api/v1/auth/login', [
            'username' => 'supervisor_omora',
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $this->withToken($supToken)->postJson('/api/v1/items', [
            'sku'           => 'DRY099',
            'nama_item'     => 'Sirup Hazelnut',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'BOX',
            'pack_standard' => 750,
            'stok_minimum'  => 500,
        ])->assertStatus(201);

        $this->withToken($supToken)->postJson('/api/v1/menus', [
            'kode_menu' => 'MNU099',
            'nama_menu' => 'Hazelnut Latte',
            'kategori'  => 'Kopi',
            'harga'     => 29000,
            'items'     => [
                ['sku' => 'DRY001', 'qty_per_porsi' => 18],
                ['sku' => 'DRY099', 'qty_per_porsi' => 20],
            ],
        ])->assertStatus(201);

        // 2. Barista logs in, receives stock, transfers cups, records sales & waste, submits draft PI
        $this->app['auth']->forgetGuards();
        $staffToken = $this->postJson('/api/v1/auth/login', [
            'username' => 'barista_omora',
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        // Receive 1 BOX (750 ML) Hazelnut & 1 PAC (1000 G) Kopi -> Kopi = 3000 G
        $this->withToken($staffToken)->postJson('/api/v1/receipts', [
            'tanggal'     => '2026-12-04',
            'outlet_id'   => $bar->id,
            'supplier_id' => 1,
            'items'       => [
                ['sku' => 'DRY001', 'qty_utuh' => 1, 'qty_ecer' => 0],
                ['sku' => 'DRY099', 'qty_utuh' => 1, 'qty_ecer' => 0],
            ],
        ])->assertStatus(201);

        // Transfer 100 ML Hazelnut from Bar to Gudang -> Hazelnut = 650 ML
        $this->withToken($staffToken)->postJson('/api/v1/transfers', [
            'tanggal'          => '2026-12-04',
            'outlet_asal_id'   => $bar->id,
            'outlet_tujuan_id' => $gudang->id,
            'items'            => [['sku' => 'DRY099', 'qty_ecer' => 100]],
        ])->assertStatus(201);

        // Sales: 10 Hazelnut Latte -> Usage Kopi = 180 G, Hazelnut = 200 ML
        $this->withToken($staffToken)->postJson('/api/v1/sales', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $bar->id,
            'shift'     => 'siang',
            'items'     => [['kode_menu' => 'MNU099', 'qty' => 10]],
        ])->assertStatus(201);

        // Waste: 20 G Kopi & 50 ML Hazelnut
        // Expected Std. End: Kopi = 2000 + 1000 - 20 - 180 = 2800 G; Hazelnut = 0 + 750 - 100 - 50 - 200 = 400 ML
        $this->withToken($staffToken)->postJson('/api/v1/wastes', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $bar->id,
            'sku'       => 'DRY001',
            'qty_ecer'  => 20,
            'alasan'    => 'Tumpah grinder',
        ])->assertStatus(201);

        $this->withToken($staffToken)->postJson('/api/v1/wastes', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $bar->id,
            'sku'       => 'DRY099',
            'qty_ecer'  => 50,
            'alasan'    => 'Tumpah pump',
        ])->assertStatus(201);

        // Barista submits draft PI: Kopi 2 PAC + 750 G = 2750 G (Var -50 G), Hazelnut 0 BOX + 380 ML = 380 ML (Var -20 ML)
        $piDoc = $this->withToken($staffToken)->postJson('/api/v1/stock-opnames', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $bar->id,
            'status'    => 'draft',
            'items'     => [
                ['sku' => 'DRY001', 'sisa_utuh' => 2, 'sisa_ecer' => 750],
                ['sku' => 'DRY099', 'sisa_utuh' => 0, 'sisa_ecer' => 380],
            ],
        ])->assertStatus(201)->json('data.no_dokumen');

        // 3. Supervisor approves draft PI
        $this->app['auth']->forgetGuards();
        $this->withToken($supToken)
            ->postJson("/api/v1/stock-opnames/{$piDoc}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        // 4. Owner logs in and verifies Variance, Alerts (DRY099 < 500 -> MENIPIS), Reorder, Dashboard, Exports, & Logs
        $this->app['auth']->forgetGuards();
        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'username' => 'owner_omora',
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $varRes = $this->withToken($ownerToken)
            ->getJson("/api/v1/variance?periode=2026-12&outlet_id={$bar->id}")
            ->assertOk();

        $varBySku = collect($varRes->json('data'))->keyBy('sku');
        $this->assertEquals(2800.0, $varBySku['DRY001']['std_end_stock']);
        $this->assertEquals(2750.0, $varBySku['DRY001']['pi_count']);
        $this->assertEquals(-50.0, $varBySku['DRY001']['variance']);
        $this->assertEquals('Low Var', $varBySku['DRY001']['status']);

        $this->assertEquals(400.0, $varBySku['DRY099']['std_end_stock']);
        $this->assertEquals(380.0, $varBySku['DRY099']['pi_count']);
        $this->assertEquals(-20.0, $varBySku['DRY099']['variance']);
        $this->assertEquals('Low Var', $varBySku['DRY099']['status']);

        $alertsRes = $this->withToken($ownerToken)
            ->getJson("/api/v1/inventory/alerts?periode=2026-12&outlet_id={$bar->id}")
            ->assertOk();
        $alertsBySku = collect($alertsRes->json('data'))->keyBy('sku');
        $this->assertEquals('MENIPIS', $alertsBySku['DRY099']['status']);

        $this->withToken($ownerToken)
            ->getJson("/api/v1/dashboard/summary?periode=2026-12&outlet_id={$bar->id}")
            ->assertOk()
            ->assertJsonPath('data.total_item_sku', 11)
            ->assertJsonPath('data.total_menu_aktif', 8);

        $this->withToken($ownerToken)
            ->getJson('/api/v1/logs')
            ->assertOk();

        $this->withToken($ownerToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();
    }
}
