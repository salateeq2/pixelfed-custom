<?php

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Full display name, optional.
            'name'                  => ['nullable', 'string', 'max:30'],

            // Username: 2-30 chars, letters/numbers/underscores/dots/dashes.
            // Must start and end with alphanumeric.
            'username'              => [
                'required',
                'string',
                'min:2',
                'max:30',
                'unique:users,username',
                'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*[a-zA-Z0-9]$/',
            ],

            'email'                 => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],

            // Allowed roles at registration time: only 'regular'.
            // 'designer' is an intent that queues an upgrade later.
            'role'                  => ['nullable', 'string', 'in:regular,designer'],

            // Human-readable name of the physical device.
            'device_name'           => ['required', 'string', 'max:120'],

            // Optional SHA-256 hash of device fingerprint for Phase 5 binding.
            'device_hash'           => ['nullable', 'string', 'size:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.unique'  => 'That username is already taken.',
            'username.regex'   => 'Username must start and end with a letter or number.',
            'email.unique'     => 'That email address is already registered.',
            'password.min'     => 'Password must be at least 8 characters.',
        ];
    }

    /**
     * Return a JSON error response instead of redirecting.
     * Ensures mobile clients always get machine-readable validation errors.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422)
        );
    }
}
