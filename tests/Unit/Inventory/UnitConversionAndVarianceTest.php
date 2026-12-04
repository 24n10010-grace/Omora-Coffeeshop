<?php

namespace Tests\Unit\Inventory;

use App\Models\BeginStock;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\User;
use App\Services\Inventory\VarianceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitConversionAndVarianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fractional_utuh_ecer_conversion_and_variance_classification_thresholds(): void
    {
        $outlet = Outlet::create([
            'kode_outlet' => 'OUT001',
            'nama_outlet' => 'OMORA – Bar Utama',
            'is_active'   => true,
        ]);

        $user = User::factory()->supervisor()->create(['outlet_id' => $outlet->id]);

        // Pack standard = 700 ML, Begin = 1000 ML, PI = 0 ML -> High Var (-100%), KRITIS
        $sirup = Item::create([
            'sku'           => 'DRY003',
            'nama_item'     => 'Sirup Caramel',
            'tipe_material' => 'DRY',
            'satuan_ecer'   => 'ML',
            'satuan_utuh'   => 'BOX',
            'pack_standard' => 700,
            'stok_minimum'  => 500,
        ]);

        BeginStock::create([
            'outlet_id' => $outlet->id,
            'item_id'   => $sirup->id,
            'periode'   => '2026-12',
            'qty_ecer'  => 1000,
            'user_id'   => $user->id,
        ]);

        $opname = StockOpname::create([
            'no_dokumen' => 'PI-20261204-001',
            'tanggal'    => '2026-12-04',
            'outlet_id'  => $outlet->id,
            'user_id'    => $user->id,
            'status'     => 'posted',
        ]);

        StockOpnameDetail::create([
            'stock_opname_id' => $opname->id,
            'item_id'         => $sirup->id,
            'sisa_utuh'       => 0,
            'sisa_ecer'       => 0,
            'total_ecer'      => 0,
        ]);

        $service = app(VarianceService::class);
        $rows = $service->hitungVariance($outlet->id, '2026-12', 7);

        $this->assertCount(1, $rows);
        $this->assertEquals(1000.0, $rows[0]['std_end_stock']);
        $this->assertEquals(0.0, $rows[0]['pi_count']);
        $this->assertTrue($rows[0]['has_pi_count']);
        $this->assertEquals(-1000.0, $rows[0]['variance']);
        $this->assertEquals(-100.0, $rows[0]['persen_variance']);
        $this->assertEquals('High Var', $rows[0]['status']);

        // Effective stock must return 0.0 (not fallback to begin_stock 1000.0)
        $effective = $service->resolveEffectiveStock($outlet->id, $sirup, $rows[0]['pi_count']);
        $this->assertEquals(0.0, $effective);
    }
}
