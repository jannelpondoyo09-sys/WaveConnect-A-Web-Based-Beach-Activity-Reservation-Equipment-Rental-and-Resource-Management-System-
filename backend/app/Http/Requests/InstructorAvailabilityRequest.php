<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InstructorAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_time' => ['required_with:end_time', 'date_format:H:i'],
            'end_time' => ['required_with:start_time', 'date_format:H:i', 'after:start_time'],
        ];
    }
}
