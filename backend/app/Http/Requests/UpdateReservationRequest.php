<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'participants' => ['required', 'integer', 'min:1', 'max:65535'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
