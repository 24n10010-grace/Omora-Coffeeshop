<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => (int) $this->id,
            'sku'           => $this->sku,
            'nama_item'     => $this->nama_item,
            'tipe_material' => $this->tipe_material,
            'satuan_ecer'   => $this->satuan_ecer,
            'satuan_utuh'   => $this->satuan_utuh,
            'pack_standard' => (float) $this->pack_standard,
            'stok_minimum'  => (float) $this->stok_minimum,
            'is_active'     => (bool) $this->is_active,
            'created_at'    => $this->created_at?->toIso8601String(),
            'updated_at'    => $this->updated_at?->toIso8601String(),
        ];
    }
}
