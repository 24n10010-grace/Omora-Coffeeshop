<?php

namespace App\Http\Requests\Api\V1\Menu;

use App\Enums\UnitEcer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->filled('kode_menu')) {
            $merged['kode_menu'] = strtoupper(trim((string) $this->input('kode_menu')));
        }

        if (! $this->has('items') && $this->has('resep')) {
            $merged['items'] = $this->input('resep');
        }

        $rawItems = $merged['items'] ?? $this->input('items');
        if (is_array($rawItems)) {
            $merged['items'] = array_map(function ($row) {
                if (! is_array($row)) {
                    return $row;
                }
                if (isset($row['sku'])) {
                    $row['sku'] = strtoupper(trim((string) $row['sku']));
                }
                if (isset($row['satuan'])) {
                    $row['satuan'] = strtoupper(trim((string) $row['satuan']));
                }

                return $row;
            }, $rawItems);
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        return [
            'kode_menu'             => ['required', 'string', 'max:30', 'alpha_dash', 'unique:m_menu,kode_menu'],
            'nama_menu'             => ['required', 'string', 'max:150'],
            'kategori'              => ['nullable', 'string', 'max:50'],
            'harga'                 => ['required', 'numeric', 'min:0'],
            'is_active'             => ['sometimes', 'boolean'],
            'items'                 => ['sometimes', 'array'],
            'items.*.sku'           => ['required_with:items', 'string', 'distinct', 'exists:m_item,sku'],
            'items.*.qty_per_porsi' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.satuan'        => ['sometimes', 'nullable', Rule::in(UnitEcer::values())],
        ];
    }
}
