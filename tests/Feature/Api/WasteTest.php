<?php

namespace Tests\Feature\Api;

use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WasteTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_and_supervisor_can_record_waste_and_deduct_stock_ledger(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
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

        StockLedger::create([
            'outlet_id'      => $outlet->id,
            'item_id'        => $susu->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 1,
            'qty_masuk'      => 5000,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 5000,
            'created_at'     => now(),
        ]);

        $owner = User::factory()->owner()->create();
        $staff = User::factory()->create(['outlet_id' => $outlet->id]);

        // Owner read-only
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/wastes', [])->assertStatus(403);

        // Staff records waste
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($staff);

        $res = $this->postJson('/api/v1/wastes', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $outlet->id,
            'sku'       => 'FRS001',
            'qty_ecer'  => 350,
            'alasan'    => 'Susu tumpah saat steaming',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.qty_ecer', 350)
            ->assertJsonPath('data.item.sku', 'FRS001');

        $noDokumen = $res->json('data.no_dokumen');
        $this->assertStringStartsWith('WST-20261204-', $noDokumen);

        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $outlet->id,
            'item_id'      => $susu->id,
            'jenis_mutasi' => 'waste',
            'qty_keluar'   => 350,
            'saldo_ecer'   => 4650,
        ]);

        $this->getJson('/api/v1/wastes?sku=FRS001')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/v1/wastes/{$noDokumen}")
            ->assertOk()
            ->assertJsonPath('data.no_dokumen', $noDokumen);
    }
}
