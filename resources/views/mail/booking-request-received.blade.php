<h1>{{ __('New online appointment request') }}</h1>
<p><strong>{{ __('Patient') }}:</strong> {{ $appointment->patient->full_name }}</p>
<p><strong>{{ __('Phone') }}:</strong> {{ $appointment->patient->phone }}</p>
<p><strong>{{ __('Service') }}:</strong> {{ $appointment->service->name }}</p>
<p><strong>{{ __('Doctor') }}:</strong> {{ $appointment->doctor->name }}</p>
<p><strong>{{ __('Date and time') }}:</strong>
    {{ $appointment->starts_at->copy()->setTimezone('Africa/Algiers')->format('l, d F Y H:i') }}
</p>
<p><a href="{{ route('dashboard.appointments') }}">{{ __('Open appointments dashboard') }}</a></p>
