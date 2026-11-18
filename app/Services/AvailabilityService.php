<?php

namespace App\Services;

use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class AvailabilityService
{
    /**
     * @return array<int, string>
     */
    public function getAvailableSlots(
        Doctor $doctor,
        Service $service,
        Carbon $date,
        ?int $exceptAppointmentId = null,
    ): array {
        $localDate = $date->copy()->setTimezone('Africa/Algiers')->startOfDay();
        $blocks = $doctor->schedules()
            ->where('weekday', $localDate->dayOfWeek)
            ->orderBy('start_time')
            ->get();
        $now = Carbon::now('Africa/Algiers');
        $candidates = [];

        foreach ($blocks as $block) {
            $blockStart = Carbon::parse($localDate->format('Y-m-d').' '.$block->start_time, 'Africa/Algiers');
            $blockEnd = Carbon::parse($localDate->format('Y-m-d').' '.$block->end_time, 'Africa/Algiers');

            for ($slotStart = $blockStart->copy(); $slotStart->copy()->addMinutes($service->duration_minutes)->lessThanOrEqualTo($blockEnd); $slotStart->addMinutes(15)) {
                if ($slotStart->lessThan($now)) {
                    continue;
                }

                $candidates[] = [
                    'local_start' => $slotStart->copy(),
                    'start' => $slotStart->copy()->utc(),
                    'end' => $slotStart->copy()->addMinutes($service->duration_minutes)->utc(),
                ];
            }
        }

        if ($candidates === []) {
            return [];
        }

        $appointments = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->overlapping($candidates[0]['start'], $candidates[array_key_last($candidates)]['end'])
            ->when($exceptAppointmentId, fn (Builder $query) => $query->whereKeyNot($exceptAppointmentId))
            ->with(['service' => fn ($query) => $query->withTrashed()->select('services.id', 'duration_minutes')])
            ->get();

        return array_values(array_map(
            fn (array $candidate): string => $candidate['local_start']->format('H:i'),
            array_filter($candidates, function (array $candidate) use ($appointments): bool {
                foreach ($appointments as $appointment) {
                    $appointmentEnd = $appointment->starts_at
                        ->copy()
                        ->addMinutes($appointment->service->duration_minutes);

                    if ($appointment->starts_at->lt($candidate['end']) && $appointmentEnd->gt($candidate['start'])) {
                        return false;
                    }
                }

                return true;
            }),
        ));
    }

    public function isAvailable(
        int $doctorId,
        int $serviceId,
        CarbonInterface $startsAt,
        ?int $exceptAppointmentId = null,
    ): bool {
        $duration = Service::query()->whereKey($serviceId)->value('duration_minutes');

        if ($duration === null) {
            return false;
        }

        $endsAt = $startsAt->copy()->addMinutes((int) $duration);

        return ! Appointment::query()
            ->where('doctor_id', $doctorId)
            ->overlapping($startsAt, $endsAt)
            ->when($exceptAppointmentId, fn (Builder $query) => $query->whereKeyNot($exceptAppointmentId))
            ->exists();
    }

    public function assertAvailable(
        int $doctorId,
        int $serviceId,
        CarbonInterface $startsAt,
        ?int $exceptAppointmentId = null,
    ): void {
        if (! $this->isAvailable($doctorId, $serviceId, $startsAt, $exceptAppointmentId)) {
            throw SlotUnavailableException::forDoctor();
        }
    }
}
