<?php

namespace App\Console\Commands;

use App\Enums\Weekday;
use App\Mail\DailyClinicSummary;
use App\Models\Appointment;
use App\Models\User;
use App\Services\ClinicHours;
use App\Support\NotificationPreferences;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendDailySummary extends Command
{
    protected $signature = 'clinic:daily-summary';

    protected $description = 'Email the daily clinic schedule summary to opted-in staff';

    public function handle(ClinicHours $hours): int
    {
        $today = Carbon::now(config('app.timezone'));
        if (! $hours->isOpenOn(Weekday::from($today->dayOfWeek))) {
            $this->info(__('The clinic is closed today.'));

            return self::SUCCESS;
        }

        $start = $today->copy()->startOfDay();
        $end = $today->copy()->endOfDay();
        $appointments = Appointment::query()
            ->whereBetween('starts_at', [$start, $end])
            ->with('doctor')
            ->select('doctor_id')
            ->selectRaw('COUNT(*) as appointment_count, MIN(starts_at) as first_appointment_at')
            ->groupBy('doctor_id')
            ->get()
            ->map(static fn ($row): array => [
                'doctor' => $row->doctor?->name ?? __('Unknown doctor'),
                'count' => (int) $row->appointment_count,
                'first_appointment_at' => $row->first_appointment_at,
            ])
            ->all();
        $pendingOnlineRequests = Appointment::query()
            ->where('source', 'online')
            ->where('status', 'pending')
            ->count();

        if ($appointments === [] && $pendingOnlineRequests === 0) {
            $this->info(__('There is nothing to report today.'));

            return self::SUCCESS;
        }

        $recipients = User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'receptionist']))
            ->get()
            ->filter(fn (User $user): bool => $user->wantsMail(NotificationPreferences::DAILY_SUMMARY));

        foreach ($recipients as $recipient) {
            $lockKey = 'notification-mail:'.$recipient->id.':'.NotificationPreferences::DAILY_SUMMARY;
            try {
                if (! Cache::add($lockKey, true, now()->addMinute())) {
                    continue;
                }

                Mail::to($recipient)->send(new DailyClinicSummary(
                    $today->toDateString(),
                    $appointments,
                    $pendingOnlineRequests,
                ));
            } catch (Throwable $exception) {
                Log::error('Daily clinic summary email failed.', [
                    'recipient_id' => $recipient->id,
                    'exception' => $exception,
                ]);
            }
        }

        $this->info(__('Daily clinic summaries processed.'));

        return self::SUCCESS;
    }
}
