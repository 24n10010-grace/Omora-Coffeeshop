<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\DemoTransactionSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VarianceAndInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_variance_alerts_and_reorder_match_proto_variance_and_enforce_rbac(): void
    {
        $this->seed([MasterDataSeeder::class, DemoTransactionSeeder::class]);

        $staff = User::where('username', 'barista_omora')->firstOrFail();
        $owner = User::where('username', 'owner_omora')->firstOrFail();
        $supervisor = User::where('username', 'supervisor_omora')->firstOrFail();

        // Staff is forbidden from M10 & M11 analytics
        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/variance?periode=2026-11&outlet_id=1')->assertStatus(403);
        $this->getJson('/api/v1/inventory/alerts?periode=2026-11&outlet_id=1')->assertStatus(403);
        $this->getJson('/api/v1/inventory/reorder-suggestions?periode=2026-11&outlet_id=1')->assertStatus(403);

        // Owner can view variance & alerts
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($owner);

        $varRes = $this->getJson('/api/v1/variance?periode=2026-11&outlet_id=1')
            ->assertOk()
            ->assertJsonPath('meta.summary.total_sku', 10)
            ->assertJsonPath('meta.summary.no_var', 2)
            ->assertJsonPath('meta.summary.low_var', 5)
            ->assertJsonPath('meta.summary.medium_var', 2)
            ->assertJsonPath('meta.summary.high_var', 1);

        $bySku = collect($varRes->json('data'))->keyBy('sku');
        $this->assertEquals(2440.0, $bySku['DRY001']['std_end_stock']);
        $this->assertEquals(2350.0, $bySku['DRY001']['pi_count']);
        $this->assertEquals(-90.0, $bySku['DRY001']['variance']);
        $this->assertEquals(-3.69, $bySku['DRY001']['persen_variance']);
        $this->assertEquals('Low Var', $bySku['DRY001']['status']);
        $this->assertEquals(1.4, $bySku['DRY001']['doi_hari']);

        $this->assertEquals('High Var', $bySku['DRY004']['status']);
        $this->assertEquals(-22.22, $bySku['DRY004']['persen_variance']);
        $this->assertEquals('Medium Var', $bySku['FRS001']['status']);
        $this->assertEquals('No Var', $bySku['DRY003']['status']);

        // Alerts: DRY004 (700 <= 750 -> KRITIS), FRS001 (4200 <= 5000 -> MENIPIS), PKG002 (96 <= 100 -> MENIPIS)
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($supervisor);

        $alertsRes = $this->getJson('/api/v1/inventory/alerts?periode=2026-11&outlet_id=1')
            ->assertOk();

        $alertsBySku = collect($alertsRes->json('data'))->keyBy('sku');
        $this->assertEquals('KRITIS', $alertsBySku['DRY004']['status']);
        $this->assertEquals('MENIPIS', $alertsBySku['FRS001']['status']);
        $this->assertEquals('MENIPIS', $alertsBySku['PKG002']['status']);

        // Reorder suggestions
        $reorderRes = $this->getJson('/api/v1/inventory/reorder-suggestions?periode=2026-11&outlet_id=1&target_doi=3')
            ->assertOk();

        $reorderBySku = collect($reorderRes->json('data'))->keyBy('sku');
        $this->assertArrayHasKey('DRY004', $reorderBySku->all());
        $this->assertArrayHasKey('FRS001', $reorderBySku->all());
        $this->assertGreaterThan(0, $reorderBySku['DRY004']['rekomendasi_order_utuh']);
        $this->assertEquals('TINGGI', $reorderBySku['DRY004']['prioritas']);

        // Stock ledger endpoint
        $this->getJson('/api/v1/inventory/ledger?outlet_id=1')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 10);
    }
}
