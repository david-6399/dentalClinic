<?php

namespace App\Services;

use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\Service;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class AvailabilityService
{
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
        $earliestConflictingStart = $startsAt->copy()->subMinutes(480);

        $appointments = Appointment::query()
            ->with('service:id,duration_minutes')
            ->where('doctor_id', $doctorId)
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($exceptAppointmentId, fn (Builder $query) => $query->whereKeyNot($exceptAppointmentId))
            ->where('starts_at', '<', $endsAt)
            ->where('starts_at', '>', $earliestConflictingStart)
            ->get();

        foreach ($appointments as $appointment) {
            $appointmentEndsAt = $appointment->starts_at->copy()->addMinutes($appointment->service->duration_minutes);

            if ($appointmentEndsAt->gt($startsAt)) {
                return false;
            }
        }

        return true;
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
