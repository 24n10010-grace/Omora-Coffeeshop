<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Services\Inventory\VarianceService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VarianceController extends Controller
{
    public function __construct(
        private readonly VarianceService $varianceService
    ) {}

    /**
     * M10: Stock Variance Analysis report (Std. End Stock vs PI Count, % Var, classification, DOI).
     */
    public function index(Request $request): JsonResponse
    {
        $outletId = $request->filled('outlet_id')
            ? $request->integer('outlet_id')
            : (int) (Outlet::where('is_active', true)->orderBy('id')->value('id') ?? 1);

        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $periode = $request->filled('periode')
            ? $request->string('periode')->toString()
            : ($from !== null ? Carbon::parse($from)->format('Y-m') : now()->format('Y-m'));

        if ($request->filled('periode')) {
            try {
                Carbon::createFromFormat('Y-m', $periode);
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'periode' => ['Format periode harus YYYY-MM, contoh: 2026-11.'],
                ]);
            }
        }

        $days = $request->filled('days')
            ? max(1, $request->integer('days'))
            : (($from !== null && $to !== null)
                ? max(1, (int) Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1)
                : 7);

        $rows = $this->varianceService->hitungVariance(
            outletId: $outletId,
            periode: $periode,
            jumlahHariPeriode: $days,
            fromDate: $from,
            toDate: $to
        );

        $summary = [
            'outlet_id'           => $outletId,
            'periode'             => $periode,
            'jumlah_hari_periode' => $days,
            'total_sku'           => count($rows),
            'no_var'              => count(array_filter($rows, fn ($r) => $r['status'] === 'No Var')),
            'low_var'             => count(array_filter($rows, fn ($r) => $r['status'] === 'Low Var')),
            'medium_var'          => count(array_filter($rows, fn ($r) => $r['status'] === 'Medium Var')),
            'high_var'            => count(array_filter($rows, fn ($r) => $r['status'] === 'High Var')),
        ];

        $filtered = collect($rows);

        if ($request->filled('status')) {
            $statusFilter = strtolower($request->string('status')->toString());
            $filtered = $filtered->filter(fn ($r) => strtolower($r['status']) === $statusFilter);
        }

        if ($request->filled('tipe_material')) {
            $tipe = strtoupper($request->string('tipe_material')->toString());
            $filtered = $filtered->filter(fn ($r) => $r['tipe_material'] === $tipe);
        }

        if ($request->filled('sku')) {
            $sku = strtoupper($request->string('sku')->toString());
            $filtered = $filtered->filter(fn ($r) => $r['sku'] === $sku);
        }

        return ApiResponse::success(
            $filtered->values()->all(),
            "Laporan analisis stock variance periode {$periode} berhasil dihitung.",
            200,
            ['summary' => $summary]
        );
    }
}
