<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenjualanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totalQty = $this->whenLoaded('details', fn () => (float) $this->details->sum(fn ($d) => (float) $d->qty));
        $totalNominal = $this->whenLoaded('details', fn () => round((float) $this->details->sum(fn ($d) => (float) $d->qty * (float) $d->harga_satuan), 2));

        return [
            'id'            => (int) $this->id,
            'no_dokumen'    => $this->no_dokumen,
            'tanggal'       => $this->tanggal?->format('Y-m-d'),
            'outlet_id'     => (int) $this->outlet_id,
            'outlet'        => $this->whenLoaded('outlet', fn () => $this->outlet ? [
                'id'          => (int) $this->outlet->id,
                'kode_outlet' => $this->outlet->kode_outlet,
                'nama_outlet' => $this->outlet->nama_outlet,
            ] : null),
            'user_id'       => (int) $this->user_id,
            'user'          => $this->whenLoaded('user', fn () => $this->user ? [
                'id'           => (int) $this->user->id,
                'username'     => $this->user->username,
                'nama_lengkap' => $this->user->nama_lengkap,
            ] : null),
            'shift'         => $this->shift,
            'catatan'       => $this->catatan,
            'status'        => $this->status,
            'total_qty'     => $totalQty,
            'total_nominal' => $totalNominal,
            'details'       => PenjualanDetailResource::collection($this->whenLoaded('details')),
            'created_at'    => $this->created_at?->toIso8601String(),
            'updated_at'    => $this->updated_at?->toIso8601String(),
        ];
    }
}
