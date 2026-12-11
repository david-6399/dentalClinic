<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\PreferenceControlledMail;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentCancelled extends Notification
{
    use PreferenceControlledMail;

    public function __construct(public readonly Appointment $appointment) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, NotificationPreferences::APPOINTMENT_CANCELLED);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Rendez-vous annulé ou manqué'))
            ->line($this->toArray($notifiable)['body'])
            ->action(__('Voir le rendez-vous'), $this->toArray($notifiable)['url']);
    }

    public function toArray(object $notifiable): array
    {
        $appointment = $this->appointment;
        $status = $appointment->status === 'no_show' ? __('marqué absent') : __('annulé');

        return [
            'type' => NotificationPreferences::APPOINTMENT_CANCELLED,
            'title' => __('Rendez-vous :status', ['status' => $status]),
            'body' => __(':patient, :date à :time avec :doctor a été :status.', [
                'patient' => $appointment->patient->full_name,
                'date' => $appointment->starts_at->locale('fr')->isoFormat('D MMMM YYYY'),
                'time' => $appointment->starts_at->format('H:i'),
                'doctor' => $appointment->doctor->name,
                'status' => $status,
            ]),
            'url' => route('dashboard.appointments', ['appointment' => $appointment->id]),
            'icon' => 'calendar-x',
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'doctor_id' => $appointment->doctor_id,
        ];
    }
}
