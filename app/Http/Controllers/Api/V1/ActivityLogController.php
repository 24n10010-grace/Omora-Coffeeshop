<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LogAktivitasResource;
use App\Models\LogAktivitas;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    /**
     * M01: List system activity logs (Owner only).
     */
    public function index(Request $request): JsonResponse
    {
        $query = LogAktivitas::with('user')->orderByDesc('id');

        if ($request->filled('modul')) {
            $query->where('modul', strtoupper($request->string('modul')->toString()));
        }

        if ($request->filled('aksi')) {
            $query->where('aksi', strtoupper($request->string('aksi')->toString()));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->string('from')->toString());
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->string('to')->toString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('keterangan', 'like', "%{$search}%");
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, LogAktivitasResource::class, 'Log aktivitas berhasil dimuat.');
    }
}
