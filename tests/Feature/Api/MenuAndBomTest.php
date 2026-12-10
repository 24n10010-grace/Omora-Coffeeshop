<?php

namespace Tests\Feature\Api;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MenuAndBomTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_can_manage_menus_and_sync_bom_with_unit_validation(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $staff = User::factory()->create();

        Item::create([
            'sku'           => 'DRY001',
            'nama_item'     => 'Biji Kopi House Blend',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 1000,
            'stok_minimum'  => 2000,
            'is_active'     => true,
        ]);

        Item::create([
            'sku'           => 'FRS001',
            'nama_item'     => 'Susu UHT Full Cream',
            'tipe_material' => 'FRS',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'CAR',
            'pack_standard' => 1000,
            'stok_minimum'  => 5000,
            'is_active'     => true,
        ]);

        Item::create([
            'sku'           => 'OLD001',
            'nama_item'     => 'Bahan Nonaktif',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 500,
            'stok_minimum'  => 0,
            'is_active'     => false,
        ]);

        Sanctum::actingAs($supervisor);

        // Create menu with initial BOM
        $createRes = $this->postJson('/api/v1/menus', [
            'kode_menu' => 'MNU002',
            'nama_menu' => 'Latte',
            'kategori'  => 'Kopi',
            'harga'     => 24000,
            'items'     => [
                ['sku' => 'DRY001', 'qty_per_porsi' => 18],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.kode_menu', 'MNU002')
            ->assertJsonPath('data.harga', 24000)
            ->assertJsonCount(1, 'data.bom');

        // Reject mismatched unit
        $this->putJson('/api/v1/menus/MNU002/bom', [
            'items' => [
                ['sku' => 'DRY001', 'qty_per_porsi' => 18, 'satuan' => 'ML'],
            ],
        ])->assertStatus(422)
          ->assertJsonStructure(['errors' => ['items.0.satuan']]);

        // Reject inactive item
        $this->putJson('/api/v1/menus/MNU002/bom', [
            'items' => [
                ['sku' => 'OLD001', 'qty_per_porsi' => 10],
            ],
        ])->assertStatus(422)
          ->assertJsonStructure(['errors' => ['items.0.sku']]);

        // Sync BOM using `resep` alias
        $this->putJson('/api/v1/menus/MNU002/bom', [
            'resep' => [
                ['sku' => 'DRY001', 'qty_per_porsi' => 18, 'satuan' => 'G'],
                ['sku' => 'FRS001', 'qty_per_porsi' => 150],
            ],
        ])->assertOk()
          ->assertJsonPath('data.total_items', 2)
          ->assertJsonCount(2, 'data.resep');

        // Update menu & soft-disable
        $this->putJson('/api/v1/menus/MNU002', [
            'harga' => 25000,
        ])->assertOk()
          ->assertJsonPath('data.harga', 25000);

        // Staff can read menu and BOM, but cannot write
        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/menus?with_bom=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(2, 'data.0.bom');

        $this->getJson('/api/v1/menus/MNU002/bom')
            ->assertOk()
            ->assertJsonCount(2, 'data.resep');

        $this->putJson('/api/v1/menus/MNU002/bom', [
            'items' => [['sku' => 'DRY001', 'qty_per_porsi' => 20]],
        ])->assertStatus(403);

        // Supervisor soft-disables menu
        Sanctum::actingAs($supervisor);
        $this->deleteJson('/api/v1/menus/MNU002')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }
}
