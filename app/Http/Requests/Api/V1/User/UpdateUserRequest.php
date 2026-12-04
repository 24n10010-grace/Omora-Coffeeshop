<?php

namespace App\Http\Requests\Api\V1\User;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id ?? $this->route('user');

        return [
            'username'     => ['sometimes', 'string', 'max:50', 'alpha_dash', Rule::unique('m_user', 'username')->ignore($userId)],
            'email'        => ['sometimes', 'email', 'max:150', Rule::unique('m_user', 'email')->ignore($userId)],
            'password'     => ['sometimes', 'nullable', 'string', 'min:8', 'max:100'],
            'nama_lengkap' => ['sometimes', 'string', 'max:100'],
            'role'         => ['sometimes', Rule::in(UserRole::values())],
            'outlet_id'    => ['sometimes', 'nullable', 'integer', 'exists:m_outlet,id'],
            'is_active'    => ['sometimes', 'boolean'],
        ];
    }
}
