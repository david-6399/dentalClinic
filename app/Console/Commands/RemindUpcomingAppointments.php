<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Notifications\AppointmentStartingSoon;
use App\Services\ClinicNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RemindUpcomingAppointments extends Command
{
    protected $signature = 'clinic:remind-upcoming';

    protected $description = 'Notify clinic staff about appointments starting within 30 minutes';

    public function handle(ClinicNotificationService $notifications): int
    {
        $now = Carbon::now(config('app.timezone'));
        $appointments = Appointment::query()
            ->whereBetween('starts_at', [$now, $now->copy()->addMinutes(30)])
            ->whereNull('reminded_at')
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->with(['patient', 'doctor'])
            ->get();

        foreach ($appointments as $appointment) {
            $claimed = Appointment::query()
                ->whereKey($appointment->id)
                ->whereNull('reminded_at')
                ->update(['reminded_at' => $now]);

            if ($claimed === 0) {
                continue;
            }

            try {
                $notifications->notifyStaff(
                    new AppointmentStartingSoon($appointment),
                    'appointment_starting_soon',
                    ['appointment_id' => $appointment->id],
                );
            } catch (Throwable $exception) {
                Log::error('Upcoming appointment reminder failed.', [
                    'appointment_id' => $appointment->id,
                    'exception' => $exception,
                ]);
            }
        }

        $this->info(__('Upcoming appointment reminders processed.'));

        return self::SUCCESS;
    }
}
