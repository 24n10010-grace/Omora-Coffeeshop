<?php

namespace App\Http\Requests\Api\V1\Supplier;

use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierRequest extends FormRequest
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
        $param = (string) $this->route('supplier');
        $supplierId = is_numeric($param)
            ? (int) $param
            : Supplier::where('kode_supplier', strtoupper(trim($param)))->value('id');

        return [
            'kode_supplier' => ['sometimes', 'string', 'max:20', 'alpha_dash', Rule::unique('m_supplier', 'kode_supplier')->ignore($supplierId)],
            'nama_supplier' => ['sometimes', 'string', 'max:150'],
            'kontak_person' => ['sometimes', 'nullable', 'string', 'max:100'],
            'telepon'       => ['sometimes', 'nullable', 'string', 'max:20'],
            'alamat'        => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active'     => ['sometimes', 'boolean'],
        ];
    }
}
