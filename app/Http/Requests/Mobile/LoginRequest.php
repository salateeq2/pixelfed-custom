<?php

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email'       => ['required', 'email'],
            'password'    => ['required', 'string'],

            // Human-readable name of the physical device.
            // Used to label the Passport token so the user can see
            // "iPhone 14 Pro" in their active sessions list.
            'device_name' => ['required', 'string', 'max:120'],

            // Optional SHA-256 hash of device fingerprint.
            // Stored in login_attempts for Phase 5 anomaly detection.
            'device_hash' => ['nullable', 'string', 'size:64'],
        ];
    }

    /**
     * Return a JSON error response instead of redirecting.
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
