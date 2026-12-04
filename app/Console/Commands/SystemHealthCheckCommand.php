<?php

namespace App\Console\Commands;

use App\Models\Bom;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemHealthCheckCommand extends Command
{
    protected $signature = 'omora:preflight';

    protected $description = 'Pemeriksaan kesiapan environment, database, migrasi, dan data master server uji InvenKopi OMORA.';

    public function handle(): int
    {
        $failed = false;
        $rows = [];

        // 1. PHP Version & Extensions
        $phpOk = version_compare(PHP_VERSION, '8.3.0', '>=');
        $rows[] = ['PHP Version (>= 8.3)', PHP_VERSION, $phpOk ? 'OK' : 'FAIL'];
        if (! $phpOk) {
            $failed = true;
        }

        foreach (['pdo', 'mbstring', 'openssl', 'zip', 'bcmath', 'json'] as $ext) {
            $loaded = extension_loaded($ext);
            $rows[] = ["PHP Ext: {$ext}", $loaded ? 'loaded' : 'missing', $loaded ? 'OK' : 'FAIL'];
            if (! $loaded) {
                $failed = true;
            }
        }

        // 2. App Key & Timezone
        $hasKey = ! empty(config('app.key'));
        $rows[] = ['APP_KEY', $hasKey ? 'configured' : 'empty', $hasKey ? 'OK' : 'FAIL'];
        if (! $hasKey) {
            $failed = true;
        }

        $tz = (string) config('app.timezone');
        $tzOk = $tz === 'Asia/Jakarta';
        $rows[] = ['APP_TIMEZONE', $tz, $tzOk ? 'OK' : 'WARN'];

        // 3. Database Connection & Schema
        try {
            $driver = DB::connection()->getDriverName();
            DB::connection()->getPdo();
            $rows[] = ['Database Connection', $driver, 'OK'];

            $hasCoreTables = Schema::hasTable('m_outlet')
                && Schema::hasTable('m_user')
                && Schema::hasTable('m_item')
                && Schema::hasTable('m_menu')
                && Schema::hasTable('t_bom')
                && Schema::hasTable('t_stock_ledger');
            $rows[] = ['Core Schema Tables', $hasCoreTables ? 'present' : 'missing', $hasCoreTables ? 'OK' : 'FAIL'];

            if ($hasCoreTables) {
                $rows[] = ['Master Outlets', (string) Outlet::count(), 'INFO'];
                $rows[] = ['Master Users', (string) User::count(), 'INFO'];
                $rows[] = ['Master Suppliers', (string) Supplier::count(), 'INFO'];
                $rows[] = ['Master Items (SKU)', (string) Item::count(), 'INFO'];
                $rows[] = ['Master Menus', (string) Menu::count(), 'INFO'];
                $rows[] = ['BOM Recipes', (string) Bom::count(), 'INFO'];
            } else {
                $failed = true;
            }
        } catch (\Throwable $e) {
            $rows[] = ['Database Connection', $e->getMessage(), 'FAIL'];
            $failed = true;
        }

        // 4. Storage write check
        $probePath = storage_path('logs/.preflight_probe');
        $writable = @file_put_contents($probePath, 'ok') !== false;
        if ($writable) {
            @unlink($probePath);
        }
        $rows[] = ['Storage Logs Writable', $writable ? 'writable' : 'not writable', $writable ? 'OK' : 'FAIL'];
        if (! $writable) {
            $failed = true;
        }

        $this->table(['Pemeriksaan', 'Nilai', 'Status'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
