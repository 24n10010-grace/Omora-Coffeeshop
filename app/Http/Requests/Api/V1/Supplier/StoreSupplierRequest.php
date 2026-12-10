<?php

namespace App\Http\Requests\Api\V1\Supplier;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('kode_supplier')) {
            $this->merge([
                'kode_supplier' => strtoupper(trim((string) $this->input('kode_supplier'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'kode_supplier' => ['required', 'string', 'max:20', 'alpha_dash', 'unique:m_supplier,kode_supplier'],
            'nama_supplier' => ['required', 'string', 'max:150'],
            'kontak_person' => ['nullable', 'string', 'max:100'],
            'telepon'       => ['nullable', 'string', 'max:20'],
            'alamat'        => ['nullable', 'string', 'max:500'],
            'is_active'     => ['sometimes', 'boolean'],
        ];
    }
}
