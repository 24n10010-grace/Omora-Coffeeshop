<?php

namespace App\Services\Inventory;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Generate sequential document number in format {PREFIX}-{YYYYMMDD}-{NNN}.
     */
    public function generate(string $table, string $prefix, string $tanggal): string
    {
        $datePart = Carbon::parse($tanggal)->format('Ymd');
        $pattern = "{$prefix}-{$datePart}-%";

        $existingNumbers = DB::table($table)
            ->where('no_dokumen', 'like', $pattern)
            ->pluck('no_dokumen');

        $maxSequence = 0;
        foreach ($existingNumbers as $docNo) {
            $parts = explode('-', (string) $docNo);
            $last = end($parts);
            if (is_numeric($last)) {
                $maxSequence = max($maxSequence, (int) $last);
            }
        }

        $next = str_pad((string) ($maxSequence + 1), 3, '0', STR_PAD_LEFT);

        return "{$prefix}-{$datePart}-{$next}";
    }
}
