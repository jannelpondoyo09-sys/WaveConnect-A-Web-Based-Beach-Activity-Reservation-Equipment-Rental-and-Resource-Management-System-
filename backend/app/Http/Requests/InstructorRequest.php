<?php

namespace App\Http\Requests;

use App\Rules\PersonName;
use App\Support\NameParts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstructorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (! $this->hasAny(['first_name', 'middle_name', 'last_name']) && $this->filled('name')) {
            $normalized = NameParts::split((string) $this->input('name'));
        }

        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));
                $normalized[$field] = $value === '' ? null : $value;
            }
        }

        if ($this->has('phone')) {
            $normalized['phone'] = trim((string) $this->input('phone'));
        }

        $this->merge($normalized);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $partial = $this->isMethod('PATCH');

        return [
            'first_name' => [$partial ? 'sometimes' : 'required', 'string', 'min:2', 'max:50', new PersonName],
            'middle_name' => ['sometimes', 'nullable', 'string', 'min:2', 'max:50', new PersonName],
            'last_name' => [$partial ? 'sometimes' : 'required', 'string', 'min:2', 'max:50', new PersonName],
            'suffix' => ['sometimes', 'nullable', Rule::in(['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'qualifications' => ['sometimes', 'nullable', 'string'],
            'specialties' => ['sometimes', 'nullable', 'array'],
            'specialties.*' => ['string', 'max:100'],
            'is_available' => [$partial ? 'sometimes' : 'required', 'boolean'],
        ];
    }
}
