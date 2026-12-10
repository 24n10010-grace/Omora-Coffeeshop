<?php

namespace App\Http\Requests\Api\V1\Outlet;

use Illuminate\Foundation\Http\FormRequest;

class StoreOutletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('kode_outlet')) {
            $this->merge([
                'kode_outlet' => strtoupper(trim((string) $this->input('kode_outlet'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'kode_outlet' => ['required', 'string', 'max:20', 'alpha_dash', 'unique:m_outlet,kode_outlet'],
            'nama_outlet' => ['required', 'string', 'max:100'],
            'alamat'      => ['nullable', 'string', 'max:500'],
            'telepon'     => ['nullable', 'string', 'max:20'],
            'is_active'   => ['sometimes', 'boolean'],
        ];
    }
}
