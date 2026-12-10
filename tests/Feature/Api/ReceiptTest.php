<?php

namespace Tests\Feature\Api;

use App\Models\Item;
use App\Models\Outlet;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_goods_receipt_calculates_total_ecer_and_updates_stock_ledger(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $supplier = Supplier::create([
            'kode_supplier' => 'SUP001',
            'nama_supplier' => 'PT Roastery Nusantara Jaya',
            'is_active'     => true,
        ]);

        Item::create([
            'sku'           => 'DRY001',
            'nama_item'     => 'Biji Kopi House Blend',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 1000,
            'stok_minimum'  => 2000,
        ]);

        $owner = User::factory()->owner()->create();
        $supervisor = User::factory()->supervisor()->create(['outlet_id' => $outlet->id]);
        $staff = User::factory()->create(['outlet_id' => $outlet->id]);

        // Owner cannot create
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/receipts', [])->assertStatus(403);

        // Draft receipt by Staff
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($staff);

        // Zero qty fails validation
        $this->postJson('/api/v1/receipts', [
            'tanggal'     => '2026-12-04',
            'outlet_id'   => $outlet->id,
            'supplier_id' => $supplier->id,
            'items'       => [
                ['sku' => 'DRY001', 'qty_utuh' => 0, 'qty_ecer' => 0],
            ],
        ])->assertStatus(422);

        $createRes = $this->postJson('/api/v1/receipts', [
            'tanggal'     => '2026-12-04',
            'outlet_id'   => $outlet->id,
            'supplier_id' => $supplier->id,
            'status'      => 'draft',
            'items'       => [
                ['sku' => 'DRY001', 'qty_utuh' => 3, 'qty_ecer' => 250],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.total_ecer', 3250)
            ->assertJsonPath('data.details.0.total_ecer', 3250);

        $noDokumen = $createRes->json('data.no_dokumen');

        // Draft does not hit stock ledger yet
        $this->assertDatabaseCount('t_stock_ledger', 0);

        // Post draft
        $this->postJson("/api/v1/receipts/{$noDokumen}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $outlet->id,
            'jenis_mutasi' => 'receive',
            'qty_masuk'    => 3250,
            'saldo_ecer'   => 3250,
        ]);

        // Supervisor can void posted receipt
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($supervisor);

        $this->postJson("/api/v1/receipts/{$noDokumen}/void")
            ->assertOk()
            ->assertJsonPath('data.status', 'void');

        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $outlet->id,
            'jenis_mutasi' => 'opname_adj',
            'qty_keluar'   => 3250,
            'saldo_ecer'   => 0,
        ]);
    }
}
