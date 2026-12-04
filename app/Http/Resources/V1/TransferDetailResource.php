<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => (int) $this->id,
            'item_id'     => (int) $this->item_id,
            'sku'         => $this->whenLoaded('item', fn () => $this->item?->sku),
            'nama_item'   => $this->whenLoaded('item', fn () => $this->item?->nama_item),
            'satuan_ecer' => $this->whenLoaded('item', fn () => $this->item?->satuan_ecer),
            'qty_ecer'    => (float) $this->qty_ecer,
        ];
    }
}
