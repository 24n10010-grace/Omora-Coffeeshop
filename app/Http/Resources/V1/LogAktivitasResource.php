<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LogAktivitasResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => (int) $this->id,
            'user_id'    => $this->user_id ? (int) $this->user_id : null,
            'user'       => $this->whenLoaded('user', function () {
                return $this->user ? [
                    'id'           => (int) $this->user->id,
                    'username'     => $this->user->username,
                    'nama_lengkap' => $this->user->nama_lengkap,
                    'role'         => $this->user->role,
                ] : null;
            }),
            'aksi'       => $this->aksi,
            'modul'      => $this->modul,
            'keterangan' => $this->keterangan,
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
