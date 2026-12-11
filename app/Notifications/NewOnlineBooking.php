<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Notifications\Concerns\PreferenceControlledMail;
use App\Services\ClinicData;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOnlineBooking extends Notification
{
    use PreferenceControlledMail;

    public function __construct(public readonly Appointment $appointment) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, NotificationPreferences::ONLINE_BOOKING, true);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appointment = $this->appointment;
        $clinic = ClinicData::all()['clinic'];

        return (new MailMessage)
            ->subject(__('Nouvelle demande de rendez-vous'))
            ->view('mail.notifications.new-online-booking', [
                'clinicName' => $clinic['name'],
                'clinicLogo' => $clinic['logo'],
                'patient' => $appointment->patient,
                'service' => $appointment->service,
                'doctor' => $appointment->doctor,
                'appointment' => $appointment,
                'appointmentsUrl' => route('dashboard.appointments', ['appointment' => $appointment->id]),
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $appointment = $this->appointment;

        return [
            'type' => NotificationPreferences::ONLINE_BOOKING,
            'title' => __('Nouvelle demande de rendez-vous'),
            'body' => __(':patient demande :service avec :doctor le :date à :time.', [
                'patient' => $appointment->patient->full_name,
                'service' => $appointment->service->name,
                'doctor' => $appointment->doctor->name,
                'date' => $appointment->starts_at->locale('fr')->isoFormat('D MMMM YYYY'),
                'time' => $appointment->starts_at->format('H:i'),
            ]),
            'url' => route('dashboard.appointments', ['appointment' => $appointment->id]),
            'icon' => 'calendar-plus',
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'doctor_id' => $appointment->doctor_id,
            'service_id' => $appointment->service_id,
        ];
    }
}
