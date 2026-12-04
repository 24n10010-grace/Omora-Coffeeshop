<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OutletAndSupplierTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_can_crud_outlets_and_suppliers_while_owner_and_staff_are_read_only(): void
    {
        $owner = User::factory()->owner()->create();
        $supervisor = User::factory()->supervisor()->create();
        $staff = User::factory()->create();

        Sanctum::actingAs($supervisor);

        // Create outlet
        $outletRes = $this->postJson('/api/v1/outlets', [
            'kode_outlet' => 'out001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'alamat'      => 'Jl. Pawiyatan Luhur, Semarang',
            'telepon'     => '024-8441555',
        ]);

        $outletRes->assertStatus(201)
            ->assertJsonPath('data.kode_outlet', 'OUT001');

        $outletId = $outletRes->json('data.id');

        // Update outlet by kode_outlet
        $this->putJson('/api/v1/outlets/OUT001', [
            'nama_outlet' => 'OMORA – Bar Utama Revisi',
        ])->assertOk()
          ->assertJsonPath('data.nama_outlet', 'OMORA – Bar Utama Revisi');

        // Create supplier
        $supplierRes = $this->postJson('/api/v1/suppliers', [
            'kode_supplier' => 'sup001',
            'nama_supplier' => 'PT Roastery Nusantara Jaya',
            'kontak_person' => 'Bpk. Hendra',
            'telepon'       => '0812-3456-7890',
        ]);

        $supplierRes->assertStatus(201)
            ->assertJsonPath('data.kode_supplier', 'SUP001');

        $supplierId = $supplierRes->json('data.id');

        // Update supplier by id
        $this->putJson("/api/v1/suppliers/{$supplierId}", [
            'kontak_person' => 'Ibu Maya',
        ])->assertOk()
          ->assertJsonPath('data.kontak_person', 'Ibu Maya');

        // Owner & Staff can read, cannot create/delete
        foreach ([$owner, $staff] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/outlets')->assertOk()->assertJsonCount(1, 'data');
            $this->getJson("/api/v1/outlets/{$outletId}")->assertOk();
            $this->getJson('/api/v1/suppliers')->assertOk()->assertJsonCount(1, 'data');
            $this->getJson('/api/v1/suppliers/SUP001')->assertOk();

            $this->postJson('/api/v1/outlets', [
                'kode_outlet' => 'OUT999',
                'nama_outlet' => 'Blocked',
            ])->assertStatus(403);

            $this->deleteJson("/api/v1/suppliers/{$supplierId}")->assertStatus(403);
        }

        // Supervisor soft-disables outlet & supplier
        Sanctum::actingAs($supervisor);
        $this->deleteJson("/api/v1/outlets/{$outletId}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->deleteJson('/api/v1/suppliers/SUP001')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }
}
