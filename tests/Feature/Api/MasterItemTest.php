<?php

namespace Tests\Feature\Api;

use App\Models\Bom;
use App\Models\Item;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MasterItemTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_roles_can_read_and_filter_items_while_only_supervisor_can_modify(): void
    {
        $owner = User::factory()->owner()->create();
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

        // Owner & Staff: read-only
        foreach ([$owner, $staff] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/items?tipe_material=DRY&search=Kopi')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.sku', 'DRY001');

            $this->getJson('/api/v1/items/DRY001')
                ->assertOk()
                ->assertJsonPath('data.pack_standard', 1000);

            $this->postJson('/api/v1/items', [
                'sku'           => 'FRS999',
                'nama_item'     => 'Test Item',
                'tipe_material' => 'FRS',
                'satuan_ecer'   => 'ML',
                'satuan_utuh'   => 'CAR',
                'pack_standard' => 1000,
            ])->assertStatus(403);
        }

        // Supervisor: full CRUD + soft-disable
        Sanctum::actingAs($supervisor);

        // Validation error on invalid pack_standard
        $this->postJson('/api/v1/items', [
            'sku'           => 'FRS001',
            'nama_item'     => 'Susu UHT Full Cream',
            'tipe_material' => 'FRS',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'CAR',
            'pack_standard' => 0,
        ])->assertStatus(422)
          ->assertJsonStructure(['errors' => ['pack_standard']]);

        $createRes = $this->postJson('/api/v1/items', [
            'sku'           => 'frs001',
            'nama_item'     => 'Susu UHT Full Cream',
            'tipe'          => 'FRS',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'CAR',
            'pack_standard' => 1000,
            'stok_minimum'  => 5000,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.sku', 'FRS001')
            ->assertJsonPath('data.pack_standard', 1000);

        $this->putJson('/api/v1/items/FRS001', [
            'stok_minimum' => 6000,
        ])->assertOk()
          ->assertJsonPath('data.stok_minimum', 6000);

        $this->deleteJson('/api/v1/items/FRS001')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/items?all=true&is_active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_updating_item_satuan_ecer_keeps_existing_bom_unit_synced(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        Sanctum::actingAs($supervisor);

        $item = Item::create([
            'sku'           => 'DRY010',
            'nama_item'     => 'Matcha Powder',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 500,
            'stok_minimum'  => 500,
        ]);

        $menu = Menu::create([
            'kode_menu' => 'MNU010',
            'nama_menu' => 'Matcha Latte',
            'kategori'  => 'Non-Kopi',
            'harga'     => 25000,
        ]);

        Bom::create([
            'menu_id'       => $menu->id,
            'item_id'       => $item->id,
            'qty_per_porsi' => 15,
            'satuan'        => 'G',
        ]);

        $this->putJson('/api/v1/items/DRY010', [
            'satuan_ecer' => 'ML',
        ])->assertOk();

        $this->assertDatabaseHas('t_bom', [
            'menu_id' => $menu->id,
            'item_id' => $item->id,
            'satuan'  => 'ML',
        ]);
    }
}
