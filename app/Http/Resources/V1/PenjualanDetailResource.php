<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PenjualanDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $qty = (float) $this->qty;
        $harga = (float) $this->harga_satuan;

        return [
            'id'           => (int) $this->id,
            'menu_id'      => (int) $this->menu_id,
            'kode_menu'    => $this->whenLoaded('menu', fn () => $this->menu?->kode_menu),
            'nama_menu'    => $this->whenLoaded('menu', fn () => $this->menu?->nama_menu),
            'kategori'     => $this->whenLoaded('menu', fn () => $this->menu?->kategori),
            'qty'          => $qty,
            'harga_satuan' => $harga,
            'subtotal'     => round($qty * $harga, 2),
        ];
    }
}
