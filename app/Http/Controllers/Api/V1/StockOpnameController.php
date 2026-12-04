<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StockOpname\StoreStockOpnameRequest;
use App\Http\Requests\Api\V1\StockOpname\UpdateStockOpnameRequest;
use App\Http\Resources\V1\StockOpnameResource;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Services\ActivityLogService;
use App\Services\Inventory\DocumentNumberService;
use App\Services\Inventory\StockLedgerService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $docNumber,
        private readonly StockLedgerService $stockLedger,
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M09: List physical inventory (stock opname) documents.
     */
    public function index(Request $request): JsonResponse
    {
        $query = StockOpname::with(['outlet', 'user', 'details.item'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($request->filled('outlet_id')) {
            $query->where('outlet_id', $request->integer('outlet_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', strtolower($request->string('status')->toString()));
        }

        if ($request->filled('periode')) {
            try {
                $date = Carbon::createFromFormat('Y-m', $request->string('periode')->toString())->startOfMonth();
                $query->whereBetween('tanggal', [$date->format('Y-m-d'), $date->copy()->endOfMonth()->format('Y-m-d')]);
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'periode' => ['Format periode harus YYYY-MM, contoh: 2026-11.'],
                ]);
            }
        } else {
            if ($request->filled('from')) {
                $query->whereDate('tanggal', '>=', $request->string('from')->toString());
            }
            if ($request->filled('to')) {
                $query->whereDate('tanggal', '<=', $request->string('to')->toString());
            }
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('no_dokumen', 'like', "%{$search}%")
                  ->orWhere('catatan', 'like', "%{$search}%");
            });
        }

        if (filter_var($request->input('all', false), FILTER_VALIDATE_BOOLEAN)) {
            $opnames = StockOpnameResource::collection($query->get())->resolve();

            return ApiResponse::success($opnames, 'Riwayat stock opname berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, StockOpnameResource::class, 'Riwayat stock opname berhasil dimuat.');
    }

    /**
     * M09: Submit Physical Inventory (PI Form) with auto-calculated total_ecer.
     */
    public function store(StoreStockOpnameRequest $request): JsonResponse
    {
        $data = $request->validated();

        $outlet = Outlet::findOrFail((int) $data['outlet_id']);
        if (! $outlet->is_active) {
            throw ValidationException::withMessages([
                'outlet_id' => ['Outlet tidak aktif.'],
            ]);
        }

        $resolvedLines = $this->resolveOpnameLines($data['items']);
        $status = $data['status'] ?? TransactionStatus::Posted->value;

        $opname = DB::transaction(function () use ($data, $resolvedLines, $status, $request) {
            $noDokumen = ! empty($data['no_dokumen'])
                ? $data['no_dokumen']
                : $this->docNumber->generate('t_stock_opname', 'PI', $data['tanggal']);

            $header = StockOpname::create([
                'no_dokumen' => $noDokumen,
                'tanggal'    => $data['tanggal'],
                'outlet_id'  => (int) $data['outlet_id'],
                'user_id'    => $request->user()->id,
                'status'     => $status,
                'catatan'    => $data['catatan'] ?? null,
            ]);

            foreach ($resolvedLines as $line) {
                StockOpnameDetail::create([
                    'stock_opname_id' => $header->id,
                    'item_id'         => $line['item']->id,
                    'sisa_utuh'       => $line['sisa_utuh'],
                    'sisa_ecer'       => $line['sisa_ecer'],
                    'total_ecer'      => $line['total_ecer'],
                ]);
            }

            if ($status === TransactionStatus::Posted->value) {
                $this->stockLedger->recordStockOpname($header);
            }

            return $header;
        });

        $opname->load(['outlet', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M09',
            "Menyimpan dokumen Stock Opname {$opname->no_dokumen} ({$opname->status}).",
            $request
        );

        return ApiResponse::success(
            (new StockOpnameResource($opname))->resolve(),
            "Dokumen Stock Opname {$opname->no_dokumen} berhasil disimpan.",
            201
        );
    }

    /**
     * M09: Show stock opname detail by ID or no_dokumen.
     */
    public function show(string $stockOpname): JsonResponse
    {
        $model = $this->findOrFail($stockOpname)->load(['outlet', 'user', 'details.item']);

        return ApiResponse::success(
            (new StockOpnameResource($model))->resolve(),
            'Detail dokumen Stock Opname berhasil dimuat.'
        );
    }

    /**
     * M09: Update a draft stock opname before posting.
     */
    public function update(UpdateStockOpnameRequest $request, string $stockOpname): JsonResponse
    {
        $model = $this->findOrFail($stockOpname);

        if ($model->status !== TransactionStatus::Draft->value) {
            return ApiResponse::error('Hanya dokumen Stock Opname berstatus draft yang dapat diubah.', 409);
        }

        $data = $request->validated();
        $resolvedLines = isset($data['items']) ? $this->resolveOpnameLines($data['items']) : null;
        $newStatus = $data['status'] ?? $model->status;

        DB::transaction(function () use ($model, $data, $resolvedLines, $newStatus) {
            $model->update([
                'tanggal' => $data['tanggal'] ?? $model->tanggal->format('Y-m-d'),
                'catatan' => array_key_exists('catatan', $data) ? $data['catatan'] : $model->catatan,
                'status'  => $newStatus,
            ]);

            if ($resolvedLines !== null) {
                StockOpnameDetail::where('stock_opname_id', $model->id)->delete();
                foreach ($resolvedLines as $line) {
                    StockOpnameDetail::create([
                        'stock_opname_id' => $model->id,
                        'item_id'         => $line['item']->id,
                        'sisa_utuh'       => $line['sisa_utuh'],
                        'sisa_ecer'       => $line['sisa_ecer'],
                        'total_ecer'      => $line['total_ecer'],
                    ]);
                }
            }

            if ($newStatus === TransactionStatus::Posted->value) {
                $model->load('details');
                $this->stockLedger->recordStockOpname($model);
            }
        });

        $model->load(['outlet', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'UPDATE',
            'M09',
            "Memperbarui dokumen Stock Opname {$model->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new StockOpnameResource($model))->resolve(),
            "Dokumen Stock Opname {$model->no_dokumen} berhasil diperbarui."
        );
    }

    /**
     * M09: Approve & post a draft stock opname (Supervisor only).
     */
    public function approve(Request $request, string $stockOpname): JsonResponse
    {
        $model = $this->findOrFail($stockOpname);

        if ($model->status !== TransactionStatus::Draft->value) {
            return ApiResponse::error('Hanya dokumen Stock Opname berstatus draft yang dapat disetujui.', 409);
        }

        DB::transaction(function () use ($model) {
            $model->update(['status' => TransactionStatus::Posted->value]);
            $this->stockLedger->recordStockOpname($model);
        });

        $model->load(['outlet', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'APPROVE',
            'M09',
            "Menyetujui dan memposting Stock Opname {$model->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new StockOpnameResource($model))->resolve(),
            "Dokumen Stock Opname {$model->no_dokumen} berhasil disetujui."
        );
    }

    /**
     * M09: Void a stock opname (Supervisor only) and reverse ledger adjustments if posted.
     */
    public function void(Request $request, string $stockOpname): JsonResponse
    {
        $model = $this->findOrFail($stockOpname)->load('details');

        if ($model->status === TransactionStatus::Void->value) {
            return ApiResponse::error('Dokumen Stock Opname sudah berstatus void.', 409);
        }

        $wasPosted = $model->status === TransactionStatus::Posted->value;

        DB::transaction(function () use ($model, $wasPosted) {
            $model->update(['status' => TransactionStatus::Void->value]);

            if ($wasPosted) {
                $detailIds = $model->details->pluck('id')->all();
                $this->stockLedger->reverseByReferences(
                    't_stock_opname_detail',
                    $detailIds,
                    $model->tanggal->format('Y-m-d')
                );
            }
        });

        $model->load(['outlet', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'VOID',
            'M09',
            "Membatalkan (void) Stock Opname {$model->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new StockOpnameResource($model))->resolve(),
            "Dokumen Stock Opname {$model->no_dokumen} berhasil di-void."
        );
    }

    private function resolveOpnameLines(array $items): array
    {
        $errors = [];
        $resolved = [];
        $seenItemIds = [];

        foreach ($items as $index => $line) {
            $item = ! empty($line['item_id'])
                ? Item::find((int) $line['item_id'])
                : Item::where('sku', strtoupper((string) ($line['sku'] ?? '')))->first();

            if (! $item || ! $item->is_active) {
                $errors["items.{$index}.sku"] = ['Material tidak ditemukan atau tidak aktif.'];
                continue;
            }

            if (in_array($item->id, $seenItemIds, true)) {
                $errors["items.{$index}.sku"] = ["Material {$item->sku} tidak boleh duplikat dalam satu dokumen opname."];
                continue;
            }
            $seenItemIds[] = $item->id;

            $sisaUtuh = isset($line['sisa_utuh']) ? (float) $line['sisa_utuh'] : 0.0;
            $sisaEcer = isset($line['sisa_ecer']) ? (float) $line['sisa_ecer'] : 0.0;
            $totalEcer = round(($sisaUtuh * (float) $item->pack_standard) + $sisaEcer, 4);

            $resolved[] = [
                'item'       => $item,
                'sisa_utuh'  => $sisaUtuh,
                'sisa_ecer'  => $sisaEcer,
                'total_ecer' => $totalEcer,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $resolved;
    }

    private function findOrFail(string $identifier): StockOpname
    {
        if (is_numeric($identifier)) {
            return StockOpname::findOrFail((int) $identifier);
        }

        return StockOpname::where('no_dokumen', strtoupper(trim($identifier)))->firstOrFail();
    }
}
