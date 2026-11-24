<?php

use App\Services\PageContent;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function publicServices()
    {
        return Service::query()
            ->active()
            ->whereHas('doctors', fn (Builder $doctors) => $doctors->active())
            ->with(['doctors' => fn ($doctors) => $doctors->active()->select('doctors.id', 'doctors.name')])
            ->orderBy('sort_order')
            ->get();
    }

    public function render()
    {
        return $this->view()->layout('layouts::app');
    }
};
?>

@php
    $pageContent = PageContent::forPage('services');
@endphp

<div>

<!-- PAGE HERO -->
@if ($pageContent['hero']['enabled'])
<section class="page-hero" aria-labelledby="page-heading">
  <div class="page-hero-content">
    <nav class="breadcrumb" aria-label="Breadcrumb">
      <a href="{{ route('guest.home') }}">{{ __('Home') }}</a>
      <span class="breadcrumb-sep" aria-hidden="true">/</span>
      <span>Services</span>
    </nav>
    <h1 id="page-heading">{{ $pageContent['hero']['title'] }}</h1>
    <p>{{ $pageContent['hero']['description'] }}</p>
  </div>
</section>
@endif

<!-- SERVICES DETAIL -->
@if ($pageContent['offers']['enabled'])
<section class="section" aria-labelledby="services-detail-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">Full Range of Care</div>
      <h2 class="section-title reveal" id="services-detail-heading">{{ $pageContent['offers']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['offers']['description'] }}</p>
    </div>
    <div class="services-detail-grid">
      @forelse ($this->publicServices as $index => $service)
        @php
            $hours = intdiv($service->duration_minutes, 60);
            $minutes = $service->duration_minutes % 60;
            $duration = $hours > 0
                ? $hours.' h'.($minutes > 0 ? ' '.$minutes.' min' : '')
                : $minutes.' min';
        @endphp
        <article class="service-detail-card reveal {{ $index % 2 ? 'reveal-delay-1' : '' }}">
          <div class="service-icon" aria-hidden="true" style="background:var(--soft-primary);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M12 2C8 2 5 5 5 8c0 4 3 6 3 10a2 2 0 0 0 4 0c0-1-.5-2-.5-4s.5-2 .5-4 .5 2 .5 4-.5 3-.5 4a2 2 0 0 0 4 0c0-4 3-6 3-10 0-3-3-6-7-6z"/></svg>
          </div>
          <h3>{{ $service->name }}</h3>
          <p>{{ $service->description }}</p>
          <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ __('Duration') }}: {{ $duration }}</p>
          <div class="service-detail-price">
            {{ $service->price === null ? __('Sur devis') : number_format($service->price, 0, ',', ' ').' DA' }}
          </div>
          <a href="{{ route('contact', ['tab' => 'booking', 'service' => $service->slug]) }}" class="btn-book">
            {{ __('Book') }}
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M12 5l7-7"/></svg>
          </a>
        </article>
      @empty
        <p class="col-span-full text-center text-gray-500">{{ __('No services are currently available.') }}</p>
      @endforelse


    </div>
  </div>
</section>
@endif

<!-- PROCESS TIMELINE -->
@if ($pageContent['journey']['enabled'])
<section class="section" style="background:var(--bg);" aria-labelledby="process-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">How It Works</div>
      <h2 class="section-title reveal" id="process-heading">{{ $pageContent['journey']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['journey']['description'] }}</p>
    </div>
    <div style="display:grid; grid-template-columns: repeat(4,1fr); gap:24px; margin-top:8px;" class="reveal">
      @foreach ($pageContent['journey']['items'] as $index => $item)
        <div style="text-align:center; padding:24px;">
          <div style="width:56px;height:56px;background:var(--primary);border-radius:50%;display:flex;align-items:center;justify-content:center;color:var(--white);font-size:1.2rem;font-weight:800;margin:0 auto 16px;" aria-hidden="true">{{ $index + 1 }}</div>
          <h4 style="font-size:0.95rem;font-weight:700;color:var(--heading);margin-bottom:8px;">{{ $item['title'] }}</h4>
          <p style="font-size:0.82rem;color:var(--text-light);line-height:1.6;">{{ $item['description'] }}</p>
        </div>
      @endforeach
    </div>
  </div>
</section>
@endif

<!-- CTA -->
@if ($pageContent['cta']['enabled'])
<section class="cta-section" aria-labelledby="cta-heading">
  <div class="reveal">
    <h2 id="cta-heading">{{ $pageContent['cta']['title'] }}</h2>
    <p>{{ $pageContent['cta']['description'] }}</p>
    <div class="cta-buttons">
      <a href="{{ route('contact', ['tab' => 'booking']) }}" class="btn-white"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg> {{ __('Book a Consultation') }}</a>
      <a href="{{ route('guest.doctor') }}" class="btn-outline-white">{{ __('Meet Our Doctors') }}</a>
    </div>
  </div>
</section>
@endif

</div>