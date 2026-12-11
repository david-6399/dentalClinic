<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Appointment extends Model
{
    use SoftDeletes;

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
