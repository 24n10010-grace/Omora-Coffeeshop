<?php

namespace Tests\Feature\Api;

use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeededMasterDataApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_accounts_can_authenticate_and_access_seeded_m01_to_m04_data(): void
    {
        $this->seed(MasterDataSeeder::class);

        // Login as Supervisor (Kirana)
        $login = $this->postJson('/api/v1/auth/login', [
            'username' => 'supervisor_omora',
            'password' => 'password123',
        ])->assertOk();

        $supToken = $login->json('data.token');

        $this->withToken($supToken)
            ->getJson('/api/v1/items?all=true')
            ->assertOk()
            ->assertJsonCount(10, 'data');

        $this->withToken($supToken)
            ->getJson('/api/v1/menus?all=true')
            ->assertOk()
            ->assertJsonCount(7, 'data');

        $this->withToken($supToken)
            ->getJson('/api/v1/menus/MNU004/bom')
            ->assertOk()
            ->assertJsonPath('data.kode_menu', 'MNU004')
            ->assertJsonCount(6, 'data.resep');

        $this->withToken($supToken)
            ->getJson('/api/v1/outlets?all=true')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($supToken)
            ->getJson('/api/v1/suppliers?all=true')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // Reset cached auth guard user before switching bearer token in the same test
        $this->app['auth']->forgetGuards();

        // Login as Owner (Michelle) and inspect users + logs
        $ownerLogin = $this->postJson('/api/v1/auth/login', [
            'username' => 'owner_omora',
            'password' => 'password123',
        ])->assertOk();

        $ownerToken = $ownerLogin->json('data.token');

        $this->withToken($ownerToken)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3);

        $this->withToken($ownerToken)
            ->getJson('/api/v1/logs?modul=M01')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
