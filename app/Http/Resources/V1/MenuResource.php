<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MenuResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => (int) $this->id,
            'kode_menu'  => $this->kode_menu,
            'nama_menu'  => $this->nama_menu,
            'kategori'   => $this->kategori,
            'harga'      => (float) $this->harga,
            'is_active'  => (bool) $this->is_active,
            'bom'        => BomResource::collection($this->whenLoaded('boms')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
