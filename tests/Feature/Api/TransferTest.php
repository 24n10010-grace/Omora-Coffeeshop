<?php

namespace Tests\Feature\Api;

use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfer_records_trf_out_and_trf_in_across_outlets(): void
    {
        $bar = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $gudang = Outlet::create([
            'kode_outlet' => 'OUT002',
            'nama_outlet' => 'OMORA – Gudang Pusat',
            'is_active'   => true,
        ]);

        $cup = Item::create([
            'sku'           => 'PKG001',
            'nama_item'     => 'Cup Plastik 16 Oz',
            'tipe_material' => 'PKG',
            'satuan_ecer'   => 'PC',
            'satuan_utuh'   => 'POC',
            'pack_standard' => 50,
            'stok_minimum'  => 100,
        ]);

        // Seed Gudang initial balance = 500 PC, Bar = 100 PC
        StockLedger::create([
            'outlet_id'      => $gudang->id,
            'item_id'        => $cup->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 1,
            'qty_masuk'      => 500,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 500,
            'created_at'     => now(),
        ]);

        StockLedger::create([
            'outlet_id'      => $bar->id,
            'item_id'        => $cup->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 2,
            'qty_masuk'      => 100,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 100,
            'created_at'     => now(),
        ]);

        $supervisor = User::factory()->supervisor()->create(['outlet_id' => $bar->id]);
        Sanctum::actingAs($supervisor);

        // Cannot transfer to the same outlet
        $this->postJson('/api/v1/transfers', [
            'tanggal'          => '2026-12-04',
            'outlet_asal_id'   => $gudang->id,
            'outlet_tujuan_id' => $gudang->id,
            'items'            => [['sku' => 'PKG001', 'qty_ecer' => 100]],
        ])->assertStatus(422)
          ->assertJsonStructure(['errors' => ['outlet_tujuan_id']]);

        // Valid transfer 150 PC from Gudang to Bar
        $res = $this->postJson('/api/v1/transfers', [
            'tanggal'          => '2026-12-04',
            'outlet_asal_id'   => $gudang->id,
            'outlet_tujuan_id' => $bar->id,
            'catatan'          => 'Isi ulang cup bar utama',
            'items'            => [['sku' => 'PKG001', 'qty_ecer' => 150]],
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.total_ecer', 150);

        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $gudang->id,
            'item_id'      => $cup->id,
            'jenis_mutasi' => 'trf_out',
            'qty_keluar'   => 150,
            'saldo_ecer'   => 350,
        ]);

        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $bar->id,
            'item_id'      => $cup->id,
            'jenis_mutasi' => 'trf_in',
            'qty_masuk'    => 150,
            'saldo_ecer'   => 250,
        ]);

        $this->getJson('/api/v1/transfers?outlet_id=' . $bar->id)
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
