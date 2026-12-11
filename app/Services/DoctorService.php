<?php

namespace App\Services;

use App\Enums\DoctorStatus;
use App\Enums\Weekday;
use App\Models\Doctor;
use App\Notifications\ScheduleConflict;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DoctorService
{
    public function optionsForSelect(?int $serviceId = null): Collection
    {
        return Doctor::query()
            ->active()
            ->when(
                $serviceId !== null,
                fn (Builder $query) => $query->whereHas(
                    'services',
                    fn (Builder $services) => $services->whereKey($serviceId)->active(),
                ),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'specialty']);
    }

    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? DoctorStatus::active;
        if (is_string($status)) {
            $status = DoctorStatus::tryFrom($status) ?? DoctorStatus::active;
        }
        if (! $status instanceof DoctorStatus) {
            $status = DoctorStatus::active;
        }

        $query = Doctor::query()
            ->byStatus($status)
            ->with([
                'media',
                'schedules',
                'services' => fn (BelongsToMany $services) => $services->withTrashed(),
            ])
            ->withCount(['appointments' => fn (Builder $appointments) => $appointments->withTrashed()])
            ->when($search !== '', fn (Builder $builder) => $builder->search($search))
            ->orderBy('sort_order')
            ->orderBy('name');

        return $query->paginate((int) ($filters['per_page'] ?? 8));
    }

    public function create(array $data): Doctor
    {
        return DB::transaction(function () use ($data): Doctor {
            // Doctor accounts can be linked here when doctors get their own login.
            $data['user_id'] = null;
            $data['sort_order'] ??= (Doctor::max('sort_order') ?? 0) + 1;
            $data['languages'] ??= ['fr', 'ar'];
            $data['years_of_experience'] ??= 0;

            $doctor = Doctor::query()->create($this->prepareData($data));
            $this->handlePhoto($doctor, $data);
            if (array_key_exists('schedules', $data)) {
                $this->syncSchedules($doctor, $data['schedules'] ?? []);
            }

            return $doctor->fresh(['schedules']);
        });
    }

    public function update(Doctor $doctor, array $data): Doctor
    {
        $previousSchedules = $doctor->schedules()->get()
            ->map(fn ($schedule): array => [
                'weekday' => $schedule->weekday->value,
                'start_time' => substr($schedule->start_time, 0, 5),
                'end_time' => substr($schedule->end_time, 0, 5),
            ])
            ->sortBy(fn (array $schedule): string => implode(':', $schedule))
            ->values()
            ->all();

        $updatedDoctor = DB::transaction(function () use ($doctor, $data): Doctor {
            $doctor->fill($this->prepareData($data));
            $doctor->save();
            $this->handlePhoto($doctor, $data);
            if (array_key_exists('schedules', $data)) {
                $this->syncSchedules($doctor, $data['schedules'] ?? []);
            }

            return $doctor->fresh(['schedules']);
        });

        $updatedSchedules = $updatedDoctor->schedules
            ->map(fn ($schedule): array => [
                'weekday' => $schedule->weekday->value,
                'start_time' => substr($schedule->start_time, 0, 5),
                'end_time' => substr($schedule->end_time, 0, 5),
            ])
            ->sortBy(fn (array $schedule): string => implode(':', $schedule))
            ->values()
            ->all();

        if ($previousSchedules !== $updatedSchedules) {
            $this->notifyScheduleConflicts($updatedDoctor);
        }

        return $updatedDoctor;
    }

    private function notifyScheduleConflicts(Doctor $doctor): void
    {
        try {
            $appointments = $doctor->appointments()
                ->where('starts_at', '>=', Carbon::now(config('app.timezone')))
                ->whereNotIn('status', ['cancelled', 'no_show'])
                ->with(['service' => fn ($query) => $query->withTrashed()])
                ->get();
            $conflictCount = $appointments->filter(function ($appointment) use ($doctor): bool {
                if ($appointment->service === null) {
                    return false;
                }

                $end = $appointment->ends_at
                    ?? $appointment->starts_at->copy()->addMinutes($appointment->service->duration_minutes);

                return ! $this->isWithinSchedule($doctor, $appointment->starts_at, $end);
            })->count();

            if ($conflictCount > 0) {
                app(ClinicNotificationService::class)->notifyStaff(
                    new ScheduleConflict($doctor, $conflictCount),
                    'schedule_conflict',
                    ['doctor_id' => $doctor->id],
                );
            }
        } catch (Throwable $exception) {
            Log::error('Could not notify clinic about doctor schedule conflicts.', [
                'doctor_id' => $doctor->id,
                'exception' => $exception,
            ]);
        }
    }

    public function syncSchedules(Doctor $doctor, array $schedules): void
    {
        DB::transaction(function () use ($doctor, $schedules): void {
            $doctor->schedules()->delete();
            $doctor->schedules()->createMany(array_map(
                fn (array $schedule): array => [
                    'weekday' => (int) $schedule['weekday'],
                    'start_time' => $schedule['start_time'],
                    'end_time' => $schedule['end_time'],
                ],
                $schedules,
            ));
        });
    }

    public function isWithinSchedule(Doctor $doctor, Carbon $start, Carbon $end): bool
    {
        if ($end->lessThanOrEqualTo($start)) {
            return false;
        }

        $startInAlgiers = $start->copy();
        $endInAlgiers = $end->copy();

        if (! $startInAlgiers->isSameDay($endInAlgiers)) {
            return false;
        }

        $weekday = Weekday::from($startInAlgiers->dayOfWeek);

        $schedules = $doctor->relationLoaded('schedules')
            ? $doctor->schedules
            : $doctor->schedules()->get();

        return $schedules->contains(fn ($schedule): bool => $schedule->weekday->value === $weekday->value
            && $schedule->start_time <= $startInAlgiers->format('H:i:s')
            && $schedule->end_time >= $endInAlgiers->format('H:i:s'));
    }

    public function toggleActive(Doctor $doctor): Doctor
    {
        $doctor->is_active = ! $doctor->is_active;
        $doctor->save();

        return $doctor->fresh();
    }

    public function delete(Doctor $doctor): bool
    {
        return DB::transaction(function () use ($doctor): bool {
            $doctor->is_active = false;
            $doctor->save();

            return (bool) $doctor->delete();
        });
    }

    public function restore(int $id): Doctor
    {
        return DB::transaction(function () use ($id): Doctor {
            $doctor = Doctor::withTrashed()->findOrFail($id);
            $doctor->restore();
            $doctor->is_active = true;
            $doctor->save();

            return $doctor->fresh();
        });
    }

    public function forceDelete(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $doctor = Doctor::withTrashed()->findOrFail($id);

            if ($doctor->appointments()->withTrashed()->exists()) {
                throw new DomainException('This doctor has appointment history and cannot be permanently deleted.');
            }

            $doctor->services()->detach();

            return (bool) $doctor->forceDelete();
        });
    }

    protected function prepareData(array $data): array
    {
        $allowed = Arr::except($data, ['photo', 'remove_photo', 'schedules']);
        $allowed['user_id'] = null;

        if (isset($allowed['languages']) && is_string($allowed['languages'])) {
            $allowed['languages'] = json_decode($allowed['languages'], true) ?? [];
        }

        if (array_key_exists('is_active', $allowed)) {
            $allowed['is_active'] = (bool) $allowed['is_active'];
        }

        if (array_key_exists('sort_order', $allowed)) {
            $allowed['sort_order'] = (int) $allowed['sort_order'];
        }

        return $allowed;
    }

    protected function handlePhoto(Doctor $doctor, array $data): void
    {
        $removePhoto = filter_var($data['remove_photo'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($removePhoto) {
            $doctor->clearMediaCollection('photo');

            return;
        }

        if (isset($data['photo']) && $data['photo'] instanceof UploadedFile) {
            $doctor->addMedia($data['photo'])->toMediaCollection('photo');
        }
    }
}
