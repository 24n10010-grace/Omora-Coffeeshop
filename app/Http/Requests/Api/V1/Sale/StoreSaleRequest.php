<?php

namespace App\Http\Requests\Api\V1\Sale;

use App\Enums\ShiftType;
use App\Enums\TransactionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (! $this->has('items') && $this->has('details')) {
            $merged['items'] = $this->input('details');
        }

        $rawItems = $merged['items'] ?? $this->input('items');
        if (is_array($rawItems)) {
            $merged['items'] = array_map(function ($row) {
                if (! is_array($row)) {
                    return $row;
                }
                if (isset($row['kode_menu'])) {
                    $row['kode_menu'] = strtoupper(trim((string) $row['kode_menu']));
                }

                return $row;
            }, $rawItems);
        }

        if ($this->filled('no_dokumen')) {
            $merged['no_dokumen'] = strtoupper(trim((string) $this->input('no_dokumen')));
        }

        if ($this->filled('shift')) {
            $merged['shift'] = strtolower(trim((string) $this->input('shift')));
        }

        if ($this->filled('status')) {
            $merged['status'] = strtolower(trim((string) $this->input('status')));
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        return [
            'no_dokumen'           => ['sometimes', 'nullable', 'string', 'max:30', 'unique:t_penjualan,no_dokumen'],
            'tanggal'              => ['required', 'date'],
            'outlet_id'            => ['required', 'integer', 'exists:m_outlet,id'],
            'shift'                => ['sometimes', Rule::in(ShiftType::values())],
            'status'               => ['sometimes', Rule::in([TransactionStatus::Draft->value, TransactionStatus::Posted->value])],
            'catatan'              => ['nullable', 'string', 'max:1000'],
            'items'                => ['required', 'array', 'min:1'],
            'items.*.kode_menu'    => ['required_without:items.*.menu_id', 'nullable', 'string', 'exists:m_menu,kode_menu'],
            'items.*.menu_id'      => ['required_without:items.*.kode_menu', 'nullable', 'integer', 'exists:m_menu,id'],
            'items.*.qty'          => ['required', 'numeric', 'gt:0'],
            'items.*.harga_satuan' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ];
    }
}
