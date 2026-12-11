<?php

namespace App\Notifications\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

trait PreferenceControlledMail
{
    protected function channelsFor(
        object $notifiable,
        string $type,
        bool $mailForAnonymous = false,
        bool $mailAllowed = true,
    ): array {
        if (! $notifiable instanceof User) {
            if (! $mailForAnonymous || ! $mailAllowed) {
                return ['database'];
            }

            $recipient = (string) $notifiable->routeNotificationFor('mail');
            if (! $this->claimMailSlot('route:'.hash('sha256', mb_strtolower($recipient)), $type)) {
                return [];
            }

            return ['mail'];
        }

        $channels = ['database'];
        if (! $mailAllowed || ! $notifiable->wantsMail($type)) {
            return $channels;
        }

        if ($this->claimMailSlot('user:'.$notifiable->getKey(), $type)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    private function claimMailSlot(string $recipient, string $type): bool
    {
        try {
            return Cache::add('notification-mail:'.$recipient.':'.$type, true, now()->addMinute());
        } catch (Throwable $exception) {
            Log::warning('Notification email throttling is unavailable.', [
                'notification_type' => $type,
                'exception' => $exception,
            ]);

            return false;
        }
    }
}
