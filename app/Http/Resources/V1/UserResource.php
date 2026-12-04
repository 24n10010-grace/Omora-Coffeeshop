<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => (int) $this->id,
            'username'     => $this->username,
            'email'        => $this->email,
            'nama_lengkap' => $this->nama_lengkap,
            'role'         => $this->role,
            'outlet_id'    => $this->outlet_id ? (int) $this->outlet_id : null,
            'outlet'       => $this->whenLoaded('outlet', function () {
                return $this->outlet ? [
                    'id'          => (int) $this->outlet->id,
                    'kode_outlet' => $this->outlet->kode_outlet,
                    'nama_outlet' => $this->outlet->nama_outlet,
                ] : null;
            }),
            'is_active'    => (bool) $this->is_active,
            'created_at'   => $this->created_at?->toIso8601String(),
            'updated_at'   => $this->updated_at?->toIso8601String(),
        ];
    }
}
