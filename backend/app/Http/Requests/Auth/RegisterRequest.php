<?php

namespace App\Http\Requests\Auth;

use App\Rules\PersonName;
use App\Rules\PhilippineMobileNumber;
use App\Rules\StrongPassword;
use App\Support\NameParts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = [
            'email' => strtolower(trim((string) $this->input('email'))),
            'phone' => trim((string) $this->input('phone')),
        ];

        if (! $this->hasAny(['first_name', 'middle_name', 'last_name']) && $this->filled('name')) {
            $normalized = [...$normalized, ...NameParts::split((string) $this->input('name'))];
        }

        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));
                $normalized[$field] = $value === '' ? null : $value;
            }
        }

        $this->merge($normalized);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:50', new PersonName],
            'middle_name' => ['nullable', 'string', 'min:2', 'max:50', new PersonName],
            'last_name' => ['required', 'string', 'min:2', 'max:50', new PersonName],
            'suffix' => ['nullable', Rule::in(['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'])],
            'email' => [
                'required',
                'string',
                'regex:/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/',
                'email:rfc,dns',
                'max:254',
                'unique:users,email',
            ],
            'phone' => ['required', 'string', new PhilippineMobileNumber],
            'password' => [
                'required',
                'string',
                new StrongPassword(
                    $this->input('email'),
                    $this->input('first_name'),
                    $this->input('last_name'),
                ),
            ],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.regex' => 'Enter a valid email address.',
            'email.email' => 'Enter a valid email address.',
            'email.unique' => 'An account already uses this email address.',
            'password_confirmation.required' => 'Confirm your password.',
            'password_confirmation.same' => 'Passwords do not match.',
            'suffix.in' => 'Choose a suffix from the list.',
        ];
    }
}
