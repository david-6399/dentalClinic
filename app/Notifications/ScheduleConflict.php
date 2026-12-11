<?php

namespace App\Notifications;

use App\Models\Doctor;
use App\Notifications\Concerns\PreferenceControlledMail;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ScheduleConflict extends Notification
{
    use PreferenceControlledMail;

    public function __construct(
        public readonly Doctor $doctor,
        public readonly int $conflictCount,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, NotificationPreferences::SCHEDULE_CONFLICT);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Conflit avec les horaires du praticien'))
            ->line($this->toArray($notifiable)['body'])
            ->action(__('Voir les rendez-vous'), route('dashboard.appointments'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => NotificationPreferences::SCHEDULE_CONFLICT,
            'title' => __('Conflit d’horaires'),
            'body' => __(':count rendez-vous futurs de :doctor ne correspondent plus à ses nouveaux horaires.', [
                'count' => $this->conflictCount,
                'doctor' => $this->doctor->name,
            ]),
            'url' => route('dashboard.appointments'),
            'icon' => 'calendar-clock',
            'doctor_id' => $this->doctor->id,
            'conflict_count' => $this->conflictCount,
        ];
    }
}
