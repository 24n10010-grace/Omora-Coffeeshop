<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\DemoTransactionSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_summary_and_exports_work_for_owner_and_supervisor(): void
    {
        $this->seed([MasterDataSeeder::class, DemoTransactionSeeder::class]);

        $staff = User::where('username', 'barista_omora')->firstOrFail();
        $owner = User::where('username', 'owner_omora')->firstOrFail();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/dashboard/summary?periode=2026-11&outlet_id=1')->assertStatus(403);
        $this->get('/api/v1/reports/export-excel?periode=2026-11&outlet_id=1')->assertStatus(403);
        $this->get('/api/v1/reports/export-pdf?periode=2026-11&outlet_id=1')->assertStatus(403);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($owner);

        $summaryRes = $this->getJson('/api/v1/dashboard/summary?periode=2026-11&outlet_id=1')
            ->assertOk()
            ->assertJsonPath('data.total_item_sku', 10)
            ->assertJsonPath('data.total_menu_aktif', 7)
            ->assertJsonPath('data.transaksi_penerimaan', 1)
            ->assertJsonPath('data.transaksi_penjualan', 1)
            ->assertJsonPath('data.variance_summary.high_var', 1);

        $this->assertNotEmpty($summaryRes->json('data.top_usage'));
        $this->assertNotEmpty($summaryRes->json('data.high_var_items'));
        $this->assertEquals('FRS001', $summaryRes->json('data.top_usage.0.sku'));

        $xlsxRes = $this->get('/api/v1/reports/export-excel?periode=2026-11&outlet_id=1')
            ->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxRes->headers->get('Content-Type')
        );
        $this->assertStringStartsWith('PK', $xlsxRes->getContent());

        $pdfRes = $this->get('/api/v1/reports/export-pdf?periode=2026-11&outlet_id=1')
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-1.4', $pdfRes->getContent());
    }
}
