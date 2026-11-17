<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'price' => ['nullable', 'integer', 'min:0'],
            'doctor_ids' => ['required', 'array', 'min:1'],
            'doctor_ids.*' => ['required', 'integer', 'exists:doctors,id'],
        ];
    }
}
