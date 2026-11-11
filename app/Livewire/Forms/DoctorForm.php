<?php

namespace App\Livewire\Forms;

use App\Http\Requests\StoreDoctorRequest;
use App\Http\Requests\UpdateDoctorRequest;
use App\Models\Doctor;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

class DoctorForm extends Form
{
    public string $name = '';

    public string $specialty = '';

    public string $email = '';

    public string $phone = '';

    public string $years_of_experience = '';

    public string $bio = '';

    public array $languages = ['fr', 'ar'];

    public bool $is_active = true;

    public ?TemporaryUploadedFile $photo = null;

    public bool $remove_photo = false;

    public function rules(): array
    {
        $request = $this->getComponent()->editingId
            ? new UpdateDoctorRequest
            : new StoreDoctorRequest;

        $requestRules = $request instanceof UpdateDoctorRequest
            ? $request->rulesForDoctor($this->getComponent()->editingId)
            : $request->rules();
        $fields = ['name', 'specialty', 'email', 'phone', 'years_of_experience', 'bio', 'languages', 'languages.*', 'is_active', 'photo', 'remove_photo'];

        return array_intersect_key($requestRules, array_flip($fields));
    }

    public function setDoctor(Doctor $doctor): void
    {
        $this->fill([
            'name' => $doctor->name,
            'specialty' => $doctor->specialty,
            'email' => $doctor->email ?? '',
            'phone' => $doctor->phone ?? '',
            'years_of_experience' => (string) $doctor->years_of_experience,
            'bio' => $doctor->bio ?? '',
            'languages' => $doctor->languages ?? ['fr', 'ar'],
            'is_active' => $doctor->is_active,
        ]);
    }
}
