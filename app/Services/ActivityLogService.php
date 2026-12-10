<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityLogService
{
    /**
     * Record user activity into t_log_aktivitas.
     */
    public function record(
        ?User $user,
        string $aksi,
        string $modul,
        ?string $keterangan = null,
        ?Request $request = null
    ): LogAktivitas {
        return LogAktivitas::create([
            'user_id'    => $user?->id,
            'aksi'       => strtoupper($aksi),
            'modul'      => strtoupper($modul),
            'keterangan' => $keterangan,
            'ip_address' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
