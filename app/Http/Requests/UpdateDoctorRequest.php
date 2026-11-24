<?php

namespace App\Http\Requests;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $doctor = $this->route('doctor');
        $doctorId = $doctor instanceof Doctor ? $doctor->id : $doctor;

        return $this->rulesForDoctor($doctorId ? (int) $doctorId : null);
    }

    public function rulesForDoctor(?int $doctorId): array
    {
        $rules = (new StoreDoctorRequest)->rules();
        $rules['email'] = [
            'nullable',
            'email',
            'max:160',
            Rule::unique('doctors', 'email')->ignore($doctorId),
        ];

        return $rules;
    }
}
