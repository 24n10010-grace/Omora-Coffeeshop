<?php

namespace App\Http\Requests\Api\V1\User;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username'     => ['required', 'string', 'max:50', 'alpha_dash', 'unique:m_user,username'],
            'email'        => ['required', 'email', 'max:150', 'unique:m_user,email'],
            'password'     => ['required', 'string', 'min:8', 'max:100'],
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'role'         => ['required', Rule::in(UserRole::values())],
            'outlet_id'    => ['nullable', 'integer', 'exists:m_outlet,id'],
            'is_active'    => ['sometimes', 'boolean'],
        ];
    }
}
