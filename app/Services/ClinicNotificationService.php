<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

class ClinicNotificationService
{
    /**
     * Deliver synchronously so database notifications exist immediately for the bell.
     * Individual failures are isolated so one recipient cannot prevent other deliveries.
     */
    public function notifyStaff(Notification $notification, string $event, array $context = []): void
    {
        try {
            $recipients = User::query()
                ->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'receptionist']))
                ->get();
        } catch (Throwable $exception) {
            Log::error('Could not load clinic notification recipients.', [
                'event' => $event,
                ...$context,
                'exception' => $exception,
            ]);

            return;
        }

        foreach ($recipients as $recipient) {
            try {
                $recipientNotification = clone $notification;
                $recipientNotification->id = null;
                $recipient->notify($recipientNotification);
            } catch (Throwable $exception) {
                Log::error('Clinic notification delivery failed.', [
                    'event' => $event,
                    'recipient_id' => $recipient->id,
                    ...$context,
                    'exception' => $exception,
                ]);
            }
        }
    }

    public function staffEmailAddresses(): array
    {
        return User::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'receptionist']))
            ->pluck('email')
            ->map(static fn (string $email): string => mb_strtolower($email))
            ->all();
    }
}
