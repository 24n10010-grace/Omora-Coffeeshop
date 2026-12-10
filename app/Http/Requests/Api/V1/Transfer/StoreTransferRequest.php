<?php

namespace App\Http\Requests\Api\V1\Transfer;

use App\Enums\TransactionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransferRequest extends FormRequest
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
                if (isset($row['sku'])) {
                    $row['sku'] = strtoupper(trim((string) $row['sku']));
                }
                if (! isset($row['qty_ecer']) && isset($row['qty'])) {
                    $row['qty_ecer'] = $row['qty'];
                }

                return $row;
            }, $rawItems);
        }

        if ($this->filled('no_dokumen')) {
            $merged['no_dokumen'] = strtoupper(trim((string) $this->input('no_dokumen')));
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
            'no_dokumen'       => ['sometimes', 'nullable', 'string', 'max:30', 'unique:t_transfer,no_dokumen'],
            'tanggal'          => ['required', 'date'],
            'outlet_asal_id'   => ['required', 'integer', 'exists:m_outlet,id'],
            'outlet_tujuan_id' => ['required', 'integer', 'exists:m_outlet,id', 'different:outlet_asal_id'],
            'status'           => ['sometimes', Rule::in([TransactionStatus::Draft->value, TransactionStatus::Posted->value])],
            'catatan'          => ['nullable', 'string', 'max:1000'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.sku'      => ['required_without:items.*.item_id', 'nullable', 'string', 'exists:m_item,sku'],
            'items.*.item_id'  => ['required_without:items.*.sku', 'nullable', 'integer', 'exists:m_item,id'],
            'items.*.qty_ecer' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
