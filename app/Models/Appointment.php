<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\Searchable;

class Appointment extends Model
{
    use Searchable, SoftDeletes;

    protected $fillable = [
        'patient_id',
        'doctor_id',
        'service_id',
        'starts_at',
        'ends_at',
        'created_by',
        'source',
        'notes',
        'status',
        'cancellation_reason',
        
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Appointment $appointment): void {
            $appointment->forceFill($appointment->searchableFields());
        });
    }

    public function toSearchableArray(): array
    {
        return [
            'search_patient_name' => $this->search_patient_name,
            'search_patient_phone' => $this->search_patient_phone,
            'search_patient_phone_spaced' => $this->search_patient_phone_spaced,
            'search_doctor_name' => $this->search_doctor_name,
            'search_service_name' => $this->search_service_name,
            'status' => $this->status,
            'search_date' => $this->search_date,
        ];
    }

    public function refreshSearchableFields(): void
    {
        $this->forceFill($this->searchableFields());
        $this->save();
    }

    private function searchableFields(): array
    {
        $patient = $this->relatedForSearch('patient', Patient::class, $this->patient_id);
        $doctor = $this->relatedForSearch('doctor', Doctor::class, $this->doctor_id);
        $service = $this->relatedForSearch('service', Service::class, $this->service_id);

        return [
            'search_patient_name' => $patient
                ? trim($patient->first_name.' '.$patient->last_name)
                : null,
            'search_patient_phone' => $patient?->phone,
            'search_patient_phone_spaced' => $patient?->search_phone_spaced,
            'search_doctor_name' => $doctor?->name,
            'search_service_name' => $service?->name,
            'search_date' => $this->starts_at
                ? $this->starts_at->copy()->timezone(config('app.timezone'))->locale('fr')->translatedFormat('d M H:i')
                : null,
        ];
    }

    private function relatedForSearch(string $relation, string $modelClass, mixed $id): ?Model
    {
        if ($this->relationLoaded($relation)) {
            $related = $this->getRelation($relation);

            if ($related?->getKey() == $id || ($related === null && $id === null)) {
                return $related;
            }
        }

        return $id === null ? null : $modelClass::withTrashed()->find($id);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term): void {
            $builder->whereHas('patient', function (Builder $patients) use ($term): void {
                $patients->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
            })
                ->orWhereHas('doctor', fn (Builder $doctors) => $doctors->where('name', 'like', "%{$term}%"))
                ->orWhereHas('service', fn (Builder $services) => $services->where('name', 'like', "%{$term}%"));
        });
    }

    public function scopeOverlapping(Builder $query, CarbonInterface $startsAt, CarbonInterface $endsAt): Builder
    {
        $driver = DB::connection()->getDriverName();
        $appointmentEnd = match ($driver) {
            'sqlite' => "COALESCE(appointments.ends_at, datetime(appointments.starts_at, '+' || services.duration_minutes || ' minutes'))",
            'mysql', 'mariadb' => 'COALESCE(appointments.ends_at, DATE_ADD(appointments.starts_at, INTERVAL services.duration_minutes MINUTE))',
            'pgsql' => "COALESCE(appointments.ends_at, appointments.starts_at + (services.duration_minutes * interval '1 minute'))",
            default => throw new \LogicException("Appointment overlap checks are not supported for the [{$driver}] database driver."),
        };

        return $query
            ->whereNotIn('appointments.status', ['cancelled', 'no_show'])
            ->where('appointments.starts_at', '<', $endsAt->format('Y-m-d H:i:s'))
            ->whereExists(fn ($services) => $services
                ->selectRaw('1')
                ->from('services')
                ->whereColumn('services.id', 'appointments.service_id')
                ->whereRaw(
                    "{$appointmentEnd} > ?",
                    [$startsAt->format('Y-m-d H:i:s')],
                ));
    }
}
