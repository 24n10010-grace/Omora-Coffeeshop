<?php

namespace Tests\Feature\Console;

use App\Models\BeginStock;
use App\Models\Bom;
use App\Models\Item;
use App\Models\LogAktivitas;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentAndMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_omora_import_master_supports_dry_run_and_atomic_csv_migration(): void
    {
        User::factory()->supervisor()->create(['username' => 'supervisor_omora']);

        // Dry run must succeed without mutating database
        $this->artisan('omora:import-master', [
            '--dir'      => 'database/data/templates',
            '--outlet'   => 'OUT001',
            '--periode'  => '2026-12',
            '--user'     => 'supervisor_omora',
            '--dry-run'  => true,
        ])->assertExitCode(0);

        $this->assertEquals(0, Outlet::count());
        $this->assertEquals(0, Item::count());

        // Real import populates all master tables, begin_stock, stock_ledger, and audit log
        $this->artisan('omora:import-master', [
            '--dir'     => 'database/data/templates',
            '--outlet'  => 'OUT001',
            '--periode' => '2026-12',
            '--user'    => 'supervisor_omora',
        ])->assertExitCode(0);

        $this->assertEquals(2, Outlet::count());
        $this->assertEquals(3, Supplier::count());
        $this->assertEquals(10, Item::count());
        $this->assertEquals(7, Menu::count());
        $this->assertEquals(33, Bom::count());
        $this->assertEquals(10, BeginStock::where('periode', '2026-12')->count());
        $this->assertEquals(10, StockLedger::where('jenis_mutasi', 'begin_stock')->count());
        $this->assertDatabaseHas('t_log_aktivitas', [
            'aksi'  => 'IMPORT_MASTER',
            'modul' => 'D2-09',
        ]);
    }

    public function test_omora_import_master_rolls_back_on_invalid_csv_data(): void
    {
        $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'omora_bad_csv_' . uniqid();
        mkdir($tmpDir, 0777, true);

        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'items.csv', implode("\n", [
            'sku,nama_item,tipe_material,satuan_ecer,satuan_utuh,pack_standard,stok_minimum,is_active',
            'DRY001,Kopi House Blend,DRY,G,PAC,1000,2000,1',
        ]));
        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'menus.csv', implode("\n", [
            'kode_menu,nama_menu,kategori,harga,is_active',
            'MNU001,Americano,Kopi,18000,1',
        ]));
        // Invalid unit ML for DRY001 (expected G)
        file_put_contents($tmpDir . DIRECTORY_SEPARATOR . 'bom.csv', implode("\n", [
            'kode_menu,sku,qty_per_porsi,satuan',
            'MNU001,DRY001,18,ML',
        ]));

        try {
            $this->artisan('omora:import-master', [
                '--dir' => $tmpDir,
            ])->assertExitCode(1);

            // Transaction rolled back: no partial item or menu persisted
            $this->assertEquals(0, Item::count());
            $this->assertEquals(0, Menu::count());
        } finally {
            @unlink($tmpDir . DIRECTORY_SEPARATOR . 'items.csv');
            @unlink($tmpDir . DIRECTORY_SEPARATOR . 'menus.csv');
            @unlink($tmpDir . DIRECTORY_SEPARATOR . 'bom.csv');
            @rmdir($tmpDir);
        }
    }

    public function test_omora_preflight_and_gitignore_security_rules_pass(): void
    {
        $this->artisan('omora:preflight')->assertExitCode(0);

        $gitignore = file_get_contents(base_path('.gitignore'));
        $this->assertIsString($gitignore);
        $this->assertStringContainsString('/.env', $gitignore);
        $this->assertStringContainsString('/backups/', $gitignore);
        $this->assertStringContainsString('*.sql.gz', $gitignore);
    }
}
