<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Receipt\StoreReceiptRequest;
use App\Http\Resources\V1\PenerimaanResource;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\Penerimaan;
use App\Models\PenerimaanDetail;
use App\Models\Supplier;
use App\Services\ActivityLogService;
use App\Services\Inventory\DocumentNumberService;
use App\Services\Inventory\StockLedgerService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceiptController extends Controller
{
    public function __construct(
        private readonly DocumentNumberService $docNumber,
        private readonly StockLedgerService $stockLedger,
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M06: List receiving transactions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Penerimaan::with(['outlet', 'supplier', 'user', 'details.item'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($request->filled('outlet_id')) {
            $query->where('outlet_id', $request->integer('outlet_id'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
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
            $receipts = PenerimaanResource::collection($query->get())->resolve();

            return ApiResponse::success($receipts, 'Riwayat penerimaan barang berhasil dimuat.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, PenerimaanResource::class, 'Riwayat penerimaan barang berhasil dimuat.');
    }

    /**
     * M06: Record goods receipt with auto conversion (qty_utuh * pack_standard + qty_ecer).
     */
    public function store(StoreReceiptRequest $request): JsonResponse
    {
        $data = $request->validated();

        $outlet = Outlet::findOrFail((int) $data['outlet_id']);
        if (! $outlet->is_active) {
            throw ValidationException::withMessages([
                'outlet_id' => ['Outlet tujuan tidak aktif.'],
            ]);
        }

        $supplier = Supplier::findOrFail((int) $data['supplier_id']);
        if (! $supplier->is_active) {
            throw ValidationException::withMessages([
                'supplier_id' => ['Pemasok tidak aktif.'],
            ]);
        }

        $resolvedLines = $this->resolveReceiptLines($data['items']);
        $status = $data['status'] ?? TransactionStatus::Posted->value;

        $penerimaan = DB::transaction(function () use ($data, $resolvedLines, $status, $request) {
            $noDokumen = ! empty($data['no_dokumen'])
                ? $data['no_dokumen']
                : $this->docNumber->generate('t_penerimaan', 'RCV', $data['tanggal']);

            $header = Penerimaan::create([
                'no_dokumen'  => $noDokumen,
                'tanggal'     => $data['tanggal'],
                'outlet_id'   => (int) $data['outlet_id'],
                'supplier_id' => (int) $data['supplier_id'],
                'user_id'     => $request->user()->id,
                'catatan'     => $data['catatan'] ?? null,
                'status'      => $status,
            ]);

            foreach ($resolvedLines as $line) {
                PenerimaanDetail::create([
                    'penerimaan_id' => $header->id,
                    'item_id'       => $line['item']->id,
                    'qty_utuh'      => $line['qty_utuh'],
                    'qty_ecer'      => $line['qty_ecer'],
                    'total_ecer'    => $line['total_ecer'],
                ]);
            }

            if ($status === TransactionStatus::Posted->value) {
                $this->stockLedger->recordReceipt($header);
            }

            return $header;
        });

        $penerimaan->load(['outlet', 'supplier', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M06',
            "Mencatat penerimaan barang {$penerimaan->no_dokumen} ({$penerimaan->status}).",
            $request
        );

        return ApiResponse::success(
            (new PenerimaanResource($penerimaan))->resolve(),
            'Transaksi penerimaan barang berhasil disimpan.',
            201
        );
    }

    /**
     * M06: Show receipt detail by ID or no_dokumen.
     */
    public function show(string $receipt): JsonResponse
    {
        $penerimaan = $this->findOrFail($receipt)->load(['outlet', 'supplier', 'user', 'details.item']);

        return ApiResponse::success(
            (new PenerimaanResource($penerimaan))->resolve(),
            'Detail penerimaan barang berhasil dimuat.'
        );
    }

    /**
     * M06: Post a draft receipt and add stock to ledger.
     */
    public function post(Request $request, string $receipt): JsonResponse
    {
        $penerimaan = $this->findOrFail($receipt);

        if ($penerimaan->status !== TransactionStatus::Draft->value) {
            return ApiResponse::error('Hanya dokumen penerimaan berstatus draft yang dapat diposting.', 409);
        }

        DB::transaction(function () use ($penerimaan) {
            $penerimaan->update(['status' => TransactionStatus::Posted->value]);
            $this->stockLedger->recordReceipt($penerimaan);
        });

        $penerimaan->load(['outlet', 'supplier', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'POST',
            'M06',
            "Memposting penerimaan barang {$penerimaan->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new PenerimaanResource($penerimaan))->resolve(),
            'Penerimaan barang berhasil diposting.'
        );
    }

    /**
     * M06: Void a receipt (Supervisor only) and reverse ledger if posted.
     */
    public function void(Request $request, string $receipt): JsonResponse
    {
        $penerimaan = $this->findOrFail($receipt)->load('details');

        if ($penerimaan->status === TransactionStatus::Void->value) {
            return ApiResponse::error('Dokumen penerimaan sudah berstatus void.', 409);
        }

        $wasPosted = $penerimaan->status === TransactionStatus::Posted->value;

        DB::transaction(function () use ($penerimaan, $wasPosted) {
            $penerimaan->update(['status' => TransactionStatus::Void->value]);

            if ($wasPosted) {
                $detailIds = $penerimaan->details->pluck('id')->all();
                $this->stockLedger->reverseByReferences(
                    't_penerimaan_detail',
                    $detailIds,
                    $penerimaan->tanggal->format('Y-m-d')
                );
            }
        });

        $penerimaan->load(['outlet', 'supplier', 'user', 'details.item']);

        $this->activityLog->record(
            $request->user(),
            'VOID',
            'M06',
            "Membatalkan (void) penerimaan barang {$penerimaan->no_dokumen}.",
            $request
        );

        return ApiResponse::success(
            (new PenerimaanResource($penerimaan))->resolve(),
            'Penerimaan barang berhasil di-void.'
        );
    }

    private function resolveReceiptLines(array $items): array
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
                $errors["items.{$index}.sku"] = ["Material {$item->sku} tidak boleh duplikat dalam satu dokumen penerimaan."];
                continue;
            }
            $seenItemIds[] = $item->id;

            $qtyUtuh = isset($line['qty_utuh']) ? (float) $line['qty_utuh'] : 0.0;
            $qtyEcer = isset($line['qty_ecer']) ? (float) $line['qty_ecer'] : 0.0;
            $totalEcer = round(($qtyUtuh * (float) $item->pack_standard) + $qtyEcer, 4);

            if ($totalEcer <= 0) {
                $errors["items.{$index}.qty_utuh"] = ["Total kuantitas penerimaan {$item->sku} harus lebih dari 0."];
                continue;
            }

            $resolved[] = [
                'item'       => $item,
                'qty_utuh'   => $qtyUtuh,
                'qty_ecer'   => $qtyEcer,
                'total_ecer' => $totalEcer,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $resolved;
    }

    private function findOrFail(string $identifier): Penerimaan
    {
        if (is_numeric($identifier)) {
            return Penerimaan::findOrFail((int) $identifier);
        }

        return Penerimaan::where('no_dokumen', strtoupper(trim($identifier)))->firstOrFail();
    }
}
