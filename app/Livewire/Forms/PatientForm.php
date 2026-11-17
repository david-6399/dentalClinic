<?php

namespace App\Livewire\Forms;

use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use App\Models\Patient;
use App\Support\PhoneNumber;
use Livewire\Attributes\Locked;
use Livewire\Form;

class PatientForm extends Form
{
    #[Locked]
    public ?int $patientId = null;

    public string $first_name = '';

    public string $last_name = '';

    public string $phone = '';

    public string $email = '';

    public string $birth_date = '';

    public string $gender = '';

    public string $address = '';

    public string $notes = '';

    public function rules(): array
    {
        if ($this->patientId === null) {
            return (new StorePatientRequest)->rules();
        }

        $request = new UpdatePatientRequest;
        $patientId = $this->patientId;
        $request->setRouteResolver(fn () => new class($patientId)
        {
            public function __construct(private readonly int $patientId) {}

            public function parameter(string $key): ?int
            {
                return $key === 'patient' ? $this->patientId : null;
            }
        });

        return $request->rules();
    }

    public function messages(): array
    {
        return [
            'first_name.required' => __('Le prénom est obligatoire.'),
            'last_name.required' => __('Le nom est obligatoire.'),
            'phone.required' => __('Le téléphone est obligatoire.'),
            'phone.unique' => __('Ce numéro est déjà associé à un patient actif.'),
            'email.email' => __('Veuillez saisir une adresse e-mail valide.'),
            'birth_date.date' => __('Veuillez saisir une date de naissance valide.'),
            'birth_date.before_or_equal' => __('La date de naissance ne peut pas être dans le futur.'),
            'gender.enum' => __('Veuillez sélectionner un genre valide.'),
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'first_name' => __('prénom'),
            'last_name' => __('nom'),
            'phone' => __('téléphone'),
            'email' => __('e-mail'),
            'birth_date' => __('date de naissance'),
            'gender' => __('genre'),
            'address' => __('adresse'),
            'notes' => __('notes'),
        ];
    }

    public function normalizePhone(): void
    {
        $this->phone = PhoneNumber::normalize($this->phone);
    }

    public function setPatient(Patient $patient): void
    {
        $this->fill([
            'patientId' => $patient->id,
            'first_name' => $patient->first_name,
            'last_name' => $patient->last_name,
            'phone' => $patient->phone,
            'email' => $patient->email ?? '',
            'birth_date' => $patient->birth_date?->format('Y-m-d') ?? '',
            'gender' => $patient->gender?->value ?? '',
            'address' => $patient->address ?? '',
            'notes' => $patient->notes ?? '',
        ]);
    }
}
