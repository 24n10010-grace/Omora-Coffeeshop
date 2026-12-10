<?php

namespace App\Services;

use App\Models\LogAktivitas;

class AuditService
{
    public static function log(?int $userId, string $aksi, string $modul, string $keterangan, ?string $ip = null): void
    {
        LogAktivitas::create([
            'user_id'    => $userId,
            'aksi'       => $aksi,
            'modul'      => $modul,
            'keterangan' => $keterangan,
            'ip_address' => $ip ?? request()?->ip(),
            'created_at' => now(),
        ]);
    }
}

