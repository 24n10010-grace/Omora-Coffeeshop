<?php

namespace App\Http\Requests\Api\V1\Menu;

use App\Enums\UnitEcer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncBomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawItems = $this->has('items') ? $this->input('items') : $this->input('resep');

        if (is_array($rawItems)) {
            $normalized = array_map(function ($row) {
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

            $this->merge(['items' => $normalized]);
        }
    }

    public function rules(): array
    {
        return [
            'items'                 => ['required', 'array', 'min:1'],
            'items.*.sku'           => ['required', 'string', 'distinct', 'exists:m_item,sku'],
            'items.*.qty_per_porsi' => ['required', 'numeric', 'gt:0'],
            'items.*.satuan'        => ['sometimes', 'nullable', Rule::in(UnitEcer::values())],
        ];
    }
}
