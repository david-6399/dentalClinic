<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use App\Notifications\AppointmentCancelled;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class AppointmentService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly DoctorService $doctors,
    ) {}

    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;
        $doctorId = $filters['doctor_id'] ?? null;
        $source = $filters['source'] ?? null;
        $dateRange = $this->normalizedDateRange(
            $filters['dateFrom'] ?? null,
            $filters['dateTo'] ?? null,
        );
        $weekStart = ($filters['this_week'] ?? false)
            ? Carbon::now(config('app.timezone'))->startOfWeek(app(ClinicHours::class)->weekStartsOn()->value)
            : null;

        $query = Appointment::query()
            ->with([
                'patient',
                'doctor' => fn ($query) => $query->withTrashed()->with('schedules'),
                'service' => fn ($query) => $query->withTrashed(),
            ])
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
<<<<<<< HEAD
            ->when($doctorId !== null && $doctorId !== '', fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->when($source !== null && $source !== '', fn (Builder $query) => $query->where('source', $source));

        if ($dateRange['from'] !== null && $dateRange['to'] !== null) {
            $query->whereBetween('starts_at', [$dateRange['from'], $dateRange['to']]);
        } elseif ($dateRange['from'] !== null) {
            $query->where('starts_at', '>=', $dateRange['from']);
        } elseif ($dateRange['to'] !== null) {
            $query->where('starts_at', '<=', $dateRange['to']);
        }

        if ($weekStart !== null) {
            $query->where('starts_at', '>=', $weekStart)
                ->where('starts_at', '<', $weekStart->copy()->addWeek());
        }

        return $query
=======
            ->when(
                filled($filters['appointment_id'] ?? null),
                fn (Builder $query) => $query->whereKey((int) $filters['appointment_id']),
            )
            ->when($weekStart !== null, fn (Builder $query) => $query
                ->where('starts_at', '>=', $weekStart)
                ->where('starts_at', '<', $weekEnd))
>>>>>>> db
            ->orderBy('starts_at')
            ->paginate(max(1, (int) ($filters['per_page'] ?? 10)));
    }

    /**
     * @return array{from: ?Carbon, to: ?Carbon}
     */
    public function normalizedDateRange(?string $dateFrom, ?string $dateTo): array
    {
        $from = $this->parseFilterDate($dateFrom);
        $to = $this->parseFilterDate($dateTo);

        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from?->startOfDay(),
            'to' => $to?->endOfDay(),
        ];
    }

    public function find(int $id): Appointment
    {
        return Appointment::query()
            ->with([
                'patient',
                'doctor' => fn ($query) => $query->withTrashed()->with('schedules'),
                'service' => fn ($query) => $query->withTrashed(),
            ])
            ->findOrFail($id);
    }

    public function create(array $data): Appointment
    {
        return DB::transaction(function () use ($data): Appointment {
            $startsAt = $this->startsAt($data);
            $doctor = Doctor::query()->with('schedules')->lockForUpdate()->findOrFail($data['doctor_id']);
            $service = Service::query()->findOrFail($data['service_id']);
            $endsAt = $startsAt->copy()->addMinutes($service->duration_minutes);
            $this->assertWithinSchedule($doctor, $startsAt, $endsAt);
            $this->availability->assertWithinClinicHours($startsAt, $endsAt);
            $this->assertDoctorProvidesService((int) $data['doctor_id'], (int) $data['service_id']);
            $this->availability->assertAvailable((int) $data['doctor_id'], (int) $data['service_id'], $startsAt);

            return Appointment::query()->create([
                'patient_id' => $data['patient_id'],
                'doctor_id' => $data['doctor_id'],
                'service_id' => $data['service_id'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'source' => $data['source'],
                'notes' => $data['notes'] ?? null,
                'status' => 'confirmed',
            ])->load(['patient', 'doctor', 'service']);
        });
    }

    public function update(Appointment $appointment, array $data): Appointment
    {
        return DB::transaction(function () use ($appointment, $data): Appointment {
            $startsAt = $this->startsAt($data);
            $doctor = Doctor::query()->with('schedules')->lockForUpdate()->findOrFail($data['doctor_id']);
            $service = Service::query()->findOrFail($data['service_id']);
            $endsAt = $startsAt->copy()->addMinutes($service->duration_minutes);
            $scheduleChanged = ! $appointment->starts_at->equalTo($startsAt)
                || (int) $appointment->doctor_id !== (int) $data['doctor_id']
                || (int) $appointment->service_id !== (int) $data['service_id'];
            if ($scheduleChanged) {
                $this->assertWithinSchedule($doctor, $startsAt, $endsAt);
                $this->availability->assertWithinClinicHours($startsAt, $endsAt);
            }
            $this->assertDoctorProvidesService((int) $data['doctor_id'], (int) $data['service_id']);
            $this->availability->assertAvailable(
                (int) $data['doctor_id'],
                (int) $data['service_id'],
                $startsAt,
                $appointment->id,
            );

            $appointment->fill([
                'patient_id' => $data['patient_id'],
                'doctor_id' => $data['doctor_id'],
                'service_id' => $data['service_id'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'source' => $data['source'],
                'notes' => $data['notes'] ?? null,
            ]);
            $appointment->save();

            return $appointment->load([
                'patient',
                'doctor' => fn ($query) => $query->withTrashed()->with('schedules'),
                'service' => fn ($query) => $query->withTrashed(),
            ]);
        });
    }

    public function changeStatus(Appointment $appointment, string $status, ?string $reason = null): Appointment
    {
        if (! in_array($status, ['confirmed', 'completed', 'cancelled', 'no_show'], true)) {
            throw new InvalidArgumentException('Unsupported appointment status.');
        }

        if ($status === 'cancelled' && trim((string) $reason) === '') {
            throw new InvalidArgumentException('A cancellation reason is required.');
        }

        $previousStatus = $appointment->status;
        DB::transaction(function () use ($appointment, $status, $reason): void {
            $appointment->status = $status;
            $appointment->cancellation_reason = $status === 'cancelled' ? trim((string) $reason) : null;
            $appointment->save();
        });

        $updated = $this->find($appointment->id);
        if ($previousStatus !== $status && in_array($status, ['cancelled', 'no_show'], true)) {
            try {
                app(ClinicNotificationService::class)->notifyStaff(
                    new AppointmentCancelled($updated),
                    'appointment_status_changed',
                    ['appointment_id' => $updated->id],
                );
            } catch (Throwable $exception) {
                Log::error('Appointment status notification failed.', [
                    'appointment_id' => $updated->id,
                    'exception' => $exception,
                ]);
            }
        }

        return $updated;
    }

    public function delete(Appointment $appointment): bool
    {
        return (bool) $appointment->delete();
    }

    private function startsAt(array $data): Carbon
    {
        return Carbon::createFromFormat(
            'Y-m-d H:i',
            $data['appointment_date'].' '.$data['appointment_time'],
            'Africa/Algiers',
        );
    }

    private function parseFilterDate(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
            throw new InvalidArgumentException('Appointment date filters must use the Y-m-d format.');
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value, config('app.timezone'));
        if ($date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Appointment date filters must be valid calendar dates.');
        }

        return $date;
    }

    private function assertWithinSchedule(Doctor $doctor, Carbon $startsAt, Carbon $endsAt): void
    {
        if (! $this->doctors->isWithinSchedule($doctor, $startsAt, $endsAt)) {
            throw new DomainException(__(':name does not work at this time.', ['name' => $doctor->name]));
        }
    }

    private function assertDoctorProvidesService(int $doctorId, int $serviceId): void
    {
        $providesService = Doctor::query()
            ->whereKey($doctorId)
            ->whereHas('services', fn (Builder $query) => $query->whereKey($serviceId)->where('services.is_active', true))
            ->exists();

        if (! $providesService) {
            throw new InvalidArgumentException(__('Ce praticien ne propose pas ce soin.'));
        }
    }
}
