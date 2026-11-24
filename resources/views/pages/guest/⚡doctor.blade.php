<?php

use App\Models\Doctor;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Services\PageContent;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function publicDoctors()
    {
        return Doctor::query()
            ->active()
            ->with([
                'media',
                'schedules',
                'services' => fn (BelongsToMany $services) => $services->active(),
            ])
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
    $pageContent = PageContent::forPage('doctors');
@endphp

<div>

<!-- PAGE HERO -->
@if ($pageContent['hero']['enabled'])
<section class="page-hero" aria-labelledby="page-heading">
  <div class="page-hero-content">
    <nav class="breadcrumb" aria-label="Breadcrumb">
      <a href="{{ route('guest.home') }}">{{ __('Home') }}</a>
      <span class="breadcrumb-sep" aria-hidden="true">/</span>
      <span>Doctors</span>
    </nav>
    <h1 id="page-heading">{{ $pageContent['hero']['title'] }}</h1>
    <p>{{ $pageContent['hero']['description'] }}</p>
  </div>
</section>
@endif

<!-- DOCTORS GRID -->
@if ($pageContent['team']['enabled'])
<section class="section" aria-labelledby="team-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">Our Medical Team</div>
      <h2 class="section-title reveal" id="team-heading">{{ $pageContent['team']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['team']['description'] }}</p>
    </div>
    <div class="doctors-full-grid">
      @forelse ($this->publicDoctors as $index => $doctor)
        @php
            $initials = collect(explode(' ', preg_replace('/^Dr\.?\s*/i', '', $doctor->name)))
                ->filter()
                ->take(2)
                ->map(fn ($part) => mb_substr($part, 0, 1))
                ->join('');
            $languageLabels = ['fr' => __('French'), 'ar' => __('Arabic'), 'en' => __('English')];
        @endphp
        <article class="doctor-full-card reveal {{ $index % 2 ? 'reveal-delay-1' : '' }}">
          <div class="doctor-full-img">
            @if ($doctor->getFirstMedia('photo'))
              <img src="{{ $doctor->photo_url }}" alt="{{ $doctor->name }}" loading="lazy" />
            @else
              <div class="flex h-full min-h-56 items-center justify-center bg-primary-50 text-4xl font-semibold text-primary-700 dark:bg-primary-950/30 dark:text-primary-200" aria-label="{{ $doctor->name }}">
                {{ $initials }}
              </div>
            @endif
          </div>
          <div class="doctor-full-info">
            <span class="specialty-badge">{{ $doctor->specialty }}</span>
            <h3>{{ $doctor->name }}</h3>
            <p>{{ $doctor->bio }}</p>
            <div class="doctor-skills">
              @forelse ($doctor->services as $service)
                <span class="skill-tag">{{ $service->name }}</span>
              @empty
                <span class="text-sm text-gray-500">{{ __('No services listed.') }}</span>
              @endforelse
            </div>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
              {{ __('Languages') }}: {{ collect($doctor->languages ?? [])->map(fn ($language) => $languageLabels[$language] ?? $language)->join(', ') }}
            </p>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
              {{ __('Schedule') }}: {{ $doctor->scheduleSummary() }}
            </p>
            <a href="{{ route('contact', ['tab' => 'booking', 'doctor' => $doctor->id]) }}" class="btn-book mt-4">
              {{ __('Book with this doctor') }}
            </a>
          </div>
        </article>
      @empty
        <p class="col-span-full text-center text-gray-500">{{ __('No practitioners are currently available.') }}</p>
      @endforelse


    </div>
  </div>
</section>
@endif

<!-- TEAM VALUES -->
@if ($pageContent['values']['enabled'])
<section class="section" style="background:var(--bg);" aria-labelledby="values-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">Our Commitment</div>
      <h2 class="section-title reveal" id="values-heading">{{ $pageContent['values']['title'] }}</h2>
      @if ($pageContent['values']['description'] !== '')
        <p class="section-subtitle reveal">{{ $pageContent['values']['description'] }}</p>
      @endif
    </div>
    @php
      $commitmentStyles = [
        ['background' => 'var(--soft-primary)', 'color' => 'var(--primary)'],
        ['background' => 'var(--soft-accent)', 'color' => 'var(--accent)'],
        ['background' => 'var(--success-bg)', 'color' => 'var(--success)'],
        ['background' => 'var(--soft-rose)', 'color' => 'var(--rose)'],
      ];
    @endphp
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:24px;" class="reveal">
      @foreach ($pageContent['values']['items'] as $index => $item)
        @php
          $cardStyle = $commitmentStyles[$index % count($commitmentStyles)];
        @endphp
        <div style="text-align:center;padding:28px 20px;background:var(--white);border-radius:16px;border:1px solid var(--border);">
          <div  style="width:48px;height:48px;background: color-mix(in srgb, {{ $item['icon_color'] ?? '#3B82F6' }} 10%, transparent);border-radius:12px;display:flex;align-items:center;color:{{ $item['icon_color'] ?? '#' }};justify-content:center;margin:0 auto 14px;" aria-hidden="true">
            <x-heroicon :name="$item['icon'] ?? 'sparkles'" class="h-6 w-6 " />
          </div>
          <h4 style="font-size:0.9rem;font-weight:700;color:var(--heading);margin-bottom:6px;">{{ $item['title'] }}</h4>
          <p style="font-size:0.8rem;color:var(--text-light);line-height:1.6;">{{ $item['description'] }}</p>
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
      <a href="{{ route('contact', ['tab' => 'booking']) }}" class="btn-white"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg> {{ __('Book Appointment') }}</a>
      <a href="{{ route('guest.service') }}" class="btn-outline-white">{{ __('Our Services') }}</a>
    </div>
  </div>
</section>
@endif
</div>