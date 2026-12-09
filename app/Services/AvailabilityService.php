<?php

namespace App\Services;

use App\Enums\Weekday;
use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class AvailabilityService
{
    public function __construct(private readonly ClinicHours $clinicHours) {}

    /**
     * @return array<int, string>
     */
    public function getAvailableSlots(
        Doctor $doctor,
        Service $service,
        Carbon $date,
        ?int $exceptAppointmentId = null,
    ): array {
        $localDate = $date->copy()->startOfDay();
        $weekday = Weekday::from($localDate->dayOfWeek);
        $clinicBlocks = $this->clinicHours->blocksFor($weekday);
        
        if ($clinicBlocks === []) {    
            return [];
        }

        $blocks = $doctor->schedules()
            ->where('weekday', $weekday->value)
            ->orderBy('start_time')
            ->get();
        $now = Carbon::now('Africa/Algiers');
        $candidates = [];
        
        foreach ($blocks as $block) {
            $blockStart = Carbon::parse($localDate->format('Y-m-d').' '.$block->start_time, 'Africa/Algiers');
            $blockEnd = Carbon::parse($localDate->format('Y-m-d').' '.$block->end_time, 'Africa/Algiers');

            foreach ($clinicBlocks as $clinicBlock) {
                $clinicStart = Carbon::parse($localDate->format('Y-m-d').' '.$clinicBlock['opens_at'], 'Africa/Algiers');
                $clinicEnd = Carbon::parse($localDate->format('Y-m-d').' '.$clinicBlock['closes_at'], 'Africa/Algiers');
                $slotBlockStart = $blockStart->greaterThan($clinicStart) ? $blockStart : $clinicStart;
                $slotBlockEnd = $blockEnd->lessThan($clinicEnd) ? $blockEnd : $clinicEnd;

                for ($slotStart = $slotBlockStart->copy(); $slotStart->copy()->addMinutes($service->duration_minutes)->lessThanOrEqualTo($slotBlockEnd); $slotStart->addMinutes(15)) {
                    if ($slotStart->lessThan($now)) {
                        continue;
                    }

                    $candidates[] = [
                        'local_start' => $slotStart->copy(),
                        'start' => $slotStart->copy(),
                        'end' => $slotStart->copy()->addMinutes($service->duration_minutes),
                    ];
                }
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
                    $appointmentEnd = $appointment->ends_at
                        ?? $appointment->starts_at->copy()->addMinutes($appointment->service->duration_minutes);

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

    public function isWithinClinicHours(CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        if (! $startsAt->isSameDay($endsAt) || $endsAt->lessThanOrEqualTo($startsAt)) {
            return false;
        }

        return $this->clinicHours->coversBlock(
            Weekday::from($startsAt->dayOfWeek),
            $startsAt->format('H:i'),
            $endsAt->format('H:i'),
        );
    }

    public function assertWithinClinicHours(CarbonInterface $startsAt, CarbonInterface $endsAt): void
    {
        if (! $this->isWithinClinicHours($startsAt, $endsAt)) {
            throw SlotUnavailableException::outsideClinicHours();
        }
    }
}
