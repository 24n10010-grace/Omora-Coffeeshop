<?php

namespace App\Http\Requests\Api\V1\Menu;

use App\Models\Menu;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('kode_menu')) {
            $this->merge([
                'kode_menu' => strtoupper(trim((string) $this->input('kode_menu'))),
            ]);
        }
    }

    public function rules(): array
    {
        $kodeMenu = strtoupper((string) $this->route('kode_menu'));
        $menuId = Menu::where('kode_menu', $kodeMenu)->value('id');

        return [
            'kode_menu' => ['sometimes', 'string', 'max:30', 'alpha_dash', Rule::unique('m_menu', 'kode_menu')->ignore($menuId)],
            'nama_menu' => ['sometimes', 'string', 'max:150'],
            'kategori'  => ['sometimes', 'nullable', 'string', 'max:50'],
            'harga'     => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
