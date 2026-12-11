<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\PreferenceControlledMail;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Notification;

class AppointmentStartingSoon extends Notification
{
    use PreferenceControlledMail;

    public function __construct(public readonly Appointment $appointment) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, NotificationPreferences::APPOINTMENT_STARTING_SOON, mailAllowed: false);
    }

    public function toArray(object $notifiable): array
    {
        $appointment = $this->appointment;

        return [
            'type' => NotificationPreferences::APPOINTMENT_STARTING_SOON,
            'title' => __('Rendez-vous dans moins de 30 minutes'),
            'body' => __(':patient avec :doctor commence à :time.', [
                'patient' => $appointment->patient->full_name,
                'doctor' => $appointment->doctor->name,
                'time' => $appointment->starts_at->format('H:i'),
            ]),
            'url' => route('dashboard.appointments', ['appointment' => $appointment->id]),
            'icon' => 'clock-3',
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'doctor_id' => $appointment->doctor_id,
        ];
    }
}
