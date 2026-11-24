<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'doctor_ids.*' => [
                'required',
                'integer',
                Rule::exists('doctors', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'doctor_ids.required' => __('Sélectionnez au moins un praticien actif.'),
            'doctor_ids.min' => __('Sélectionnez au moins un praticien actif.'),
            'doctor_ids.*.exists' => __('Chaque praticien sélectionné doit être actif.'),
        ];
    }
}
