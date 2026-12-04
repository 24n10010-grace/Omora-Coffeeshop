<?php

namespace Tests\Feature\Api;

use App\Models\LogAktivitas;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthAndUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_login_fetch_profile_and_logout(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $supervisor = User::factory()->supervisor()->create([
            'username'     => 'supervisor_omora',
            'email'        => 'kirana@omoracoffee.com',
            'nama_lengkap' => 'Kirana Ayu Dwi Putri',
            'outlet_id'    => $outlet->id,
        ]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'username' => 'supervisor_omora',
            'password' => 'password123',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.username', 'supervisor_omora')
            ->assertJsonPath('data.user.role', 'supervisor')
            ->assertJsonPath('data.user.outlet.kode_outlet', 'OUT001');

        $token = $loginResponse->json('data.token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $supervisor->id)
            ->assertJsonPath('data.username', 'supervisor_omora');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('t_log_aktivitas', [
            'user_id' => $supervisor->id,
            'aksi'    => 'LOGIN',
            'modul'   => 'M01',
        ]);
        $this->assertDatabaseHas('t_log_aktivitas', [
            'user_id' => $supervisor->id,
            'aksi'    => 'LOGOUT',
            'modul'   => 'M01',
        ]);
    }

    public function test_login_fails_with_invalid_credentials_or_inactive_account(): void
    {
        User::factory()->inactive()->create([
            'username' => 'inactive_user',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'inactive_user',
            'password' => 'wrong-password',
        ])->assertStatus(401)
          ->assertJsonPath('success', false);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'inactive_user',
            'password' => 'password123',
        ])->assertStatus(403)
          ->assertJsonPath('success', false);
    }

    public function test_protected_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_only_owner_can_manage_users_and_view_activity_logs(): void
    {
        $owner = User::factory()->owner()->create(['username' => 'owner_omora']);
        $supervisor = User::factory()->supervisor()->create(['username' => 'supervisor_omora']);
        $staff = User::factory()->create(['username' => 'barista_omora']);

        // Supervisor and Staff are forbidden
        Sanctum::actingAs($supervisor);
        $this->getJson('/api/v1/users')->assertStatus(403);
        $this->getJson('/api/v1/logs')->assertStatus(403);

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/users', [])->assertStatus(403);

        // Owner can list, create, update, soft-disable users, and view logs
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3);

        $createRes = $this->postJson('/api/v1/users', [
            'username'     => 'barista_baru',
            'email'        => 'barista2@omoracoffee.com',
            'password'     => 'secret123',
            'nama_lengkap' => 'Barista Shift Malam',
            'role'         => 'staff',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.username', 'barista_baru')
            ->assertJsonPath('data.is_active', true);

        $newUserId = $createRes->json('data.id');

        $this->putJson("/api/v1/users/{$newUserId}", [
            'nama_lengkap' => 'Barista Shift Malam Updated',
            'role'         => 'supervisor',
        ])->assertOk()
          ->assertJsonPath('data.role', 'supervisor');

        // Owner cannot deactivate own active account
        $this->deleteJson("/api/v1/users/{$owner->id}")
            ->assertStatus(422);

        // Soft-disable created user
        $this->deleteJson("/api/v1/users/{$newUserId}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // View activity logs
        $this->assertGreaterThanOrEqual(3, LogAktivitas::count());
        $this->getJson('/api/v1/logs?modul=M01')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
