<?php

namespace App\Http\Requests\Api\V1\Item;

use App\Enums\MaterialType;
use App\Enums\UnitEcer;
use App\Enums\UnitUtuh;
use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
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
        $sku = strtoupper((string) $this->route('sku'));
        $itemId = Item::where('sku', $sku)->value('id');

        return [
            'sku'           => ['sometimes', 'string', 'max:30', 'alpha_dash', Rule::unique('m_item', 'sku')->ignore($itemId)],
            'nama_item'     => ['sometimes', 'string', 'max:150'],
            'tipe_material' => ['sometimes', Rule::in(MaterialType::values())],
            'satuan_ecer'   => ['sometimes', Rule::in(UnitEcer::values())],
            'satuan_utuh'   => ['sometimes', Rule::in(UnitUtuh::values())],
            'pack_standard' => ['sometimes', 'numeric', 'gt:0'],
            'stok_minimum'  => ['sometimes', 'numeric', 'min:0'],
            'is_active'     => ['sometimes', 'boolean'],
        ];
    }
}
