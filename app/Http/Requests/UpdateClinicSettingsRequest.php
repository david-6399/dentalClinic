<?php

namespace App\Http\Requests;

use App\Enums\Weekday;
use App\Rules\NoOverlappingDoctorSchedules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClinicSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $weekdays = array_map(fn (Weekday $weekday): int => $weekday->value, Weekday::cases());

        return [
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:8', 'regex:/\A[0-9+ ]+\z/'],
            'email' => ['required', 'email', 'max:255'],
            'week_starts_on' => ['required', 'integer', Rule::in($weekdays)],
            'schedules' => ['present', 'array', 'max:42'],
            'schedules.*.weekday' => ['required', 'integer', Rule::in($weekdays)],
            'schedules.*.start_time' => [
                'required',
                'date_format:H:i',
                new NoOverlappingDoctorSchedules,
            ],
            'schedules.*.end_time' => [
                'required',
                'date_format:H:i',
                'after:schedules.*.start_time',
            ],
        ];
    }
}
