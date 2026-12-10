<?php

namespace Tests\Feature\Api;

use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StockOpnameTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_save_and_update_draft_pi_and_supervisor_approves_with_ledger_adjustment(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $kopi = Item::create([
            'sku'           => 'DRY001',
            'nama_item'     => 'Biji Kopi House Blend',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 1000,
            'stok_minimum'  => 2000,
        ]);

        // System ledger balance = 2440 G
        StockLedger::create([
            'outlet_id'      => $outlet->id,
            'item_id'        => $kopi->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 1,
            'qty_masuk'      => 2440,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 2440,
            'created_at'     => now(),
        ]);

        $supervisor = User::factory()->supervisor()->create(['outlet_id' => $outlet->id]);
        $staff = User::factory()->create(['outlet_id' => $outlet->id]);

        // Staff submits draft PI: 2 PAC + 300 G = 2300 G
        Sanctum::actingAs($staff);
        $createRes = $this->postJson('/api/v1/stock-opnames', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $outlet->id,
            'status'    => 'draft',
            'catatan'   => 'Draft hitung fisik shift malam',
            'items'     => [
                ['sku' => 'DRY001', 'sisa_utuh' => 2, 'sisa_ecer' => 300],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.details.0.total_ecer', 2300)
            ->assertJsonPath('data.details.0.satuan', 'G');

        $noDokumen = $createRes->json('data.no_dokumen');
        $this->assertStringStartsWith('PI-20261204-', $noDokumen);

        // Draft does not adjust ledger yet
        $this->assertDatabaseCount('t_stock_ledger', 1);

        // Staff updates draft to 2 PAC + 350 G = 2350 G
        $this->putJson("/api/v1/stock-opnames/{$noDokumen}", [
            'items' => [
                ['sku' => 'DRY001', 'sisa_utuh' => 2, 'sisa_ecer' => 350],
            ],
        ])->assertOk()
          ->assertJsonPath('data.details.0.total_ecer', 2350);

        // Staff cannot approve
        $this->postJson("/api/v1/stock-opnames/{$noDokumen}/approve")->assertStatus(403);

        // Supervisor approves -> records opname_adj (-90 G) so ledger saldo = 2350 G
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($supervisor);

        $this->postJson("/api/v1/stock-opnames/{$noDokumen}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        $this->assertDatabaseHas('t_stock_ledger', [
            'outlet_id'    => $outlet->id,
            'item_id'      => $kopi->id,
            'jenis_mutasi' => 'opname_adj',
            'qty_keluar'   => 90,
            'saldo_ecer'   => 2350,
        ]);

        // Cannot edit posted opname
        $this->putJson("/api/v1/stock-opnames/{$noDokumen}", [
            'catatan' => 'Attempt edit',
        ])->assertStatus(409);

        // Supervisor can void posted opname -> reverses adjustment back to 2440
        $this->postJson("/api/v1/stock-opnames/{$noDokumen}/void")
            ->assertOk()
            ->assertJsonPath('data.status', 'void');

        $latestSaldo = StockLedger::where('outlet_id', $outlet->id)
            ->where('item_id', $kopi->id)
            ->orderByDesc('id')
            ->value('saldo_ecer');
        $this->assertEquals(2440.0, (float) $latestSaldo);
    }
}
