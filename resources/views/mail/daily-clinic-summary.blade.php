<div style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6; max-width: 640px; margin: 0 auto;">
    <div style="text-align: center; padding: 24px;">
        <img src="{{ $clinic['logo'] }}" alt="{{ $clinic['name'] }}" style="max-width: 160px; max-height: 64px;">
        <h1 style="font-size: 22px; margin: 12px 0 0;">{{ __('Résumé quotidien') }} · {{ $dateLabel }}</h1>
        <p>{{ $clinic['name'] }}</p>
    </div>
    <h2 style="font-size: 18px;">{{ __('Rendez-vous par praticien') }}</h2>
    @if ($appointments === [])
        <p>{{ __('Aucun rendez-vous prévu aujourd’hui.') }}</p>
    @else
        <ul>
            @foreach ($appointments as $row)
                <li>
                    <strong>{{ $row['doctor'] }}</strong> · {{ $row['count'] }}
                    {{ trans_choice('rendez-vous|rendez-vous', $row['count']) }}
                    @if ($row['first_appointment_at'])
                        · {{ __('premier rendez-vous à :time', [
                            'time' => \Carbon\Carbon::parse($row['first_appointment_at'], config('app.timezone'))->format('H:i'),
                        ]) }}
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    <p><strong>{{ __('Demandes en ligne en attente') }} :</strong> {{ $pendingOnlineRequests }}</p>
</div>
