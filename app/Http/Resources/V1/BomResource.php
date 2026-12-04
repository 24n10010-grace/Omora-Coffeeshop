<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => (int) $this->id,
            'menu_id'       => (int) $this->menu_id,
            'item_id'       => (int) $this->item_id,
            'sku'           => $this->whenLoaded('item', fn () => $this->item?->sku),
            'nama_item'     => $this->whenLoaded('item', fn () => $this->item?->nama_item),
            'tipe_material' => $this->whenLoaded('item', fn () => $this->item?->tipe_material),
            'pack_standard' => $this->whenLoaded('item', fn () => $this->item ? (float) $this->item->pack_standard : null),
            'qty_per_porsi' => (float) $this->qty_per_porsi,
            'satuan'        => $this->satuan,
            'created_at'    => $this->created_at?->toIso8601String(),
            'updated_at'    => $this->updated_at?->toIso8601String(),
        ];
    }
}
