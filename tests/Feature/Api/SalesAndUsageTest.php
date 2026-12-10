<?php

namespace Tests\Feature\Api;

use App\Models\Bom;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\User;
use Database\Seeders\DemoTransactionSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesAndUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_record_sale_and_deduct_bom_usage_in_stock_ledger(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $owner = User::factory()->owner()->create();
        $supervisor = User::factory()->supervisor()->create(['outlet_id' => $outlet->id]);
        $staff = User::factory()->create(['outlet_id' => $outlet->id]);

        $kopi = Item::create([
            'sku'           => 'DRY001',
            'nama_item'     => 'Biji Kopi House Blend',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 1000,
            'stok_minimum'  => 2000,
        ]);

        $susu = Item::create([
            'sku'           => 'FRS001',
            'nama_item'     => 'Susu UHT Full Cream',
            'tipe_material' => 'FRS',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'CAR',
            'pack_standard' => 1000,
            'stok_minimum'  => 5000,
        ]);

        $latte = Menu::create([
            'kode_menu' => 'MNU002',
            'nama_menu' => 'Latte',
            'kategori'  => 'Kopi',
            'harga'     => 24000,
        ]);

        Bom::create(['menu_id' => $latte->id, 'item_id' => $kopi->id, 'qty_per_porsi' => 18, 'satuan' => 'G']);
        Bom::create(['menu_id' => $latte->id, 'item_id' => $susu->id, 'qty_per_porsi' => 150, 'satuan' => 'ML']);

        // Seed initial stock in ledger
        StockLedger::create([
            'outlet_id'      => $outlet->id,
            'item_id'        => $kopi->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 1,
            'qty_masuk'      => 1000,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 1000,
            'created_at'     => now(),
        ]);

        // Owner is read-only
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/sales', [])->assertStatus(403);

        // Staff posts sale of 10 Latte -> 180G kopi + 1500ML susu
        Sanctum::actingAs($staff);
        $saleRes = $this->postJson('/api/v1/sales', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $outlet->id,
            'shift'     => 'pagi',
            'items'     => [
                ['kode_menu' => 'MNU002', 'qty' => 10],
            ],
        ]);

        $saleRes->assertStatus(201)
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.total_qty', 10)
            ->assertJsonPath('data.total_nominal', 240000);

        $noDokumen = $saleRes->json('data.no_dokumen');
        $this->assertStringStartsWith('SAL-20261204-', $noDokumen);

        // Check ledger balances
        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $outlet->id,
            'item_id'      => $kopi->id,
            'jenis_mutasi' => 'usage',
            'qty_keluar'   => 180,
            'saldo_ecer'   => 820,
        ]);

        // Check usage endpoint & breakdown
        $this->getJson("/api/v1/sales/{$noDokumen}")
            ->assertOk()
            ->assertJsonCount(2, 'data.usage_breakdown');

        $this->getJson('/api/v1/usage?periode=2026-12&outlet_id=' . $outlet->id)
            ->assertOk()
            ->assertJsonPath('data.0.sku', 'DRY001')
            ->assertJsonPath('data.0.total_usage', 180);

        // Staff cannot void; Supervisor can void and reverse ledger
        $this->postJson("/api/v1/sales/{$noDokumen}/void")->assertStatus(403);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($supervisor);
        $this->postJson("/api/v1/sales/{$noDokumen}/void")
            ->assertOk()
            ->assertJsonPath('data.status', 'void');

        // Usage after void is 0
        $this->getJson('/api/v1/usage?periode=2026-12&outlet_id=' . $outlet->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_seeded_usage_matches_proto_variance_numbers(): void
    {
        $this->seed([MasterDataSeeder::class, DemoTransactionSeeder::class]);

        $supervisor = User::where('username', 'supervisor_omora')->firstOrFail();
        Sanctum::actingAs($supervisor);

        $res = $this->getJson('/api/v1/usage?periode=2026-11&outlet_id=1')
            ->assertOk();

        $bySku = collect($res->json('data'))->keyBy('sku');

        $this->assertEquals(11520, $bySku['DRY001']['total_usage']);
        $this->assertEquals(2400, $bySku['DRY002']['total_usage']);
        $this->assertEquals(1800, $bySku['DRY003']['total_usage']);
        $this->assertEquals(5000, $bySku['DRY004']['total_usage']);
        $this->assertEquals(74600, $bySku['FRS001']['total_usage']);
        $this->assertEquals(80, $bySku['FRS002']['total_usage']);
        $this->assertEquals(400, $bySku['FRS003']['total_usage']);
        $this->assertEquals(700, $bySku['PKG001']['total_usage']);
        $this->assertEquals(700, $bySku['PKG002']['total_usage']);
        $this->assertEquals(620, $bySku['PKG003']['total_usage']);
    }
}
