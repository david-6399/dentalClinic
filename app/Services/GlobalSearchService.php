<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class GlobalSearchService
{
    /**
     * @return array<string, list<array{type: string, title: string, subtitle: string, url: string, icon: string}>>
     */
    public function search(string $term, int $limitPerType = 5): array
    {
        $empty = [
            'patients' => [],
            'appointments' => [],
            'doctors' => [],
            'services' => [],
        ];

        $term = trim($term);
        if (mb_strlen($term) < 2 || $limitPerType < 1) {
            return $empty;
        }

        $user = auth()->user();
        if (! $user instanceof User || ! $user->hasAnyRole(['admin', 'receptionist', 'doctor'])) {
            return $empty;
        }

        $patients = $this->searchModels(
            Patient::class,
            ['first_name', 'last_name', 'search_full_name', 'phone', 'search_phone_spaced', 'email'],
            $term,
            $limitPerType,
        );

        if ($patients->isEmpty() && mb_strlen($term) >= 4 && ! str_contains($term, '%') && ! str_contains($term, '_')
        ) {
            $patients = Patient::query()
                ->search($term)
                ->limit($limitPerType)
                ->get();
        }

        $appointments = $this->searchModels(
            Appointment::class,
            [
                'search_patient_name',
                'search_patient_phone',
                'search_patient_phone_spaced',
                'search_doctor_name',
                'search_service_name',
                'status',
                'search_date',
            ],
            $term,
            $limitPerType,
        );
        
        $appointments->load(['patient', 'doctor', 'service']);

        $doctors = $this->searchModels(
            Doctor::class,
            ['name', 'specialty', 'languages'],
            $term,
            $limitPerType,
        );

        $services = $this->searchModels(
            Service::class,
            ['name', 'description'],
            $term,
            $limitPerType,
        );

        return [
            'patients' => $patients->map(fn (Patient $patient): array => [
                'type' => 'patients',
                'title' => $patient->full_name,
                'subtitle' => (string) ($patient->phone ?: $patient->email ?: ''),
                'url' => route('dashboard.patients', ['search' => $term]),
                'icon' => 'user-round',
            ])->all(),
            'appointments' => $appointments->map(fn (Appointment $appointment): array => [
                'type' => 'appointments',
                'title' => $appointment->search_patient_name ?: $appointment->patient?->full_name ?: __('Rendez-vous'),
                'subtitle' => implode(', ', array_filter([
                    $appointment->search_doctor_name ?: $appointment->doctor?->name,
                    $this->formattedAppointmentDate($appointment),
                    $appointment->status,
                ])),
                'url' => route('dashboard.appointments', ['search' => $term]),
                'icon' => 'calendar-days',
            ])->all(),
            'doctors' => $doctors->map(fn (Doctor $doctor): array => [
                'type' => 'doctors',
                'title' => $doctor->name,
                'subtitle' => (string) ($doctor->specialty ?? ''),
                'url' => route('dashboard.doctors', ['search' => $term]),
                'icon' => 'stethoscope',
            ])->all(),
            'services' => $services->map(fn (Service $service): array => [
                'type' => 'services',
                'title' => $service->name,
                'subtitle' => trim($service->duration_minutes.' min · '.(
                    $service->price === null
                        ? __('Sur devis')
                        : number_format($service->price, 0, ',', ' ').' DA'
                )),
                'url' => route('dashboard.services', ['search' => $term]),
                'icon' => 'briefcase-medical',
            ])->all(),
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $columns
     */
    private function searchModels(
        string $modelClass,
        array $columns,
        string $term,
        int $limit,
    ): Collection {
        if (! str_contains($term, '%') && ! str_contains($term, '_')) {
            return $modelClass::search($term)->take($limit)->get();
        }

        /** @var Model $model */
        $model = new $modelClass;
        $query = $modelClass::query()->where(function (Builder $builder) use ($columns, $model, $term): void {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $grammar = $model->getConnection()->getQueryGrammar();

            foreach ($columns as $index => $column) {
                $wrappedColumn = $grammar->wrap($model->qualifyColumn($column));
                $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                $builder->{$method}("{$wrappedColumn} LIKE ? ESCAPE '!'", [$pattern]);
            }
        });

        return $query->limit($limit)->get();
    }

    private function formattedAppointmentDate(Appointment $appointment): string
    {
        if ($appointment->starts_at === null) {
            return '';
        }

        return Carbon::parse($appointment->starts_at)
            ->timezone(config('app.timezone'))
            ->locale('fr')
            ->translatedFormat('d M H:i');
    }
}
