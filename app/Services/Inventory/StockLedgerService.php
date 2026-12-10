<?php

namespace App\Services\Inventory;

use App\Enums\MutationType;
use App\Models\Bom;
use App\Models\Penerimaan;
use App\Models\PenerimaanDetail;
use App\Models\Penjualan;
use App\Models\PenjualanDetail;
use App\Models\StockLedger;
use App\Models\StockOpname;
use App\Models\StockOpnameDetail;
use App\Models\Transfer;
use App\Models\TransferDetail;
use App\Models\Waste;

class StockLedgerService
{
    /**
     * Get current stock balance (ecer) for an item in an outlet.
     */
    public function getCurrentBalance(int $outletId, int $itemId): float
    {
        $latest = StockLedger::where('outlet_id', $outletId)
            ->where('item_id', $itemId)
            ->orderByDesc('id')
            ->value('saldo_ecer');

        return $latest !== null ? (float) $latest : 0.0;
    }

    /**
     * Append a single stock mutation entry into t_stock_ledger.
     */
    public function recordMutation(
        int $outletId,
        int $itemId,
        string $tanggal,
        MutationType $jenisMutasi,
        string $referensiTipe,
        int $referensiId,
        float $qtyMasuk = 0.0,
        float $qtyKeluar = 0.0
    ): StockLedger {
        $currentSaldo = $this->getCurrentBalance($outletId, $itemId);
        $newSaldo = round($currentSaldo + $qtyMasuk - $qtyKeluar, 4);

        return StockLedger::create([
            'outlet_id'      => $outletId,
            'item_id'        => $itemId,
            'tanggal'        => $tanggal,
            'jenis_mutasi'   => $jenisMutasi->value,
            'referensi_tipe' => $referensiTipe,
            'referensi_id'   => $referensiId,
            'qty_masuk'      => $qtyMasuk,
            'qty_keluar'     => $qtyKeluar,
            'saldo_ecer'     => $newSaldo,
            'created_at'     => now(),
        ]);
    }

    /**
     * Record BOM material usage deductions for a posted sale header.
     */
    public function recordSaleUsage(Penjualan $penjualan): void
    {
        $penjualan->loadMissing('details');
        $tanggal = $penjualan->tanggal->format('Y-m-d');

        foreach ($penjualan->details as $detail) {
            $boms = Bom::where('menu_id', $detail->menu_id)->get();
            foreach ($boms as $bom) {
                $usageQty = round((float) $detail->qty * (float) $bom->qty_per_porsi, 4);
                if ($usageQty <= 0) {
                    continue;
                }

                $this->recordMutation(
                    outletId: (int) $penjualan->outlet_id,
                    itemId: (int) $bom->item_id,
                    tanggal: $tanggal,
                    jenisMutasi: MutationType::Usage,
                    referensiTipe: 't_penjualan_detail',
                    referensiId: (int) $detail->id,
                    qtyMasuk: 0.0,
                    qtyKeluar: $usageQty
                );
            }
        }
    }

    /**
     * Record incoming stock from a posted receiving document.
     */
    public function recordReceipt(Penerimaan $penerimaan): void
    {
        $penerimaan->loadMissing('details');
        $tanggal = $penerimaan->tanggal->format('Y-m-d');

        foreach ($penerimaan->details as $detail) {
            $this->recordMutation(
                outletId: (int) $penerimaan->outlet_id,
                itemId: (int) $detail->item_id,
                tanggal: $tanggal,
                jenisMutasi: MutationType::Receive,
                referensiTipe: 't_penerimaan_detail',
                referensiId: (int) $detail->id,
                qtyMasuk: (float) $detail->total_ecer,
                qtyKeluar: 0.0
            );
        }
    }

    /**
     * Record outgoing and incoming stock mutations for a posted inter-outlet transfer.
     */
    public function recordTransfer(Transfer $transfer): void
    {
        $transfer->loadMissing('details');
        $tanggal = $transfer->tanggal->format('Y-m-d');

        foreach ($transfer->details as $detail) {
            $qty = (float) $detail->qty_ecer;

            // Outgoing from source outlet
            $this->recordMutation(
                outletId: (int) $transfer->outlet_asal_id,
                itemId: (int) $detail->item_id,
                tanggal: $tanggal,
                jenisMutasi: MutationType::TransferOut,
                referensiTipe: 't_transfer_detail',
                referensiId: (int) $detail->id,
                qtyMasuk: 0.0,
                qtyKeluar: $qty
            );

            // Incoming to destination outlet
            $this->recordMutation(
                outletId: (int) $transfer->outlet_tujuan_id,
                itemId: (int) $detail->item_id,
                tanggal: $tanggal,
                jenisMutasi: MutationType::TransferIn,
                referensiTipe: 't_transfer_detail',
                referensiId: (int) $detail->id,
                qtyMasuk: $qty,
                qtyKeluar: 0.0
            );
        }
    }

    /**
     * Record waste deduction into t_stock_ledger.
     */
    public function recordWaste(Waste $waste): void
    {
        $this->recordMutation(
            outletId: (int) $waste->outlet_id,
            itemId: (int) $waste->item_id,
            tanggal: $waste->tanggal->format('Y-m-d'),
            jenisMutasi: MutationType::Waste,
            referensiTipe: 't_waste',
            referensiId: (int) $waste->id,
            qtyMasuk: 0.0,
            qtyKeluar: (float) $waste->qty_ecer
        );
    }

    /**
     * Record stock opname physical inventory adjustments into t_stock_ledger.
     */
    public function recordStockOpname(StockOpname $stockOpname): void
    {
        $stockOpname->loadMissing('details');
        $tanggal = $stockOpname->tanggal->format('Y-m-d');

        foreach ($stockOpname->details as $detail) {
            $currentSaldo = $this->getCurrentBalance((int) $stockOpname->outlet_id, (int) $detail->item_id);
            $diff = round((float) $detail->total_ecer - $currentSaldo, 4);

            if ($diff === 0.0) {
                continue;
            }

            $this->recordMutation(
                outletId: (int) $stockOpname->outlet_id,
                itemId: (int) $detail->item_id,
                tanggal: $tanggal,
                jenisMutasi: MutationType::OpnameAdj,
                referensiTipe: 't_stock_opname_detail',
                referensiId: (int) $detail->id,
                qtyMasuk: $diff > 0 ? $diff : 0.0,
                qtyKeluar: $diff < 0 ? abs($diff) : 0.0
            );
        }
    }

    /**
     * Reverse previously posted ledger mutations when a document is voided.
     */
    public function reverseByReferences(string $referensiTipe, array $referensiIds, string $tanggal): void
    {
        if ($referensiIds === []) {
            return;
        }

        $entries = StockLedger::where('referensi_tipe', $referensiTipe)
            ->whereIn('referensi_id', $referensiIds)
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            $this->recordMutation(
                outletId: (int) $entry->outlet_id,
                itemId: (int) $entry->item_id,
                tanggal: $tanggal,
                jenisMutasi: MutationType::OpnameAdj,
                referensiTipe: $referensiTipe . '_void',
                referensiId: (int) $entry->referensi_id,
                qtyMasuk: (float) $entry->qty_keluar,
                qtyKeluar: (float) $entry->qty_masuk
            );
        }
    }
}
