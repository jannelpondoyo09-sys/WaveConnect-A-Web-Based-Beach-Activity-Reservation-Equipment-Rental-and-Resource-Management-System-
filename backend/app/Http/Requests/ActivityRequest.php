<?php

namespace App\Http\Requests;

use App\Models\Activity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $activity = $this->route('activity');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('activities', 'name')->ignore($activity instanceof Activity ? $activity->id : null),
            ],
            'type' => ['sometimes', 'string', 'max:80', Rule::in(['surfing', 'skimboarding', 'snorkeling', 'other'])],
            'description' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:65535'],
            'max_participants' => ['required', 'integer', 'min:1', 'max:65535'],
            'image_url' => ['nullable', 'url', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
