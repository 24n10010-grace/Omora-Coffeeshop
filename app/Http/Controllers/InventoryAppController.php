<?php

namespace App\Http\Controllers;

use App\Models\BeginStock;
use App\Models\Bom;
use App\Models\Item;
use App\Models\LogAktivitas;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\Penerimaan;
use App\Models\PenerimaanDetail;
use App\Models\Penjualan;
use App\Models\PenjualanDetail;
use App\Models\StockLedger;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\TransferDetail;
use App\Models\User;
use App\Models\Waste;
use App\Services\AuditService;
use App\Services\Inventory\VarianceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryAppController extends Controller
{
    public function __construct(private VarianceService $varianceService) {}

    /**
     * Daftar modul yang boleh diakses oleh masing-masing peran (sesuai sheet Modul SI).
     */
    private function allowedSectionsForRole(string $role): array
    {
        return match ($role) {
            'owner', 'supervisor' => [
                'dashboard',
                'penjualan',
                'penerimaan',
                'transfer',
                'waste',
                'stock-opname',
                'variance',
                'rekomendasi-order',
                'items',
                'menus-bom',
                'suppliers-outlets',
                'users',
            ],
            default => [ // staff / barista
                'dashboard',
                'penjualan',
                'penerimaan',
                'transfer',
                'waste',
                'stock-opname',
                'items',
                'menus-bom',
                'suppliers-outlets',
            ],
        };
    }

    /**
     * Render main single-page workspace shell for all authenticated app URLs.
     */
    public function index(Request $request, ?string $section = null): View|\Illuminate\Http\RedirectResponse
    {
        $user = Auth::user()->load('outlet');
        $allowedSections = $this->allowedSectionsForRole($user->role);
        $defaultSection = $allowedSections[0];

        if ($section !== null && ! in_array($section, $allowedSections, true)) {
            return redirect()->route('app.section', ['section' => $defaultSection]);
        }

        $initialSection = ($section !== null && in_array($section, $allowedSections, true))
            ? $section
            : $defaultSection;

        $defaultOutletId = $user->outlet_id ?: (Outlet::where('is_active', true)->value('id') ?? 1);
        $defaultPeriode = now()->format('Y-m');
        $bootstrap = $this->buildStatePayload($defaultOutletId, $defaultPeriode, 7, 7);

        return view('app', [
            'initialSection'  => $initialSection,
            'allowedSections' => $allowedSections,
            'bootstrapData'   => $bootstrap,
        ]);
    }

    /**
     * Fetch live workspace state (filtered by outlet, period days, target stock days).
     */
    public function state(Request $request): JsonResponse
    {
        $outletId = (int) $request->input('outlet_id', Auth::user()->outlet_id ?: 1);
        $periode = (string) $request->input('periode', now()->format('Y-m'));
        $hariPeriode = max(1, min(365, (int) $request->input('hari_periode', 7)));
        $targetHari = max(1, min(60, (int) $request->input('target_hari', 7)));

        return response()->json([
            'success' => true,
            'data'    => $this->buildStatePayload($outletId, $periode, $hariPeriode, $targetHari),
        ]);
    }

    private function buildStatePayload(int $outletId, string $periode, int $hariPeriode, int $targetHari): array
    {
        $user = Auth::user()->load('outlet');
        $varianceRows = $this->varianceService->hitungVariance($outletId, $periode, $hariPeriode, null, null, $targetHari);
        $bomData = $this->varianceService->getBomUsageBreakdown($outletId);
        $dashboard = $this->varianceService->getDashboardSummary($outletId, $periode, $hariPeriode, $targetHari);

        $outlets = Outlet::orderBy('kode_outlet')->get();
        $suppliers = Supplier::orderBy('kode_supplier')->get();

        $varianceByItemId = collect($varianceRows)->keyBy('item_id');

        $items = Item::orderBy('sku')->get()->map(function (Item $item) use ($varianceByItemId) {
            $v = $varianceByItemId->get($item->id);
            $stokSaatIni = $v ? ($v['has_pi'] ? $v['pi_count'] : $v['std_end_stock']) : 0;

            return [
                'id'            => $item->id,
                'sku'           => $item->sku,
                'nama_item'     => $item->nama_item,
                'tipe_material' => $item->tipe_material,
                'satuan_ecer'   => $item->satuan_ecer,
                'satuan_utuh'   => $item->satuan_utuh,
                'pack_standard' => (float) $item->pack_standard,
                'stok_minimum'  => (float) $item->stok_minimum,
                'is_active'     => (bool) $item->is_active,
                'stok_aktual'   => $stokSaatIni,
                'status_stok'   => $v['status_stok'] ?? 'Aman',
                'doi_hari'      => $v['doi_hari'] ?? null,
            ];
        })->values()->all();

        $penjualans = Penjualan::with(['outlet', 'user', 'details.menu'])
            ->where('outlet_id', $outletId)
            ->latest('tanggal')
            ->latest('id')
            ->take(40)
            ->get()
            ->map(fn (Penjualan $p) => [
                'id'          => $p->id,
                'no_dokumen'  => $p->no_dokumen,
                'tanggal'     => $p->tanggal?->format('Y-m-d'),
                'tanggal_fmt' => $p->tanggal?->format('d M Y'),
                'outlet'      => $p->outlet?->nama_outlet,
                'user'        => $p->user?->nama_lengkap,
                'shift'       => $p->shift,
                'catatan'     => $p->catatan,
                'status'      => $p->status,
                'total_porsi' => round((float) $p->details->sum('qty'), 2),
                'total_nilai' => round((float) $p->details->sum(fn ($d) => (float) $d->qty * (float) $d->harga_satuan), 2),
                'details'     => $p->details->map(fn ($d) => [
                    'kode_menu'    => $d->menu?->kode_menu,
                    'nama_menu'    => $d->menu?->nama_menu,
                    'qty'          => (float) $d->qty,
                    'harga_satuan' => (float) $d->harga_satuan,
                ])->values()->all(),
            ])->values()->all();

        $penerimaans = Penerimaan::with(['outlet', 'supplier', 'user', 'details.item'])
            ->where('outlet_id', $outletId)
            ->latest('tanggal')
            ->latest('id')
            ->take(40)
            ->get()
            ->map(fn (Penerimaan $p) => [
                'id'          => $p->id,
                'no_dokumen'  => $p->no_dokumen,
                'tanggal'     => $p->tanggal?->format('Y-m-d'),
                'tanggal_fmt' => $p->tanggal?->format('d M Y'),
                'outlet'      => $p->outlet?->nama_outlet,
                'supplier'    => $p->supplier?->nama_supplier,
                'user'        => $p->user?->nama_lengkap,
                'catatan'     => $p->catatan,
                'status'      => $p->status,
                'jumlah_sku'  => $p->details->count(),
                'details'     => $p->details->map(fn ($d) => [
                    'sku'         => $d->item?->sku,
                    'nama_item'   => $d->item?->nama_item,
                    'qty_utuh'    => (float) $d->qty_utuh,
                    'satuan_utuh' => $d->item?->satuan_utuh,
                    'qty_ecer'    => (float) $d->qty_ecer,
                    'total_ecer'  => (float) $d->total_ecer,
                    'satuan_ecer' => $d->item?->satuan_ecer,
                ])->values()->all(),
            ])->values()->all();

        $transfers = Transfer::with(['outletAsal', 'outletTujuan', 'user', 'details.item'])
            ->where(function ($q) use ($outletId) {
                $q->where('outlet_asal_id', $outletId)->orWhere('outlet_tujuan_id', $outletId);
            })
            ->latest('tanggal')
            ->latest('id')
            ->take(40)
            ->get()
            ->map(fn (Transfer $t) => [
                'id'             => $t->id,
                'no_dokumen'     => $t->no_dokumen,
                'tanggal'        => $t->tanggal?->format('Y-m-d'),
                'tanggal_fmt'    => $t->tanggal?->format('d M Y'),
                'arah'           => $t->outlet_tujuan_id === $outletId ? 'Trf. In' : 'Trf. Out',
                'outlet_asal'    => $t->outletAsal?->nama_outlet,
                'outlet_tujuan'  => $t->outletTujuan?->nama_outlet,
                'user'           => $t->user?->nama_lengkap,
                'catatan'        => $t->catatan,
                'status'         => $t->status,
                'details'        => $t->details->map(fn ($d) => [
                    'sku'         => $d->item?->sku,
                    'nama_item'   => $d->item?->nama_item,
                    'qty_ecer'    => (float) $d->qty_ecer,
                    'satuan_ecer' => $d->item?->satuan_ecer,
                ])->values()->all(),
            ])->values()->all();

        $wastes = Waste::with(['outlet', 'item', 'user'])
            ->where('outlet_id', $outletId)
            ->latest('tanggal')
            ->latest('id')
            ->take(50)
            ->get()
            ->map(fn (Waste $w) => [
                'id'          => $w->id,
                'no_dokumen'  => $w->no_dokumen,
                'tanggal'     => $w->tanggal?->format('Y-m-d'),
                'tanggal_fmt' => $w->tanggal?->format('d M Y'),
                'sku'         => $w->item?->sku,
                'nama_item'   => $w->item?->nama_item,
                'qty_ecer'    => (float) $w->qty_ecer,
                'satuan_ecer' => $w->item?->satuan_ecer,
                'alasan'      => $w->alasan,
                'catatan'     => $w->catatan,
                'user'        => $w->user?->nama_lengkap,
            ])->values()->all();

        $opnames = StockOpname::with(['outlet', 'user', 'details.item'])
            ->where('outlet_id', $outletId)
            ->latest('tanggal')
            ->latest('id')
            ->take(25)
            ->get()
            ->map(fn (StockOpname $so) => [
                'id'          => $so->id,
                'no_dokumen'  => $so->no_dokumen,
                'tanggal'     => $so->tanggal?->format('Y-m-d'),
                'tanggal_fmt' => $so->tanggal?->format('d M Y'),
                'outlet'      => $so->outlet?->nama_outlet,
                'user'        => $so->user?->nama_lengkap,
                'status'      => $so->status,
                'catatan'     => $so->catatan,
                'jumlah_sku'  => $so->details->count(),
                'details'     => $so->details->map(fn ($d) => [
                    'item_id'     => $d->item_id,
                    'sku'         => $d->item?->sku,
                    'nama_item'   => $d->item?->nama_item,
                    'sisa_utuh'   => (float) $d->sisa_utuh,
                    'satuan_utuh' => $d->item?->satuan_utuh,
                    'sisa_ecer'   => (float) $d->sisa_ecer,
                    'total_ecer'  => (float) $d->total_ecer,
                    'satuan_ecer' => $d->item?->satuan_ecer,
                ])->values()->all(),
            ])->values()->all();

        $users = User::with('outlet')->orderBy('id')->get()->map(fn (User $u) => [
            'id'           => $u->id,
            'username'     => $u->username,
            'email'        => $u->email,
            'nama_lengkap' => $u->nama_lengkap,
            'role'         => $u->role,
            'outlet_id'    => $u->outlet_id,
            'outlet_nama'  => $u->outlet?->nama_outlet ?? 'Semua Outlet',
            'is_active'    => (bool) $u->is_active,
        ])->values()->all();

        $logs = LogAktivitas::with('user')->latest('id')->take(50)->get()->map(fn (LogAktivitas $l) => [
            'id'         => $l->id,
            'user'       => $l->user?->nama_lengkap ?? 'Sistem',
            'role'       => $l->user?->role ?? 'system',
            'aksi'       => $l->aksi,
            'modul'      => $l->modul,
            'keterangan' => $l->keterangan,
            'ip_address' => $l->ip_address,
            'created_at' => $l->created_at?->format('d M Y, H:i:s') ?? '-',
        ])->values()->all();

        $role = $user->role;

        return [
            'user' => [
                'id'           => $user->id,
                'username'     => $user->username,
                'nama_lengkap' => $user->nama_lengkap,
                'email'        => $user->email,
                'role'         => $role,
                'role_label'   => match ($role) {
                    'owner'      => 'Owner',
                    'supervisor' => 'Supervisor',
                    default      => 'Staf / Barista',
                },
                'outlet_id'    => $user->outlet_id,
                'outlet_nama'  => $user->outlet?->nama_outlet ?? 'Semua Outlet',
            ],
            'allowed_sections' => $this->allowedSectionsForRole($role),
            'permissions' => [
                'manage_users'        => $role === 'supervisor',
                'manage_master'       => $role === 'supervisor',
                'input_transactions'  => in_array($role, ['supervisor', 'staff'], true),
                'input_opname'        => in_array($role, ['supervisor', 'staff'], true),
                'approve_opname'      => $role === 'supervisor',
                'view_audit_logs'     => in_array($role, ['owner', 'supervisor'], true),
            ],
            'filters' => [
                'outlet_id'    => $outletId,
                'periode'      => $periode,
                'hari_periode' => $hariPeriode,
                'target_hari'  => $targetHari,
            ],
            'dashboard'  => $dashboard,
            'variance'   => $varianceRows,
            'bom'        => $bomData,
            'items'      => $items,
            'outlets'    => $outlets,
            'suppliers'  => $suppliers,
            'penjualan'  => $penjualans,
            'penerimaan' => $penerimaans,
            'transfer'   => $transfers,
            'waste'      => $wastes,
            'opnames'    => $opnames,
            'users'      => $users,
            'logs'       => $logs,
        ];
    }

    private function authorizeRoles(array $roles): ?JsonResponse
    {
        if (! in_array(Auth::user()->role, $roles, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Peran Anda tidak memiliki izin untuk tindakan ini.',
            ], 403);
        }

        return null;
    }

    // =========================================================================
    // M01: MANAJEMEN PENGGUNA (OWNER ONLY)
    // =========================================================================

    public function storeUser(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'username'     => ['required', 'string', 'max:50', 'alpha_dash', 'unique:m_user,username'],
            'email'        => ['required', 'email', 'max:150', 'unique:m_user,email'],
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'role'         => ['required', Rule::in(['owner', 'supervisor', 'staff'])],
            'outlet_id'    => ['nullable', 'exists:m_outlet,id'],
            'password'     => ['required', 'string', 'min:6'],
        ]);

        $user = User::create([
            'username'     => $validated['username'],
            'email'        => $validated['email'],
            'nama_lengkap' => $validated['nama_lengkap'],
            'role'         => $validated['role'],
            'outlet_id'    => $validated['role'] === 'owner' ? null : ($validated['outlet_id'] ?? 1),
            'password'     => Hash::make($validated['password']),
            'is_active'    => true,
        ]);

        AuditService::log(Auth::id(), 'CREATE', 'M01 Pengguna', 'Menambahkan akun ' . $user->username . ' (' . $user->role . ').');

        return response()->json(['success' => true, 'message' => 'Akun pengguna berhasil ditambahkan.', 'data' => $user], 201);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'email'        => ['required', 'email', 'max:150', Rule::unique('m_user', 'email')->ignore($user->id)],
            'role'         => ['required', Rule::in(['owner', 'supervisor', 'staff'])],
            'outlet_id'    => ['nullable', 'exists:m_outlet,id'],
            'password'     => ['nullable', 'string', 'min:6'],
            'is_active'    => ['sometimes', 'boolean'],
        ]);

        $payload = [
            'nama_lengkap' => $validated['nama_lengkap'],
            'email'        => $validated['email'],
            'role'         => $validated['role'],
            'outlet_id'    => $validated['role'] === 'owner' ? null : ($validated['outlet_id'] ?? $user->outlet_id),
        ];

        if (! empty($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }
        if (array_key_exists('is_active', $validated) && $user->id !== Auth::id()) {
            $payload['is_active'] = (bool) $validated['is_active'];
        }

        $user->update($payload);
        AuditService::log(Auth::id(), 'UPDATE', 'M01 Pengguna', 'Memperbarui akun ' . $user->username . '.');

        return response()->json(['success' => true, 'message' => 'Data pengguna berhasil diperbarui.']);
    }

    public function toggleUser(User $user): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        if ($user->id === Auth::id()) {
            return response()->json(['success' => false, 'message' => 'Anda tidak dapat menonaktifkan akun sendiri.'], 422);
        }

        $user->update(['is_active' => ! $user->is_active]);
        $statusText = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        AuditService::log(Auth::id(), 'TOGGLE', 'M01 Pengguna', 'Akun ' . $user->username . ' ' . $statusText . '.');

        return response()->json(['success' => true, 'message' => 'Akun ' . $user->username . ' berhasil ' . $statusText . '.']);
    }

    // =========================================================================
    // M02: MASTER ITEM / MATERIAL (SUPERVISOR)
    // =========================================================================

    public function storeItem(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'sku'           => ['required', 'string', 'max:30', 'unique:m_item,sku'],
            'nama_item'     => ['required', 'string', 'max:150'],
            'tipe_material' => ['required', Rule::in(['DRY', 'FRS', 'FRZ', 'PKG'])],
            'satuan_ecer'   => ['required', Rule::in(['G', 'ML', 'PC'])],
            'satuan_utuh'   => ['required', Rule::in(['POC', 'PAC', 'BOX', 'CAR'])],
            'pack_standard' => ['required', 'numeric', 'gt:0'],
            'stok_minimum'  => ['required', 'numeric', 'min:0'],
            'begin_stock'   => ['nullable', 'numeric', 'min:0'],
            'outlet_id'     => ['nullable', 'exists:m_outlet,id'],
        ]);

        $item = DB::transaction(function () use ($validated) {
            $item = Item::create([
                'sku'           => strtoupper(trim($validated['sku'])),
                'nama_item'     => $validated['nama_item'],
                'tipe_material' => $validated['tipe_material'],
                'satuan_ecer'   => $validated['satuan_ecer'],
                'satuan_utuh'   => $validated['satuan_utuh'],
                'pack_standard' => $validated['pack_standard'],
                'stok_minimum'  => $validated['stok_minimum'],
                'is_active'     => true,
            ]);

            if (! empty($validated['begin_stock']) && (float) $validated['begin_stock'] > 0) {
                $outletId = (int) ($validated['outlet_id'] ?? Auth::user()->outlet_id ?? 1);
                $bs = BeginStock::updateOrCreate(
                    ['outlet_id' => $outletId, 'item_id' => $item->id, 'periode' => now()->format('Y-m')],
                    ['qty_ecer' => $validated['begin_stock'], 'user_id' => Auth::id()]
                );

                StockLedger::create([
                    'outlet_id'      => $outletId,
                    'item_id'        => $item->id,
                    'tanggal'        => now()->toDateString(),
                    'jenis_mutasi'   => 'begin_stock',
                    'referensi_tipe' => 'r_begin_stock',
                    'referensi_id'   => $bs->id,
                    'qty_masuk'      => $validated['begin_stock'],
                    'qty_keluar'     => 0,
                    'saldo_ecer'     => $validated['begin_stock'],
                ]);
            }

            return $item;
        });

        AuditService::log(Auth::id(), 'CREATE', 'M02 Master Bahan', 'Menambahkan material ' . $item->sku . ' - ' . $item->nama_item . '.');

        return response()->json(['success' => true, 'message' => 'Material ' . $item->sku . ' berhasil ditambahkan.', 'data' => $item], 201);
    }

    public function updateItem(Request $request, Item $item): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'sku'           => ['required', 'string', 'max:30', Rule::unique('m_item', 'sku')->ignore($item->id)],
            'nama_item'     => ['required', 'string', 'max:150'],
            'tipe_material' => ['required', Rule::in(['DRY', 'FRS', 'FRZ', 'PKG'])],
            'satuan_ecer'   => ['required', Rule::in(['G', 'ML', 'PC'])],
            'satuan_utuh'   => ['required', Rule::in(['POC', 'PAC', 'BOX', 'CAR'])],
            'pack_standard' => ['required', 'numeric', 'gt:0'],
            'stok_minimum'  => ['required', 'numeric', 'min:0'],
            'is_active'     => ['sometimes', 'boolean'],
        ]);

        $item->update([
            'sku'           => strtoupper(trim($validated['sku'])),
            'nama_item'     => $validated['nama_item'],
            'tipe_material' => $validated['tipe_material'],
            'satuan_ecer'   => $validated['satuan_ecer'],
            'satuan_utuh'   => $validated['satuan_utuh'],
            'pack_standard' => $validated['pack_standard'],
            'stok_minimum'  => $validated['stok_minimum'],
            'is_active'     => $validated['is_active'] ?? $item->is_active,
        ]);

        AuditService::log(Auth::id(), 'UPDATE', 'M02 Master Bahan', 'Memperbarui material ' . $item->sku . ' - ' . $item->nama_item . '.');

        return response()->json(['success' => true, 'message' => 'Data material ' . $item->sku . ' berhasil diperbarui.']);
    }

    // =========================================================================
    // M03: MASTER MENU & RESEP (BOM) (SUPERVISOR)
    // =========================================================================

    public function storeMenu(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'kode_menu'               => ['required', 'string', 'max:30', 'unique:m_menu,kode_menu'],
            'nama_menu'               => ['required', 'string', 'max:150'],
            'kategori'                => ['required', 'string', 'max:50'],
            'harga'                   => ['required', 'numeric', 'min:0'],
            'resep'                   => ['required', 'array', 'min:1'],
            'resep.*.item_id'         => ['required', 'exists:m_item,id'],
            'resep.*.qty_per_porsi'   => ['required', 'numeric', 'gt:0'],
        ]);

        $menu = DB::transaction(function () use ($validated) {
            $menu = Menu::create([
                'kode_menu' => strtoupper(trim($validated['kode_menu'])),
                'nama_menu' => $validated['nama_menu'],
                'kategori'  => $validated['kategori'],
                'harga'     => $validated['harga'],
                'is_active' => true,
            ]);

            foreach ($validated['resep'] as $row) {
                $item = Item::findOrFail($row['item_id']);
                Bom::updateOrCreate(
                    ['menu_id' => $menu->id, 'item_id' => $item->id],
                    ['qty_per_porsi' => $row['qty_per_porsi'], 'satuan' => $item->satuan_ecer]
                );
            }

            return $menu;
        });

        AuditService::log(Auth::id(), 'CREATE', 'M03 Menu & BOM', 'Menambahkan menu ' . $menu->kode_menu . ' - ' . $menu->nama_menu . ' beserta resep BOM.');

        return response()->json(['success' => true, 'message' => 'Menu ' . $menu->nama_menu . ' dan resep BOM berhasil disimpan.'], 201);
    }

    public function updateMenuBom(Request $request, Menu $menu): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'nama_menu'             => ['required', 'string', 'max:150'],
            'kategori'              => ['required', 'string', 'max:50'],
            'harga'                 => ['required', 'numeric', 'min:0'],
            'resep'                 => ['required', 'array', 'min:1'],
            'resep.*.item_id'       => ['required', 'exists:m_item,id'],
            'resep.*.qty_per_porsi' => ['required', 'numeric', 'gt:0'],
        ]);

        DB::transaction(function () use ($menu, $validated) {
            $menu->update([
                'nama_menu' => $validated['nama_menu'],
                'kategori'  => $validated['kategori'],
                'harga'     => $validated['harga'],
            ]);

            $keepIds = [];
            foreach ($validated['resep'] as $row) {
                $item = Item::findOrFail($row['item_id']);
                $keepIds[] = $item->id;
                Bom::updateOrCreate(
                    ['menu_id' => $menu->id, 'item_id' => $item->id],
                    ['qty_per_porsi' => $row['qty_per_porsi'], 'satuan' => $item->satuan_ecer]
                );
            }

            Bom::where('menu_id', $menu->id)->whereNotIn('item_id', $keepIds)->delete();
        });

        AuditService::log(Auth::id(), 'UPDATE', 'M03 Menu & BOM', 'Memperbarui resep BOM untuk menu ' . $menu->kode_menu . ' - ' . $menu->nama_menu . '.');

        return response()->json(['success' => true, 'message' => 'Resep BOM untuk ' . $menu->nama_menu . ' berhasil diperbarui.']);
    }

    // =========================================================================
    // M04: MASTER SUPPLIER & OUTLET (SUPERVISOR)
    // =========================================================================

    public function storeSupplier(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'kode_supplier' => ['required', 'string', 'max:20', 'unique:m_supplier,kode_supplier'],
            'nama_supplier' => ['required', 'string', 'max:150'],
            'kontak_person' => ['nullable', 'string', 'max:100'],
            'telepon'       => ['nullable', 'string', 'max:20'],
            'alamat'        => ['nullable', 'string'],
        ]);

        $supplier = Supplier::create(array_merge($validated, [
            'kode_supplier' => strtoupper(trim($validated['kode_supplier'])),
            'is_active'     => true,
        ]));

        AuditService::log(Auth::id(), 'CREATE', 'M04 Supplier & Outlet', 'Menambahkan supplier ' . $supplier->kode_supplier . ' - ' . $supplier->nama_supplier . '.');

        return response()->json(['success' => true, 'message' => 'Supplier berhasil ditambahkan.'], 201);
    }

    public function updateSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'nama_supplier' => ['required', 'string', 'max:150'],
            'kontak_person' => ['nullable', 'string', 'max:100'],
            'telepon'       => ['nullable', 'string', 'max:20'],
            'alamat'        => ['nullable', 'string'],
            'is_active'     => ['sometimes', 'boolean'],
        ]);

        $supplier->update($validated);
        AuditService::log(Auth::id(), 'UPDATE', 'M04 Supplier & Outlet', 'Memperbarui supplier ' . $supplier->kode_supplier . '.');

        return response()->json(['success' => true, 'message' => 'Data supplier berhasil diperbarui.']);
    }

    public function storeOutlet(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'kode_outlet' => ['required', 'string', 'max:20', 'unique:m_outlet,kode_outlet'],
            'nama_outlet' => ['required', 'string', 'max:100'],
            'telepon'     => ['nullable', 'string', 'max:20'],
            'alamat'      => ['nullable', 'string'],
        ]);

        $outlet = Outlet::create(array_merge($validated, [
            'kode_outlet' => strtoupper(trim($validated['kode_outlet'])),
            'is_active'   => true,
        ]));

        AuditService::log(Auth::id(), 'CREATE', 'M04 Supplier & Outlet', 'Menambahkan outlet ' . $outlet->kode_outlet . ' - ' . $outlet->nama_outlet . '.');

        return response()->json(['success' => true, 'message' => 'Outlet berhasil ditambahkan.'], 201);
    }

    public function updateOutlet(Request $request, Outlet $outlet): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        $validated = $request->validate([
            'nama_outlet' => ['required', 'string', 'max:100'],
            'telepon'     => ['nullable', 'string', 'max:20'],
            'alamat'      => ['nullable', 'string'],
            'is_active'   => ['sometimes', 'boolean'],
        ]);

        $outlet->update($validated);
        AuditService::log(Auth::id(), 'UPDATE', 'M04 Supplier & Outlet', 'Memperbarui outlet ' . $outlet->kode_outlet . '.');

        return response()->json(['success' => true, 'message' => 'Data outlet berhasil diperbarui.']);
    }

    // =========================================================================
    // M05: PENJUALAN & USAGE (SUPERVISOR & STAFF)
    // =========================================================================

    public function storePenjualan(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor', 'staff'])) {
            return $denied;
        }

        $validated = $request->validate([
            'tanggal'         => ['required', 'date'],
            'outlet_id'       => ['required', 'exists:m_outlet,id'],
            'shift'           => ['required', Rule::in(['pagi', 'siang', 'malam'])],
            'catatan'         => ['nullable', 'string'],
            'items'           => ['required', 'array', 'min:1'],
            'items.*.menu_id' => ['required', 'exists:m_menu,id'],
            'items.*.qty'     => ['required', 'numeric', 'gt:0'],
        ]);

        $doc = DB::transaction(function () use ($validated) {
            $noDok = 'SAL-' . date('Ymd') . '-' . str_pad((string) (Penjualan::count() + 1), 3, '0', STR_PAD_LEFT);

            $penjualan = Penjualan::create([
                'no_dokumen' => $noDok,
                'tanggal'    => $validated['tanggal'],
                'outlet_id'  => $validated['outlet_id'],
                'user_id'    => Auth::id(),
                'shift'      => $validated['shift'],
                'catatan'    => $validated['catatan'] ?? null,
                'status'     => 'posted',
            ]);

            foreach ($validated['items'] as $line) {
                $menu = Menu::with('boms')->findOrFail($line['menu_id']);
                PenjualanDetail::create([
                    'penjualan_id' => $penjualan->id,
                    'menu_id'      => $menu->id,
                    'qty'          => $line['qty'],
                    'harga_satuan' => $menu->harga,
                ]);

                // Catat pengurangan usage otomatis ke kartu stok (t_stock_ledger)
                foreach ($menu->boms as $bom) {
                    $usageQty = (float) $line['qty'] * (float) $bom->qty_per_porsi;
                    $lastSaldo = (float) (StockLedger::where('outlet_id', $validated['outlet_id'])
                        ->where('item_id', $bom->item_id)
                        ->latest('id')
                        ->value('saldo_ecer') ?? 0);

                    StockLedger::create([
                        'outlet_id'      => $validated['outlet_id'],
                        'item_id'        => $bom->item_id,
                        'tanggal'        => $validated['tanggal'],
                        'jenis_mutasi'   => 'usage',
                        'referensi_tipe' => 't_penjualan',
                        'referensi_id'   => $penjualan->id,
                        'qty_masuk'      => 0,
                        'qty_keluar'     => $usageQty,
                        'saldo_ecer'     => max(0, $lastSaldo - $usageQty),
                    ]);
                }
            }

            return $penjualan;
        });

        AuditService::log(Auth::id(), 'CREATE', 'M05 Penjualan & Usage', 'Mencatat penjualan ' . $doc->no_dokumen . ' (' . count($validated['items']) . ' menu) dan menghitung BOM usage.');

        return response()->json(['success' => true, 'message' => 'Penjualan ' . $doc->no_dokumen . ' berhasil dicatat dan usage bahan diperbarui.'], 201);
    }

    // =========================================================================
    // M06: PENERIMAAN BARANG (RECEIVE) (SUPERVISOR & STAFF)
    // =========================================================================

    public function storePenerimaan(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor', 'staff'])) {
            return $denied;
        }

        $validated = $request->validate([
            'tanggal'          => ['required', 'date'],
            'no_dokumen'       => ['nullable', 'string', 'max:30', 'unique:t_penerimaan,no_dokumen'],
            'outlet_id'        => ['required', 'exists:m_outlet,id'],
            'supplier_id'      => ['required', 'exists:m_supplier,id'],
            'catatan'          => ['nullable', 'string'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.item_id'  => ['required', 'exists:m_item,id'],
            'items.*.qty_utuh' => ['required', 'numeric', 'min:0'],
            'items.*.qty_ecer' => ['required', 'numeric', 'min:0'],
        ]);

        $doc = DB::transaction(function () use ($validated) {
            $noDok = ! empty($validated['no_dokumen'])
                ? strtoupper(trim($validated['no_dokumen']))
                : 'RCV-' . date('Ymd') . '-' . str_pad((string) (Penerimaan::count() + 1), 3, '0', STR_PAD_LEFT);

            $penerimaan = Penerimaan::create([
                'no_dokumen'  => $noDok,
                'tanggal'     => $validated['tanggal'],
                'outlet_id'   => $validated['outlet_id'],
                'supplier_id' => $validated['supplier_id'],
                'user_id'     => Auth::id(),
                'catatan'     => $validated['catatan'] ?? null,
                'status'      => 'posted',
            ]);

            foreach ($validated['items'] as $line) {
                $item = Item::findOrFail($line['item_id']);
                $totalEcer = ((float) $line['qty_utuh'] * (float) $item->pack_standard) + (float) $line['qty_ecer'];
                if ($totalEcer <= 0) {
                    continue;
                }

                PenerimaanDetail::create([
                    'penerimaan_id' => $penerimaan->id,
                    'item_id'       => $item->id,
                    'qty_utuh'      => $line['qty_utuh'],
                    'qty_ecer'      => $line['qty_ecer'],
                    'total_ecer'    => $totalEcer,
                ]);

                $lastSaldo = (float) (StockLedger::where('outlet_id', $validated['outlet_id'])
                    ->where('item_id', $item->id)
                    ->latest('id')
                    ->value('saldo_ecer') ?? 0);

                StockLedger::create([
                    'outlet_id'      => $validated['outlet_id'],
                    'item_id'        => $item->id,
                    'tanggal'        => $validated['tanggal'],
                    'jenis_mutasi'   => 'receive',
                    'referensi_tipe' => 't_penerimaan',
                    'referensi_id'   => $penerimaan->id,
                    'qty_masuk'      => $totalEcer,
                    'qty_keluar'     => 0,
                    'saldo_ecer'     => $lastSaldo + $totalEcer,
                ]);
            }

            return $penerimaan;
        });

        AuditService::log(Auth::id(), 'CREATE', 'M06 Penerimaan', 'Mencatat penerimaan barang ' . $doc->no_dokumen . '.');

        return response()->json(['success' => true, 'message' => 'Penerimaan ' . $doc->no_dokumen . ' berhasil disimpan dan stok bertambah.'], 201);
    }

    // =========================================================================
    // M07: TRANSFER STOK (SUPERVISOR & STAFF)
    // =========================================================================

    public function storeTransfer(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor', 'staff'])) {
            return $denied;
        }

        $validated = $request->validate([
            'tanggal'          => ['required', 'date'],
            'outlet_asal_id'   => ['required', 'exists:m_outlet,id'],
            'outlet_tujuan_id' => ['required', 'exists:m_outlet,id', 'different:outlet_asal_id'],
            'catatan'          => ['nullable', 'string'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.item_id'  => ['required', 'exists:m_item,id'],
            'items.*.qty_ecer' => ['required', 'numeric', 'gt:0'],
        ], [
            'outlet_tujuan_id.different' => 'Outlet tujuan tidak boleh sama dengan outlet asal.',
        ]);

        $doc = DB::transaction(function () use ($validated) {
            $noDok = 'TRF-' . date('Ymd') . '-' . str_pad((string) (Transfer::count() + 1), 3, '0', STR_PAD_LEFT);

            $transfer = Transfer::create([
                'no_dokumen'       => $noDok,
                'tanggal'          => $validated['tanggal'],
                'outlet_asal_id'   => $validated['outlet_asal_id'],
                'outlet_tujuan_id' => $validated['outlet_tujuan_id'],
                'user_id'          => Auth::id(),
                'catatan'          => $validated['catatan'] ?? null,
                'status'           => 'posted',
            ]);

            foreach ($validated['items'] as $line) {
                TransferDetail::create([
                    'transfer_id' => $transfer->id,
                    'item_id'     => $line['item_id'],
                    'qty_ecer'    => $line['qty_ecer'],
                ]);

                $saldoAsal = (float) (StockLedger::where('outlet_id', $validated['outlet_asal_id'])
                    ->where('item_id', $line['item_id'])
                    ->latest('id')
                    ->value('saldo_ecer') ?? 0);

                StockLedger::create([
                    'outlet_id'      => $validated['outlet_asal_id'],
                    'item_id'        => $line['item_id'],
                    'tanggal'        => $validated['tanggal'],
                    'jenis_mutasi'   => 'trf_out',
                    'referensi_tipe' => 't_transfer',
                    'referensi_id'   => $transfer->id,
                    'qty_masuk'      => 0,
                    'qty_keluar'     => $line['qty_ecer'],
                    'saldo_ecer'     => max(0, $saldoAsal - (float) $line['qty_ecer']),
                ]);

                $saldoTujuan = (float) (StockLedger::where('outlet_id', $validated['outlet_tujuan_id'])
                    ->where('item_id', $line['item_id'])
                    ->latest('id')
                    ->value('saldo_ecer') ?? 0);

                StockLedger::create([
                    'outlet_id'      => $validated['outlet_tujuan_id'],
                    'item_id'        => $line['item_id'],
                    'tanggal'        => $validated['tanggal'],
                    'jenis_mutasi'   => 'trf_in',
                    'referensi_tipe' => 't_transfer',
                    'referensi_id'   => $transfer->id,
                    'qty_masuk'      => $line['qty_ecer'],
                    'qty_keluar'     => 0,
                    'saldo_ecer'     => $saldoTujuan + (float) $line['qty_ecer'],
                ]);
            }

            return $transfer;
        });

        AuditService::log(Auth::id(), 'CREATE', 'M07 Transfer Stok', 'Mencatat transfer stok ' . $doc->no_dokumen . '.');

        return response()->json(['success' => true, 'message' => 'Transfer stok ' . $doc->no_dokumen . ' berhasil diposting.'], 201);
    }

    // =========================================================================
    // M08: WASTE & SPOILAGE (SUPERVISOR & STAFF)
    // =========================================================================

    public function storeWaste(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor', 'staff'])) {
            return $denied;
        }

        $validated = $request->validate([
            'tanggal'   => ['required', 'date'],
            'outlet_id' => ['required', 'exists:m_outlet,id'],
            'item_id'   => ['required', 'exists:m_item,id'],
            'qty_ecer'  => ['required', 'numeric', 'gt:0'],
            'alasan'    => ['required', 'string', 'max:100'],
            'catatan'   => ['nullable', 'string'],
        ]);

        $waste = DB::transaction(function () use ($validated) {
            $item = Item::findOrFail($validated['item_id']);
            $noDok = 'WST-' . date('Ymd') . '-' . str_pad((string) (Waste::count() + 1), 3, '0', STR_PAD_LEFT);

            $waste = Waste::create([
                'no_dokumen' => $noDok,
                'tanggal'    => $validated['tanggal'],
                'outlet_id'  => $validated['outlet_id'],
                'item_id'    => $item->id,
                'user_id'    => Auth::id(),
                'qty_ecer'   => $validated['qty_ecer'],
                'alasan'     => $validated['alasan'],
                'catatan'    => $validated['catatan'] ?? null,
            ]);

            $lastSaldo = (float) (StockLedger::where('outlet_id', $validated['outlet_id'])
                ->where('item_id', $item->id)
                ->latest('id')
                ->value('saldo_ecer') ?? 0);

            StockLedger::create([
                'outlet_id'      => $validated['outlet_id'],
                'item_id'        => $item->id,
                'tanggal'        => $validated['tanggal'],
                'jenis_mutasi'   => 'waste',
                'referensi_tipe' => 't_waste',
                'referensi_id'   => $waste->id,
                'qty_masuk'      => 0,
                'qty_keluar'     => $validated['qty_ecer'],
                'saldo_ecer'     => max(0, $lastSaldo - (float) $validated['qty_ecer']),
            ]);

            return $waste;
        });

        AuditService::log(Auth::id(), 'CREATE', 'M08 Waste & Spoilage', 'Mencatat waste ' . $waste->no_dokumen . ' (' . $validated['alasan'] . ').');

        return response()->json(['success' => true, 'message' => 'Pencatatan waste ' . $waste->no_dokumen . ' berhasil disimpan.'], 201);
    }

    // =========================================================================
    // M09: STOCK OPNAME (FORM PI) & APPROVAL SUPERVISOR
    // =========================================================================

    public function storeStockOpname(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor', 'staff'])) {
            return $denied;
        }

        $validated = $request->validate([
            'tanggal'           => ['required', 'date'],
            'outlet_id'         => ['required', 'exists:m_outlet,id'],
            'status'            => ['required', Rule::in(['draft', 'posted'])],
            'catatan'           => ['nullable', 'string'],
            'items'             => ['required', 'array', 'min:1'],
            'items.*.item_id'   => ['required', 'exists:m_item,id'],
            'items.*.sisa_utuh' => ['required', 'numeric', 'min:0'],
            'items.*.sisa_ecer' => ['required', 'numeric', 'min:0'],
        ]);

        // Barista yang memilih submit akan tersimpan sebagai draft menunggu persetujuan supervisor,
        // sedangkan Supervisor dapat langsung memposting (posted).
        $finalStatus = $validated['status'];
        if (Auth::user()->role === 'staff' && $finalStatus === 'posted') {
            $finalStatus = 'draft';
        }

        $doc = DB::transaction(function () use ($validated, $finalStatus) {
            $noDok = 'PI-' . date('Ymd') . '-' . str_pad((string) (StockOpname::count() + 1), 3, '0', STR_PAD_LEFT);

            $opname = StockOpname::create([
                'no_dokumen' => $noDok,
                'tanggal'    => $validated['tanggal'],
                'outlet_id'  => $validated['outlet_id'],
                'user_id'    => Auth::id(),
                'status'     => $finalStatus,
                'catatan'    => $validated['catatan'] ?? null,
            ]);

            foreach ($validated['items'] as $line) {
                $item = Item::findOrFail($line['item_id']);
                $totalEcer = ((float) $line['sisa_utuh'] * (float) $item->pack_standard) + (float) $line['sisa_ecer'];

                StockOpnameDetail::create([
                    'stock_opname_id' => $opname->id,
                    'item_id'         => $item->id,
                    'sisa_utuh'       => $line['sisa_utuh'],
                    'sisa_ecer'       => $line['sisa_ecer'],
                    'total_ecer'      => $totalEcer,
                ]);

                if ($finalStatus === 'posted') {
                    StockLedger::create([
                        'outlet_id'      => $validated['outlet_id'],
                        'item_id'        => $item->id,
                        'tanggal'        => $validated['tanggal'],
                        'jenis_mutasi'   => 'opname_adj',
                        'referensi_tipe' => 't_stock_opname',
                        'referensi_id'   => $opname->id,
                        'qty_masuk'      => 0,
                        'qty_keluar'     => 0,
                        'saldo_ecer'     => $totalEcer,
                    ]);
                }
            }

            return $opname;
        });

        $msg = $finalStatus === 'posted'
            ? 'Stock Opname ' . $doc->no_dokumen . ' berhasil diposting dan memperbarui laporan Variance.'
            : 'Stock Opname ' . $doc->no_dokumen . ' tersimpan sebagai Draft menunggu persetujuan Supervisor.';

        AuditService::log(Auth::id(), 'CREATE', 'M09 Stock Opname', $msg);

        return response()->json(['success' => true, 'message' => $msg, 'status' => $finalStatus], 201);
    }

    public function approveStockOpname(StockOpname $stockOpname): JsonResponse
    {
        if ($denied = $this->authorizeRoles(['supervisor'])) {
            return $denied;
        }

        if ($stockOpname->status === 'posted') {
            return response()->json(['success' => false, 'message' => 'Dokumen ini sudah berstatus Posted.'], 422);
        }

        DB::transaction(function () use ($stockOpname) {
            $stockOpname->update(['status' => 'posted']);
            $stockOpname->load('details');

            foreach ($stockOpname->details as $detail) {
                StockLedger::create([
                    'outlet_id'      => $stockOpname->outlet_id,
                    'item_id'        => $detail->item_id,
                    'tanggal'        => $stockOpname->tanggal?->toDateString() ?? now()->toDateString(),
                    'jenis_mutasi'   => 'opname_adj',
                    'referensi_tipe' => 't_stock_opname',
                    'referensi_id'   => $stockOpname->id,
                    'qty_masuk'      => 0,
                    'qty_keluar'     => 0,
                    'saldo_ecer'     => $detail->total_ecer,
                ]);
            }
        });

        AuditService::log(Auth::id(), 'APPROVE', 'M09 Stock Opname', 'Menyetujui dan memposting Stock Opname ' . $stockOpname->no_dokumen . '.');

        return response()->json(['success' => true, 'message' => 'Stock Opname ' . $stockOpname->no_dokumen . ' disetujui dan langsung memperbarui Variance.']);
    }

    // =========================================================================
    // M12: EKSPOR LAPORAN VARIANCE & ORDER (CSV KOMPATIBEL EXCEL)
    // =========================================================================

    public function exportVarianceCsv(Request $request): Response
    {
        $outletId = (int) $request->input('outlet_id', 1);
        $periode = (string) $request->input('periode', now()->format('Y-m'));
        $hariPeriode = max(1, min(365, (int) $request->input('hari_periode', 7)));
        $targetHari = max(1, min(60, (int) $request->input('target_hari', 7)));

        $rows = $this->varianceService->hitungVariance($outletId, $periode, $hariPeriode, null, null, $targetHari);

        $lines = [];
        $lines[] = [
            'Type', 'SKU', 'Material Desc.', 'UoM', 'Begin Stock', 'Receive',
            'Trf. In', 'Trf. Out', 'Waste', 'Usage', 'Std. End Stock',
            'PI Count', 'Var.', '% Var.', 'Status Variance', 'DOI (hari)',
            'Status Stok', 'Rekomendasi Order (Utuh)', 'Satuan Utuh',
        ];

        foreach ($rows as $r) {
            $lines[] = [
                $r['tipe_material'],
                $r['sku'],
                $r['nama_item'],
                $r['satuan'],
                $r['begin_stock'],
                $r['receive'],
                $r['trf_in'],
                $r['trf_out'],
                $r['waste'],
                $r['usage'],
                $r['std_end_stock'],
                $r['pi_count'],
                $r['variance'],
                $r['persen_variance'] . '%',
                $r['status'],
                $r['doi_hari'] ?? '-',
                $r['status_stok'],
                $r['rekomendasi_order_utuh'],
                $r['satuan_utuh'],
            ];
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($stream, $line);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        AuditService::log(Auth::id(), 'EXPORT', 'M12 Laporan', 'Mengekspor laporan Variance & Order ke CSV (periode ' . $periode . ').');

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="OMORA_Variance_Report_' . date('Ymd_His') . '.csv"',
        ]);
    }
}

