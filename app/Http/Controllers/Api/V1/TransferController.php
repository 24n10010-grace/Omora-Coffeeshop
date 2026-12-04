<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Transfer\StoreTransferRequest;
use App\Http\Resources\V1\TransferResource;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\Transfer;
use App\Models\TransferDetail;
use App\Services\ActivityLogService;
use App\Services\Inventory\DocumentNumberService;
use App\Services\Inventory\StockLedgerService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $docNumber,
        private readonly StockLedgerService $stockLedger,
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M07: List inter-outlet stock transfers.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Transfer::with(['outletAsal', 'outletTujuan', 'user', 'details.item'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($request->filled('outlet_id')) {
            $outletId = $request->integer('outlet_id');
            $query->where(function ($q) use ($outletId) {
                $q->where('outlet_asal_id', $outletId)
                  ->orWhere('outlet_tujuan_id', $outletId);
            });
        }

        if ($request->filled('outlet_asal_id')) {
            $query->where('outlet_asal_id', $request->integer('outlet_asal_id'));
        }

        if ($request->filled('outlet_tujuan_id')) {
            $query->where('outlet_tujuan_id', $request->integer('outlet_tujuan_id'));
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
            $transfers = TransferResource::collection($query->get())->resolve();

            return ApiResponse::success($transfers, 'Daftar transfer stok berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, TransferResource::class, 'Daftar transfer stok berhasil dimuat.');
    }

    /**
     * M07: Create inter-outlet stock transfer and record trf_out + trf_in mutations when posted.
     */
    public function store(StoreTransferRequest $request): JsonResponse
    {
        $data = $request->validated();

        $outletAsal = Outlet::findOrFail((int) $data['outlet_asal_id']);
        if (! $outletAsal->is_active) {
            throw ValidationException::withMessages([
                'outlet_asal_id' => ['Outlet asal tidak aktif.'],
            ]);
        }

        $outletTujuan = Outlet::findOrFail((int) $data['outlet_tujuan_id']);
        if (! $outletTujuan->is_active) {
            throw ValidationException::withMessages([
                'outlet_tujuan_id' => ['Outlet tujuan tidak aktif.'],
            ]);
        }

        $resolvedLines = $this->resolveTransferLines($data['items']);
        $status = $data['status'] ?? TransactionStatus::Posted->value;

        $transfer = DB::transaction(function () use ($data, $resolvedLines, $status, $request) {
            $noDokumen = ! empty($data['no_dokumen'])
                ? $data['no_dokumen']
                : $this->docNumber->generate('t_transfer', 'TRF', $data['tanggal']);

            $header = Transfer::create([
                'no_dokumen'       => $noDokumen,
                'tanggal'          => $data['tanggal'],
                'outlet_asal_id'   => (int) $data['outlet_asal_id'],
                'outlet_tujuan_id' => (int) $data['outlet_tujuan_id'],
                'user_id'          => $request->user()->id,
                'catatan'          => $data['catatan'] ?? null,
                'status'           => $status,
            ]);

            foreach ($resolvedLines as $line) {
                TransferDetail::create([
                    'transfer_id' => $header->id,
                    'item_id'     => $line['item']->id,
                    'qty_ecer'    => $line['qty_ecer'],
                ]);
            }

            if ($status === TransactionStatus::Posted->value) {
                $this->stockLedger->recordTransfer($header);
            }

            return $header;
        });

        $transfer->load(['outletAsal', 'outletTujuan', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M07',
            "Mencatat transfer stok {$transfer->no_dokumen} ({$outletAsal->kode_outlet} -> {$outletTujuan->kode_outlet}).",
            $request
        );

        return ApiResponse::success(
            (new TransferResource($transfer))->resolve(),
            'Transaksi transfer stok berhasil disimpan.',
            201
        );
    }

    /**
     * M07: Show transfer detail by ID or no_dokumen.
     */
    public function show(string $transfer): JsonResponse
    {
        $model = $this->findOrFail($transfer)->load(['outletAsal', 'outletTujuan', 'user', 'details.item']);

        return ApiResponse::success(
            (new TransferResource($model))->resolve(),
            'Detail transfer stok berhasil dimuat.'
        );
    }

    /**
     * M07: Post a draft transfer and apply trf_out + trf_in to ledger.
     */
    public function post(Request $request, string $transfer): JsonResponse
    {
        $model = $this->findOrFail($transfer);

        if ($model->status !== TransactionStatus::Draft->value) {
            return ApiResponse::error('Hanya dokumen transfer berstatus draft yang dapat diposting.', 409);
        }

        DB::transaction(function () use ($model) {
            $model->update(['status' => TransactionStatus::Posted->value]);
            $this->stockLedger->recordTransfer($model);
        });

        $model->load(['outletAsal', 'outletTujuan', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'POST',
            'M07',
            "Memposting transfer stok {$model->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new TransferResource($model))->resolve(),
            'Transfer stok berhasil diposting.'
        );
    }

    /**
     * M07: Void a transfer (Supervisor only) and reverse ledger if posted.
     */
    public function void(Request $request, string $transfer): JsonResponse
    {
        $model = $this->findOrFail($transfer)->load('details');

        if ($model->status === TransactionStatus::Void->value) {
            return ApiResponse::error('Dokumen transfer sudah berstatus void.', 409);
        }

        $wasPosted = $model->status === TransactionStatus::Posted->value;

        DB::transaction(function () use ($model, $wasPosted) {
            $model->update(['status' => TransactionStatus::Void->value]);

            if ($wasPosted) {
                $detailIds = $model->details->pluck('id')->all();
                $this->stockLedger->reverseByReferences(
                    't_transfer_detail',
                    $detailIds,
                    $model->tanggal->format('Y-m-d')
                );
            }
        });

        $model->load(['outletAsal', 'outletTujuan', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'VOID',
            'M07',
            "Membatalkan (void) transfer stok {$model->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new TransferResource($model))->resolve(),
            'Transfer stok berhasil di-void.'
        );
    }

    private function resolveTransferLines(array $items): array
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
                $errors["items.{$index}.sku"] = ["Material {$item->sku} tidak boleh duplikat dalam satu dokumen transfer."];
                continue;
            }
            $seenItemIds[] = $item->id;

            $resolved[] = [
                'item'     => $item,
                'qty_ecer' => (float) $line['qty_ecer'],
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $resolved;
    }

    private function findOrFail(string $identifier): Transfer
    {
        if (is_numeric($identifier)) {
            return Transfer::findOrFail((int) $identifier);
        }

        return Transfer::where('no_dokumen', strtoupper(trim($identifier)))->firstOrFail();
    }
}
