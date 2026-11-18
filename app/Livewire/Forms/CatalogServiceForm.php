<?php

namespace App\Livewire\Forms;

use App\Http\Requests\StoreServiceRequest;
use App\Http\Requests\UpdateServiceRequest;
use App\Models\Doctor;
use App\Models\Service;
use Livewire\Attributes\Locked;
use Livewire\Form;

class CatalogServiceForm extends Form
{
    #[Locked]
    public ?int $serviceId = null;

    public string $name = '';

    public string $description = '';

    public string $duration_minutes = '30';

    public string $price = '';

    public array $doctor_ids = [];

    public function rules(): array
    {
        return $this->serviceId === null
            ? (new StoreServiceRequest)->rules()
            : (new UpdateServiceRequest)->rules();
    }

    public function messages(): array
    {
        return [
            'doctor_ids.required' => __('Sélectionnez au moins un praticien actif.'),
            'doctor_ids.min' => __('Sélectionnez au moins un praticien actif.'),
            'doctor_ids.*.exists' => __('Chaque praticien sélectionné doit être actif.'),
        ];
    }

    public function setService(Service $service): void
    {
        $this->fill([
            'serviceId' => $service->id,
            'name' => $service->name,
            'description' => $service->description ?? '',
            'duration_minutes' => (string) $service->duration_minutes,
            'price' => $service->price === null ? '' : (string) $service->price,
            'doctor_ids' => Doctor::query()
                ->active()
                ->whereHas('services', fn ($query) => $query->whereKey($service->id))
                ->pluck('doctors.id')
                ->all(),
        ]);
    }
}
