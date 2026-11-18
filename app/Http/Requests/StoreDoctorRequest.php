<?php

namespace App\Http\Requests;

use App\Enums\Language;
use App\Enums\Weekday;
use App\Rules\NoOverlappingDoctorSchedules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'specialty' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', Rule::in(Language::values())],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('doctors', 'email')],
            'years_of_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'is_active' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'schedules' => ['nullable', 'array'],
            'schedules.*.weekday' => [
                'required',
                'integer',
                Rule::in(array_map(fn (Weekday $weekday): int => $weekday->value, Weekday::cases())),
            ],
            'schedules.*.start_time' => [
                'required',
                'date_format:H:i',
                new NoOverlappingDoctorSchedules,
            ],
            'schedules.*.end_time' => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
        ];
    }
}
