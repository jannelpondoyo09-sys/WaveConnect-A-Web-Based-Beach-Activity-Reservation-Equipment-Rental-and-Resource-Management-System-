<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RepairEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', Rule::in(['damaged', 'under_maintenance'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
