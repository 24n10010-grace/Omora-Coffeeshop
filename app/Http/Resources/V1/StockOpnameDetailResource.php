<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockOpnameDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => (int) $this->id,
            'item_id'       => (int) $this->item_id,
            'sku'           => $this->whenLoaded('item', fn () => $this->item?->sku),
            'nama_item'     => $this->whenLoaded('item', fn () => $this->item?->nama_item),
            'pack_standard' => $this->whenLoaded('item', fn () => $this->item ? (float) $this->item->pack_standard : null),
            'sisa_utuh'     => (float) $this->sisa_utuh,
            'sisa_ecer'     => (float) $this->sisa_ecer,
            'total_ecer'    => (float) $this->total_ecer,
            'satuan'        => $this->whenLoaded('item', fn () => $this->item?->satuan_ecer),
        ];
    }
}
