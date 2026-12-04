<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totalItems = $this->whenLoaded('details', fn () => $this->details->count());
        $totalEcer = $this->whenLoaded('details', fn () => round((float) $this->details->sum(fn ($d) => (float) $d->qty_ecer), 4));

        return [
            'id'               => (int) $this->id,
            'no_dokumen'       => $this->no_dokumen,
            'tanggal'          => $this->tanggal?->format('Y-m-d'),
            'outlet_asal_id'   => (int) $this->outlet_asal_id,
            'outlet_asal'      => $this->whenLoaded('outletAsal', fn () => $this->outletAsal ? [
                'id'          => (int) $this->outletAsal->id,
                'kode_outlet' => $this->outletAsal->kode_outlet,
                'nama_outlet' => $this->outletAsal->nama_outlet,
            ] : null),
            'outlet_tujuan_id' => (int) $this->outlet_tujuan_id,
            'outlet_tujuan'    => $this->whenLoaded('outletTujuan', fn () => $this->outletTujuan ? [
                'id'          => (int) $this->outletTujuan->id,
                'kode_outlet' => $this->outletTujuan->kode_outlet,
                'nama_outlet' => $this->outletTujuan->nama_outlet,
            ] : null),
            'user_id'          => (int) $this->user_id,
            'user'             => $this->whenLoaded('user', fn () => $this->user ? [
                'id'           => (int) $this->user->id,
                'username'     => $this->user->username,
                'nama_lengkap' => $this->user->nama_lengkap,
            ] : null),
            'catatan'          => $this->catatan,
            'status'           => $this->status,
            'total_items'      => $totalItems,
            'total_ecer'       => $totalEcer,
            'details'          => TransferDetailResource::collection($this->whenLoaded('details')),
            'created_at'       => $this->created_at?->toIso8601String(),
            'updated_at'       => $this->updated_at?->toIso8601String(),
        ];
    }
}
