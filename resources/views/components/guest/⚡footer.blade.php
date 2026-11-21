<?php

use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    #[Computed]
    public function footerServices()
    {
        return Service::query()
            ->active()
            ->whereHas('doctors', fn (Builder $doctors) => $doctors->active())
            ->orderBy('sort_order')
            ->limit(6)
            ->get(['slug', 'name']);
    }
};
?>

@php
    $clinic = \App\Services\ClinicData::all()['clinic'];
@endphp

<div>
    <!-- FOOTER -->
<footer class="footer" role="contentinfo">
  <div class="footer-grid">
    <div>
      <div class="footer-logo">
        <div class="footer-logo-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--white)" stroke-width="2.5"><path d="M12 2C8 2 5 5 5 8c0 4 3 6 3 10a2 2 0 0 0 4 0c0-1-.5-2-.5-4s.5-2 .5-2 .5 1 .5 2-.5 3-.5 4a2 2 0 0 0 4 0c0-4 3-6 3-10 0-3-3-6-7-6z"/></svg></div>
        <span class="footer-logo-text">Nova <span>Dental</span></span>
      </div>
      <p>Modern Dentistry For Modern Families. Your trusted dental care partner since 2009.</p>
    </div>
    <div>
      <h4>Quick Links</h4>
      <ul>
        <li><a href="{{ route('guest.home') }}">{{ __('Home') }}</a></li>
        <li><a href="{{ route('guest.service') }}">{{ __('Services') }}</a></li>
        <li><a href="{{ route('guest.doctor') }}">{{ __('Our Doctors') }}</a></li>
        <li><a href="{{ route('guest.about') }}">{{ __('About Us') }}</a></li>
        <li><a href="{{ route('contact') }}">{{ __('Contact') }}</a></li>
      </ul>
    </div>
    <div>
      <h4>Our Services</h4>
      <ul>
        @forelse ($this->footerServices as $service)
          <li><a href="{{ route('contact', ['tab' => 'booking', 'service' => $service->slug]) }}">{{ $service->name }}</a></li>
        @empty
          <li><a href="{{ route('guest.service') }}">{{ __('View services') }}</a></li>
        @endforelse
      </ul>
    </div>
    <div>
      <h4>Contact Us</h4>
      <div class="footer-contact-item"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg><span>{{ $clinic['address'] }}</span></div>
      <div class="footer-contact-item"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.21h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6.08 6.08l.91-.91a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg><span>{{ $clinic['phone'] }}</span></div>
      <div class="footer-contact-item"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg><span>{{ $clinic['email'] }}</span></div>
      <div class="footer-contact-item"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg><span>{{ collect($clinic['hours'])->map(fn ($item) => __($item['day']).': '.$item['hours'])->join(' · ') }}</span></div>
    </div>
  </div>
  <div class="footer-bottom">
    <span>&copy; 2024 Nova Dental Clinic. All rights reserved.</span>
    <div style="display:flex;gap:16px;"><a href="#">Privacy Policy</a><a href="#">Terms of Service</a></div>
  </div>
</footer>
</div>