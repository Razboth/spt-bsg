<?php

namespace App\Http\Requests\Setting;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('app_users', 'email')->ignore($this->route('user')),
            ],
            'password' => 'sometimes|string|min:8|confirmed',
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique('app_users', 'username')->ignore($this->route('user')),
            ],
            'role_id' => 'required',
            'photo' => 'mimes:jpeg,jpg,png|max:2048',
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Nama harus diisi',
            'email.required' => 'Email harus diisi',
            'email.email' => 'Email tidak valid',
            'email.unique' => 'Email sudah terdaftar',
            'password.required' => 'Password harus diisi',
            'password.min' => 'Password minimal 8 karakter',
            'password.confirmed' => 'Password tidak sama',
            'username.required' => 'Username harus diisi',
            'username.max' => 'Username maksimal 50 karakter',
            'username.unique' => 'Username sudah terdaftar',
            'role_id.required' => 'Role harus diisi',
            'photo.mimes' => 'Format file harus jpeg,jpg,png',
            'photo.max' => 'Ukuran file maksimal 2MB',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        if ($this->expectsJson()) {
            $errors = (new ValidationException($validator))->errors();
            throw new HttpResponseException(
                response()->json(['errors' => $errors], 200)
            );
        }

        parent::failedValidation($validator);
    }
}
