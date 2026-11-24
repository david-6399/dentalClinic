<h1>{{ __('New message from the clinic website') }}</h1>
<p><strong>{{ __('Name') }}:</strong> {{ $visitorName }}</p>
<p><strong>{{ __('Email') }}:</strong> {{ $visitorEmail }}</p>
@if ($visitorPhone)
    <p><strong>{{ __('Phone') }}:</strong> {{ $visitorPhone }}</p>
@endif
<p><strong>{{ __('Message') }}:</strong></p>
<p>{{ $visitorMessage }}</p>
