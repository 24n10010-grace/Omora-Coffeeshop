<?php

namespace App\Http\Requests\Api\V1\Waste;

use Illuminate\Foundation\Http\FormRequest;

class StoreWasteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->filled('no_dokumen')) {
            $merged['no_dokumen'] = strtoupper(trim((string) $this->input('no_dokumen')));
        }

        if ($this->filled('sku')) {
            $merged['sku'] = strtoupper(trim((string) $this->input('sku')));
        }

        if (! $this->has('qty_ecer') && $this->has('qty')) {
            $merged['qty_ecer'] = $this->input('qty');
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        return [
            'no_dokumen' => ['sometimes', 'nullable', 'string', 'max:30', 'unique:t_waste,no_dokumen'],
            'tanggal'    => ['required', 'date'],
            'outlet_id'  => ['required', 'integer', 'exists:m_outlet,id'],
            'sku'        => ['required_without:item_id', 'nullable', 'string', 'exists:m_item,sku'],
            'item_id'    => ['required_without:sku', 'nullable', 'integer', 'exists:m_item,id'],
            'qty_ecer'   => ['required', 'numeric', 'gt:0'],
            'alasan'     => ['required', 'string', 'max:100'],
            'catatan'    => ['nullable', 'string', 'max:1000'],
        ];
    }
}
