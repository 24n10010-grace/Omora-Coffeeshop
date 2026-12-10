<?php

namespace App\Console\Commands;

use App\Enums\MaterialType;
use App\Enums\MutationType;
use App\Enums\UnitEcer;
use App\Enums\UnitUtuh;
use App\Models\BeginStock;
use App\Models\Bom;
use App\Models\Item;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ActivityLogService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportOmoraMasterCommand extends Command
{
    protected $signature = 'omora:import-master
        {--dir=database/data/templates : Direktori berisi berkas CSV master data}
        {--outlet=OUT001 : Kode outlet target untuk begin_stock.csv}
        {--periode= : Periode YYYY-MM untuk begin_stock.csv (default: bulan berjalan)}
        {--user=supervisor_omora : Username pencatat migrasi data}
        {--dry-run : Validasi seluruh CSV tanpa menyimpan perubahan ke database}';

    protected $description = 'Impor & migrasi data riil OMORA (outlet, supplier, item, menu, BOM, dan stok awal) dari berkas CSV.';

    public function handle(ActivityLogService $activityLog): int
    {
        $dirInput = (string) $this->option('dir');
        $dir = str_starts_with($dirInput, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $dirInput)
            ? $dirInput
            : base_path($dirInput);

        if (! is_dir($dir)) {
            $this->error("Direktori sumber tidak ditemukan: {$dir}");

            return self::FAILURE;
        }

        $periode = (string) ($this->option('periode') ?: now()->format('Y-m'));
        try {
            $periodeStart = Carbon::createFromFormat('Y-m', $periode)->startOfMonth()->format('Y-m-d');
        } catch (\Throwable) {
            $this->error("Format --periode tidak valid ({$periode}). Gunakan format YYYY-MM.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $outletKode = strtoupper(trim((string) $this->option('outlet')));
        $username = trim((string) $this->option('user'));

        $counts = [
            'outlets'     => 0,
            'suppliers'   => 0,
            'items'       => 0,
            'menus'       => 0,
            'bom'         => 0,
            'begin_stock' => 0,
        ];

        DB::beginTransaction();

        try {
            // 1. Outlets
            foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'outlets.csv') as $rowNo => $row) {
                $kode = strtoupper(trim((string) ($row['kode_outlet'] ?? '')));
                $nama = trim((string) ($row['nama_outlet'] ?? ''));
                if ($kode === '' || $nama === '') {
                    throw new RuntimeException("outlets.csv baris {$rowNo}: kode_outlet dan nama_outlet wajib diisi.");
                }

                Outlet::updateOrCreate(
                    ['kode_outlet' => $kode],
                    [
                        'nama_outlet' => $nama,
                        'alamat'      => ($row['alamat'] ?? '') !== '' ? trim((string) $row['alamat']) : null,
                        'telepon'     => ($row['telepon'] ?? '') !== '' ? trim((string) $row['telepon']) : null,
                        'is_active'   => $this->parseBool($row['is_active'] ?? '1'),
                    ]
                );
                $counts['outlets']++;
            }

            // 2. Suppliers
            foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'suppliers.csv') as $rowNo => $row) {
                $kode = strtoupper(trim((string) ($row['kode_supplier'] ?? '')));
                $nama = trim((string) ($row['nama_supplier'] ?? ''));
                if ($kode === '' || $nama === '') {
                    throw new RuntimeException("suppliers.csv baris {$rowNo}: kode_supplier dan nama_supplier wajib diisi.");
                }

                Supplier::updateOrCreate(
                    ['kode_supplier' => $kode],
                    [
                        'nama_supplier' => $nama,
                        'kontak_person' => ($row['kontak_person'] ?? '') !== '' ? trim((string) $row['kontak_person']) : null,
                        'telepon'       => ($row['telepon'] ?? '') !== '' ? trim((string) $row['telepon']) : null,
                        'alamat'        => ($row['alamat'] ?? '') !== '' ? trim((string) $row['alamat']) : null,
                        'is_active'     => $this->parseBool($row['is_active'] ?? '1'),
                    ]
                );
                $counts['suppliers']++;
            }

            // 3. Items
            foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'items.csv') as $rowNo => $row) {
                $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                $nama = trim((string) ($row['nama_item'] ?? ''));
                $tipe = strtoupper(trim((string) ($row['tipe_material'] ?? '')));
                $satuanEcer = strtoupper(trim((string) ($row['satuan_ecer'] ?? '')));
                $satuanUtuh = strtoupper(trim((string) ($row['satuan_utuh'] ?? '')));
                $packStd = (float) ($row['pack_standard'] ?? 0);
                $stokMin = (float) ($row['stok_minimum'] ?? 0);

                if ($sku === '' || $nama === '') {
                    throw new RuntimeException("items.csv baris {$rowNo}: sku dan nama_item wajib diisi.");
                }
                if (! in_array($tipe, MaterialType::values(), true)) {
                    throw new RuntimeException("items.csv baris {$rowNo}: tipe_material '{$tipe}' tidak valid.");
                }
                if (! in_array($satuanEcer, UnitEcer::values(), true)) {
                    throw new RuntimeException("items.csv baris {$rowNo}: satuan_ecer '{$satuanEcer}' tidak valid.");
                }
                if (! in_array($satuanUtuh, UnitUtuh::values(), true)) {
                    throw new RuntimeException("items.csv baris {$rowNo}: satuan_utuh '{$satuanUtuh}' tidak valid.");
                }
                if ($packStd <= 0 || $stokMin < 0) {
                    throw new RuntimeException("items.csv baris {$rowNo}: pack_standard harus > 0 dan stok_minimum >= 0.");
                }

                Item::updateOrCreate(
                    ['sku' => $sku],
                    [
                        'nama_item'     => $nama,
                        'tipe_material' => $tipe,
                        'satuan_ecer'   => $satuanEcer,
                        'satuan_utuh'   => $satuanUtuh,
                        'pack_standard' => $packStd,
                        'stok_minimum'  => $stokMin,
                        'is_active'     => $this->parseBool($row['is_active'] ?? '1'),
                    ]
                );
                $counts['items']++;
            }

            // 4. Menus
            foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'menus.csv') as $rowNo => $row) {
                $kode = strtoupper(trim((string) ($row['kode_menu'] ?? '')));
                $nama = trim((string) ($row['nama_menu'] ?? ''));
                $harga = (float) ($row['harga'] ?? 0);

                if ($kode === '' || $nama === '' || $harga < 0) {
                    throw new RuntimeException("menus.csv baris {$rowNo}: kode_menu, nama_menu wajib diisi dan harga >= 0.");
                }

                Menu::updateOrCreate(
                    ['kode_menu' => $kode],
                    [
                        'nama_menu' => $nama,
                        'kategori'  => ($row['kategori'] ?? '') !== '' ? trim((string) $row['kategori']) : null,
                        'harga'     => $harga,
                        'is_active' => $this->parseBool($row['is_active'] ?? '1'),
                    ]
                );
                $counts['menus']++;
            }

            // 5. BOM
            foreach ($this->readCsv($dir . DIRECTORY_SEPARATOR . 'bom.csv') as $rowNo => $row) {
                $kodeMenu = strtoupper(trim((string) ($row['kode_menu'] ?? '')));
                $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                $qty = (float) ($row['qty_per_porsi'] ?? 0);
                $satuan = strtoupper(trim((string) ($row['satuan'] ?? '')));

                $menu = Menu::where('kode_menu', $kodeMenu)->first();
                $item = Item::where('sku', $sku)->first();

                if (! $menu || ! $item) {
                    throw new RuntimeException("bom.csv baris {$rowNo}: menu '{$kodeMenu}' atau SKU '{$sku}' tidak ditemukan.");
                }
                if ($qty <= 0) {
                    throw new RuntimeException("bom.csv baris {$rowNo}: qty_per_porsi harus > 0.");
                }
                if ($satuan !== '' && $satuan !== $item->satuan_ecer) {
                    throw new RuntimeException("bom.csv baris {$rowNo}: satuan '{$satuan}' tidak cocok dengan satuan_ecer '{$item->satuan_ecer}' pada {$sku}.");
                }

                Bom::updateOrCreate(
                    ['menu_id' => $menu->id, 'item_id' => $item->id],
                    ['qty_per_porsi' => $qty, 'satuan' => $item->satuan_ecer]
                );
                $counts['bom']++;
            }

            // 6. Begin Stock
            $beginRows = $this->readCsv($dir . DIRECTORY_SEPARATOR . 'begin_stock.csv');
            if ($beginRows !== []) {
                $outlet = Outlet::where('kode_outlet', $outletKode)->first();
                if (! $outlet) {
                    throw new RuntimeException("Outlet '{$outletKode}' tidak ditemukan untuk impor begin_stock.csv.");
                }

                $user = User::where('username', $username)->first()
                    ?? User::whereIn('role', ['owner', 'supervisor'])->orderBy('id')->first();

                if (! $user) {
                    throw new RuntimeException('Pengguna pencatat begin_stock tidak ditemukan. Jalankan MasterDataSeeder atau buat user terlebih dahulu.');
                }

                foreach ($beginRows as $rowNo => $row) {
                    $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                    $qtyEcer = (float) ($row['qty_ecer'] ?? -1);
                    $item = Item::where('sku', $sku)->first();

                    if (! $item) {
                        throw new RuntimeException("begin_stock.csv baris {$rowNo}: SKU '{$sku}' tidak ditemukan.");
                    }
                    if ($qtyEcer < 0) {
                        throw new RuntimeException("begin_stock.csv baris {$rowNo}: qty_ecer tidak boleh negatif.");
                    }

                    $bs = BeginStock::updateOrCreate(
                        [
                            'outlet_id' => $outlet->id,
                            'item_id'   => $item->id,
                            'periode'   => $periode,
                        ],
                        [
                            'qty_ecer' => $qtyEcer,
                            'user_id'  => $user->id,
                        ]
                    );

                    StockLedger::updateOrCreate(
                        [
                            'outlet_id'      => $outlet->id,
                            'item_id'        => $item->id,
                            'referensi_tipe' => 'r_begin_stock',
                            'referensi_id'   => $bs->id,
                        ],
                        [
                            'tanggal'      => $periodeStart,
                            'jenis_mutasi' => MutationType::BeginStock->value,
                            'qty_masuk'    => $qtyEcer,
                            'qty_keluar'   => 0,
                            'saldo_ecer'   => $qtyEcer,
                        ]
                    );

                    $counts['begin_stock']++;
                }
            }

            if ($dryRun) {
                DB::rollBack();
                $this->info('DRY RUN selesai (tidak ada perubahan disimpan ke database).');
            } else {
                $actor = User::where('username', $username)->first();
                $activityLog->record(
                    $actor,
                    'IMPORT_MASTER',
                    'D2-09',
                    sprintf(
                        'Migrasi data master CSV (outlets=%d, suppliers=%d, items=%d, menus=%d, bom=%d, begin_stock=%d).',
                        $counts['outlets'],
                        $counts['suppliers'],
                        $counts['items'],
                        $counts['menus'],
                        $counts['bom'],
                        $counts['begin_stock']
                    )
                );
                DB::commit();
                $this->info('Migrasi data master selesai dan tersimpan.');
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Migrasi dibatalkan: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Entitas', 'Jumlah Baris Diproses'],
            collect($counts)->map(fn ($v, $k) => [$k, $v])->values()->all()
        );

        return self::SUCCESS;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function readCsv(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Tidak dapat membuka berkas CSV: {$path}");
        }

        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);

            return [];
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $headers);
        $rows = [];
        $lineNo = 1;

        while (($data = fgetcsv($handle)) !== false) {
            $lineNo++;
            if ($data === [null] || count(array_filter($data, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $idx => $col) {
                $assoc[$col] = $data[$idx] ?? '';
            }
            $rows[$lineNo] = $assoc;
        }

        fclose($handle);

        return $rows;
    }

    private function parseBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }
}
