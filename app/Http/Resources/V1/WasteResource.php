<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WasteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => (int) $this->id,
            'no_dokumen' => $this->no_dokumen,
            'tanggal'    => $this->tanggal?->format('Y-m-d'),
            'outlet_id'  => (int) $this->outlet_id,
            'outlet'     => $this->whenLoaded('outlet', fn () => $this->outlet ? [
                'id'          => (int) $this->outlet->id,
                'kode_outlet' => $this->outlet->kode_outlet,
                'nama_outlet' => $this->outlet->nama_outlet,
            ] : null),
            'item_id'    => (int) $this->item_id,
            'item'       => $this->whenLoaded('item', fn () => $this->item ? [
                'id'          => (int) $this->item->id,
                'sku'         => $this->item->sku,
                'nama_item'   => $this->item->nama_item,
                'satuan_ecer' => $this->item->satuan_ecer,
            ] : null),
            'user_id'    => (int) $this->user_id,
            'user'       => $this->whenLoaded('user', fn () => $this->user ? [
                'id'           => (int) $this->user->id,
                'username'     => $this->user->username,
                'nama_lengkap' => $this->user->nama_lengkap,
            ] : null),
            'qty_ecer'   => (float) $this->qty_ecer,
            'alasan'     => $this->alasan,
            'catatan'    => $this->catatan,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
