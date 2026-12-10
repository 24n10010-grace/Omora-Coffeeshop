<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenerimaanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totalItems = $this->whenLoaded('details', fn () => $this->details->count());
        $totalEcer = $this->whenLoaded('details', fn () => round((float) $this->details->sum(fn ($d) => (float) $d->total_ecer), 4));

        return [
            'id'          => (int) $this->id,
            'no_dokumen'  => $this->no_dokumen,
            'tanggal'     => $this->tanggal?->format('Y-m-d'),
            'outlet_id'   => (int) $this->outlet_id,
            'outlet'      => $this->whenLoaded('outlet', fn () => $this->outlet ? [
                'id'          => (int) $this->outlet->id,
                'kode_outlet' => $this->outlet->kode_outlet,
                'nama_outlet' => $this->outlet->nama_outlet,
            ] : null),
            'supplier_id' => (int) $this->supplier_id,
            'supplier'    => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id'            => (int) $this->supplier->id,
                'kode_supplier' => $this->supplier->kode_supplier,
                'nama_supplier' => $this->supplier->nama_supplier,
            ] : null),
            'user_id'     => (int) $this->user_id,
            'user'        => $this->whenLoaded('user', fn () => $this->user ? [
                'id'           => (int) $this->user->id,
                'username'     => $this->user->username,
                'nama_lengkap' => $this->user->nama_lengkap,
            ] : null),
            'catatan'     => $this->catatan,
            'status'      => $this->status,
            'total_items' => $totalItems,
            'total_ecer'  => $totalEcer,
            'details'     => PenerimaanDetailResource::collection($this->whenLoaded('details')),
            'created_at'  => $this->created_at?->toIso8601String(),
            'updated_at'  => $this->updated_at?->toIso8601String(),
        ];
    }
}
