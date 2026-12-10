<?php

namespace Tests\Feature\Api;

use App\Models\BeginStock;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\User;
use App\Services\Inventory\ReportExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BugFixRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_lowercase_no_dokumen_and_trimmed_username_work_consistently(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $supervisor = User::factory()->supervisor()->create([
            'username'  => 'supervisor_omora',
            'outlet_id' => $outlet->id,
        ]);

        $item = Item::create([
            'sku'           => 'DRY001',
            'nama_item'     => 'Biji Kopi House Blend',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'G',
            'satuan_utuh'   => 'PAC',
            'pack_standard' => 1000,
            'stok_minimum'  => 2000,
        ]);

        // Trimmed username login
        $this->postJson('/api/v1/auth/login', [
            'username' => '  supervisor_omora  ',
            'password' => 'password123',
        ])->assertOk();

        Sanctum::actingAs($supervisor);

        // Lowercase no_dokumen normalized to uppercase and resolvable via GET
        $this->postJson('/api/v1/wastes', [
            'no_dokumen' => 'wst-custom-01',
            'tanggal'    => '2026-12-04',
            'outlet_id'  => $outlet->id,
            'sku'        => 'DRY001',
            'qty_ecer'   => 50,
            'alasan'     => 'Tumpah',
        ])->assertStatus(201)
          ->assertJsonPath('data.no_dokumen', 'WST-CUSTOM-01');

        $this->getJson('/api/v1/wastes/wst-custom-01')
            ->assertOk()
            ->assertJsonPath('data.no_dokumen', 'WST-CUSTOM-01');

        // Draft stock opname updated using item_id without sku and posted in one PUT
        $draftRes = $this->postJson('/api/v1/stock-opnames', [
            'no_dokumen' => 'pi-custom-01',
            'tanggal'    => '2026-12-04',
            'outlet_id'  => $outlet->id,
            'status'     => 'draft',
            'items'      => [['item_id' => $item->id, 'sisa_utuh' => 1, 'sisa_ecer' => 200]],
        ])->assertStatus(201);

        $this->putJson('/api/v1/stock-opnames/pi-custom-01', [
            'status' => 'posted',
            'items'  => [['item_id' => $item->id, 'sisa_utuh' => 2, 'sisa_ecer' => 0]],
        ])->assertOk()
          ->assertJsonPath('data.status', 'posted')
          ->assertJsonPath('data.details.0.total_ecer', 2000);

        $latestSaldo = StockLedger::where('outlet_id', $outlet->id)
            ->where('item_id', $item->id)
            ->orderByDesc('id')
            ->value('saldo_ecer');
        $this->assertEquals(2000.0, (float) $latestSaldo);
    }

    public function test_analytics_validate_outlet_and_date_range_and_respect_zero_pi_count(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $supervisor = User::factory()->supervisor()->create(['outlet_id' => $outlet->id]);

        $item = Item::create([
            'sku'           => 'DRY004',
            'nama_item'     => 'Gula Aren Cair',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'BOX',
            'pack_standard' => 1000,
            'stok_minimum'  => 1500,
        ]);

        BeginStock::create([
            'outlet_id' => $outlet->id,
            'item_id'   => $item->id,
            'periode'   => '2026-12',
            'qty_ecer'  => 2000,
            'user_id'   => $supervisor->id,
        ]);

        StockLedger::create([
            'outlet_id'      => $outlet->id,
            'item_id'        => $item->id,
            'tanggal'        => '2026-12-01',
            'jenis_mutasi'   => 'begin_stock',
            'referensi_tipe' => 'r_begin_stock',
            'referensi_id'   => 1,
            'qty_masuk'      => 2000,
            'qty_keluar'     => 0,
            'saldo_ecer'     => 2000,
            'created_at'     => now(),
        ]);

        Sanctum::actingAs($supervisor);

        // Non-existent outlet_id returns 404 instead of silent zero report
        $this->getJson('/api/v1/variance?outlet_id=9999&periode=2026-12')->assertStatus(404);
        $this->getJson('/api/v1/inventory/alerts?outlet_id=9999&periode=2026-12')->assertStatus(404);
        $this->getJson('/api/v1/dashboard/summary?outlet_id=9999&periode=2026-12')->assertStatus(404);

        // Invalid date range from > to returns 422
        $this->getJson("/api/v1/variance?outlet_id={$outlet->id}&from=2026-12-10&to=2026-12-01")
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['from']]);

        // Zero PI count triggers KRITIS alert (0 <= 1500) even when begin_stock was 2000
        $this->postJson('/api/v1/stock-opnames', [
            'tanggal'   => '2026-12-04',
            'outlet_id' => $outlet->id,
            'status'    => 'posted',
            'items'     => [['sku' => 'DRY004', 'sisa_utuh' => 0, 'sisa_ecer' => 0]],
        ])->assertStatus(201);

        $this->getJson("/api/v1/inventory/alerts?outlet_id={$outlet->id}&periode=2026-12")
            ->assertOk()
            ->assertJsonPath('data.0.sku', 'DRY004')
            ->assertJsonPath('data.0.sisa_stok', 0)
            ->assertJsonPath('data.0.status', 'KRITIS');
    }

    public function test_pdf_export_supports_multipage_and_utf8_punctuation(): void
    {
        $service = app(ReportExportService::class);
        $rows = [];
        for ($i = 1; $i <= 55; $i++) {
            $rows[] = [
                'sku'             => sprintf('SKU%03d', $i),
                'nama_item'       => "Bahan Baku – Uji #{$i}",
                'std_end_stock'   => 100.0,
                'pi_count'        => 95.0,
                'variance'        => -5.0,
                'persen_variance' => -5.0,
                'doi_hari'        => 2.5,
                'status'          => 'Low Var',
            ];
        }

        $pdf = $service->buildVariancePdf($rows, 'OMORA – Bar Utama', '2026-12');
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertStringNotContainsString('–', $pdf);
    }
}
