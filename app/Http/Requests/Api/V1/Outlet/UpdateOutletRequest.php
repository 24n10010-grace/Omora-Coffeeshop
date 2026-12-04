<?php

namespace App\Http\Requests\Api\V1\Outlet;

use App\Models\Outlet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOutletRequest extends FormRequest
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
        $param = (string) $this->route('outlet');
        $outletId = is_numeric($param)
            ? (int) $param
            : Outlet::where('kode_outlet', strtoupper(trim($param)))->value('id');

        return [
            'kode_outlet' => ['sometimes', 'string', 'max:20', 'alpha_dash', Rule::unique('m_outlet', 'kode_outlet')->ignore($outletId)],
            'nama_outlet' => ['sometimes', 'string', 'max:100'],
            'alamat'      => ['sometimes', 'nullable', 'string', 'max:500'],
            'telepon'     => ['sometimes', 'nullable', 'string', 'max:20'],
            'is_active'   => ['sometimes', 'boolean'],
        ];
    }
}
