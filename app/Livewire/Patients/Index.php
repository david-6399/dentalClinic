<?php

namespace App\Livewire\Patients;

use App\Livewire\Forms\PatientForm;
use App\Services\PatientService;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public bool $showForm = false;

    public bool $showDeleteConfirmation = false;

    #[Locked]
    public ?string $editingPhone = null;

    #[Locked]
    public ?string $pendingDeletePhone = null;

    #[Locked]
    public string $pendingDeleteName = '';

    public PatientForm $form;

    #[Computed]
    public function paginatedPatients(): LengthAwarePaginator
    {
        return app(PatientService::class)->paginate([
            'search' => $this->search,
            'per_page' => 6,
        ]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateForm(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function editPatient(string $phone, PatientService $patientService): void
    {
        $patient = $patientService->findByPhone($phone);

        abort_if($patient === null, 404);

        $this->resetForm();
        $this->editingPhone = $patient->phone;
        $this->form->setPatient($patient);
        $this->showForm = true;
    }

    public function savePatient(PatientService $patientService): void
    {
        $this->form->normalizePhone();
        $data = $this->form->validate();

        foreach (['email', 'birth_date', 'gender', 'address', 'notes'] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        if ($this->editingPhone === null) {
            $patientService->create($data);
            $message = __('Patient créé avec succès.');
        } else {
            $patient = $patientService->findByPhone($this->editingPhone);

            abort_if($patient === null, 404);

            $patientService->update($patient, $data);
            $message = __('Patient modifié avec succès.');
        }

        $this->closeForm();
        $this->resetPage();
        $this->dispatch('patient-notification', message: $message);
    }

    public function askToDelete(string $phone, PatientService $patientService): void
    {
        $patient = $patientService->findByPhone($phone);

        abort_if($patient === null, 404);

        $this->pendingDeletePhone = $patient->phone;
        $this->pendingDeleteName = $patient->full_name;
        $this->showDeleteConfirmation = true;
    }

    public function deletePatient(PatientService $patientService): void
    {
        if (! $this->showDeleteConfirmation || $this->pendingDeletePhone === null) {
            return;
        }

        $patient = $patientService->findByPhone($this->pendingDeletePhone);

        abort_if($patient === null, 404);

        $patientService->delete($patient);
        $this->closeDeleteConfirmation();
        $this->resetPage();
        $this->dispatch('patient-notification', message: __('Patient supprimé avec succès.'));
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function closeDeleteConfirmation(): void
    {
        $this->showDeleteConfirmation = false;
        $this->pendingDeletePhone = null;
        $this->pendingDeleteName = '';
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->form->reset();
        $this->editingPhone = null;
    }

    public function render(): View
    {
        return view('livewire.patients.index');
    }
}
