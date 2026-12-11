<div style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 640px; margin: 0 auto;">
    <div style="text-align: center; padding: 24px;">
        <img src="{{ $clinicLogo }}" alt="{{ $clinicName }}" style="max-width: 160px; max-height: 64px;">
        <h1 style="font-size: 22px; margin: 12px 0 0;">{{ __('Nouvelle demande de rendez-vous') }}</h1>
    </div>
    <p>{{ __('Une demande de rendez-vous en ligne a été reçue.') }}</p>
    <p><strong>{{ __('Patient') }} :</strong> {{ $patient->full_name }}</p>
    <p><strong>{{ __('Téléphone') }} :</strong> {{ $patient->phone }}</p>
    <p><strong>{{ __('Soin') }} :</strong> {{ $service->name }}</p>
    <p><strong>{{ __('Praticien') }} :</strong> {{ $doctor->name }}</p>
    <p><strong>{{ __('Date et heure') }} :</strong>
        {{ $appointment->starts_at->locale('fr')->isoFormat('dddd D MMMM YYYY [à] HH:mm') }}
    </p>
    <p><strong>{{ __('Statut') }} :</strong> {{ __('En attente') }}</p>
    <p style="margin-top: 24px;">
        <a href="{{ $appointmentsUrl }}"
            style="background: #2563eb; color: #fff; padding: 12px 18px; border-radius: 6px; text-decoration: none;">
            {{ __('Voir les rendez-vous') }}
        </a>
    </p>
    <p style="margin-top: 32px; color: #6b7280;">{{ $clinicName }}</p>
</div>
