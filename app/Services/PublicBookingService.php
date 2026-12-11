<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use App\Notifications\NewOnlineBooking;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class PublicBookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly DoctorService $doctors,
        private readonly PatientService $patients,
    ) {}

    /**
     * @return array<int, string>
     */
    public function availableDates(Doctor $doctor, Service $service): array
    {
        $dates = [];
        $today = Carbon::now('Africa/Algiers')->startOfDay();
        $maxDays = $this->settings()['max_days_ahead'];

        for ($offset = 0; $offset <= $maxDays; $offset++) {
            $date = $today->copy()->addDays($offset);
            if ($this->slotsFor($doctor, $service, $date) !== []) {
                $dates[] = $date->toDateString();
            }
        }

        return $dates;
    }

    /**
     * @return array<int, string>
     */
    public function slotsFor(Doctor $doctor, Service $service, Carbon $date): array
    {
        $date = $date->copy()->startOfDay();
        $now = Carbon::now('Africa/Algiers');
        $maxDate = $now->copy()->startOfDay()->addDays($this->settings()['max_days_ahead'])->endOfDay();

        if ($date->lt($now->copy()->startOfDay()) || $date->gt($maxDate)) {
            return [];
        }

        $minimumStart = $now->copy()->addHours($this->settings()['min_notice_hours']);
        $slots = $this->availability->getAvailableSlots($doctor, $service, $date);

        return array_values(array_filter($slots, function (string $time) use ($date, $minimumStart): bool {
            $slot = Carbon::parse($date->toDateString().' '.$time, 'Africa/Algiers');

            return $slot->greaterThanOrEqualTo($minimumStart);
        }));
    }

    public function book(array $data): Appointment
    {
        $appointment = DB::transaction(function () use ($data): Appointment {
            $doctor = Doctor::withTrashed()->lockForUpdate()->findOrFail((int) $data['doctor_id']);
            if ($doctor->trashed() || ! $doctor->is_active) {
                throw new DomainException(__('This doctor is not available for online booking.'));
            }

            $service = Service::query()
                ->active()
                ->where('slug', $data['service_slug'])
                ->first();
            if ($service === null) {
                throw new DomainException(__('This service is not available for online booking.'));
            }

            $providesService = $doctor->services()
                ->whereKey($service->id)
                ->where('services.is_active', true)
                ->exists();
            if (! $providesService) {
                throw new DomainException(__('This doctor does not provide the selected service.'));
            }

            $startsAt = Carbon::createFromFormat(
                'Y-m-d H:i',
                $data['appointment_date'].' '.$data['appointment_time'],
                'Africa/Algiers',
            );
            $endsAt = $startsAt->copy()->addMinutes($service->duration_minutes);

            if (! $this->isWithinBookingWindow($startsAt)) {
                throw new DomainException(__('This time is outside the online booking window.'));
            }
            if (! $this->doctors->isWithinSchedule($doctor, $startsAt, $endsAt)) {
                throw new DomainException(__('This doctor does not work at this time.'));
            }

            $this->availability->assertWithinClinicHours($startsAt, $endsAt);
            $this->availability->assertAvailable($doctor->id, $service->id, $startsAt);

            $phone = PhoneNumber::normalize($data['phone']);
            $patient = $this->patients->findByPhone($phone);
            if ($patient === null) {
                $patient = $this->patients->create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'phone' => $phone,
                    'email' => $data['email'] ?? null,
                ]);
            } else {
                $patientData = [];
                foreach (['first_name', 'last_name', 'email'] as $field) {
                    if (blank($patient->{$field}) && filled($data[$field] ?? null)) {
                        $patientData[$field] = $data[$field];
                    }
                }
                if ($patientData !== []) {
                    $patient = $this->patients->update($patient, $patientData);
                }
            }

            $activeLimit = $this->settings()['max_active_per_phone'];
            $activeAppointments = $patient->appointments()
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('starts_at', '>=', Carbon::now('Africa/Algiers'))
                ->count();
            if ($activeAppointments >= $activeLimit) {
                throw new DomainException(__('You already have the maximum number of upcoming appointment requests.'));
            }

            return Appointment::query()->create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'service_id' => $service->id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'source' => 'online',
                'notes' => $data['note'] ?? null,
                'status' => 'pending',
                'created_by' => null,
            ])->load(['patient', 'doctor', 'service']);
        });

        $notification = new NewOnlineBooking($appointment);
        $notifications = app(ClinicNotificationService::class);
        try {
            $notifications->notifyStaff($notification, 'online_booking', [
                'appointment_id' => $appointment->id,
            ]);
        } catch (Throwable $exception) {
            Log::error('Online booking staff notification failed.', [
                'appointment_id' => $appointment->id,
                'exception' => $exception,
            ]);
        }

        try {
            $clinicEmail = ClinicData::mailRecipient();
            $staffEmails = $notifications->staffEmailAddresses();
            if (! in_array(mb_strtolower($clinicEmail), $staffEmails, true)) {
                Notification::route('mail', $clinicEmail)->notify($notification);
            }
        } catch (Throwable $exception) {
            Log::error('Online booking clinic email failed.', [
                'appointment_id' => $appointment->id,
                'exception' => $exception,
            ]);
        }

        return $appointment;
    }

    public function isWithinBookingWindow(Carbon $startsAt): bool
    {
        $now = Carbon::now('Africa/Algiers');

        return $startsAt->greaterThanOrEqualTo($now->copy()->addHours($this->settings()['min_notice_hours']))
            && $startsAt->lessThanOrEqualTo(
                $now->copy()->startOfDay()->addDays($this->settings()['max_days_ahead'])->endOfDay(),
            );
    }

    private function settings(): array
    {
        return ClinicData::all()['booking'];
    }
}
