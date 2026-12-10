<?php

namespace App\Http\Requests\Api\V1\Item;

use App\Enums\MaterialType;
use App\Enums\UnitEcer;
use App\Enums\UnitUtuh;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->filled('sku')) {
            $merged['sku'] = strtoupper(trim((string) $this->input('sku')));
        }

        if (! $this->has('tipe_material') && $this->has('tipe')) {
            $merged['tipe_material'] = strtoupper(trim((string) $this->input('tipe')));
        } elseif ($this->filled('tipe_material')) {
            $merged['tipe_material'] = strtoupper(trim((string) $this->input('tipe_material')));
        }

        if ($this->filled('satuan_ecer')) {
            $merged['satuan_ecer'] = strtoupper(trim((string) $this->input('satuan_ecer')));
        }

        if ($this->filled('satuan_utuh')) {
            $merged['satuan_utuh'] = strtoupper(trim((string) $this->input('satuan_utuh')));
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        return [
            'sku'           => ['required', 'string', 'max:30', 'alpha_dash', 'unique:m_item,sku'],
            'nama_item'     => ['required', 'string', 'max:150'],
            'tipe_material' => ['required', Rule::in(MaterialType::values())],
            'satuan_ecer'   => ['required', Rule::in(UnitEcer::values())],
            'satuan_utuh'   => ['required', Rule::in(UnitUtuh::values())],
            'pack_standard' => ['required', 'numeric', 'gt:0'],
            'stok_minimum'  => ['sometimes', 'numeric', 'min:0'],
            'is_active'     => ['sometimes', 'boolean'],
        ];
    }
}
