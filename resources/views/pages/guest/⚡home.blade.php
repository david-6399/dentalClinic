<?php

use App\Services\PageContent;
use App\Models\Doctor;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function featuredServices()
    {
        return Service::query()
            ->active()
            ->whereHas('doctors', fn (Builder $doctors) => $doctors->active())
            ->with(['doctors' => fn ($doctors) => $doctors->active()->select('doctors.id')])
            ->orderBy('sort_order')
            ->limit(6)
            ->get();
    }

    #[Computed]
    public function featuredDoctors()
    {
        return Doctor::query()
            ->active()
            ->with([
                'media',
                'schedules',
                'services' => fn (BelongsToMany $services) => $services->active(),
            ])
            ->orderBy('sort_order')
            ->limit(4)
            ->get();
    }
};
?>

@php
    $pageContent = PageContent::forPage('home');
    $heroTitleLines = preg_split('/\R/u', $pageContent['hero']['title'], 2);
    $clinic = $c['clinic'];
@endphp

<div>
    <!-- HERO -->
    @if ($pageContent['hero']['enabled'])
    <section class="hero" aria-labelledby="hero-heading">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="hero-overlay" aria-hidden="true"></div>
  <div class="hero-content">
    <div class="hero-left">
      <div class="hero-badge">
        <span class="hero-badge-dot" aria-hidden="true"></span>
        Now Accepting New Patients
      </div>
      <h1 id="hero-heading">{{ $heroTitleLines[0] }}@if (isset($heroTitleLines[1]))<br /><span>{{ $heroTitleLines[1] }}</span>@endif</h1>
      <p>{{ $pageContent['hero']['description'] }}</p>
      <div class="hero-buttons">
        <a href="{{ route('contact', ['tab' => 'booking']) }}" class="btn-primary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          {{ __('Book an appointment') }}
        </a>
        <a href="{{ route('guest.service') }}" class="btn-secondary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/></svg>
          Our Services
        </a>
      </div>
    </div>
    <div class="hero-right">
      <div class="hero-right-card">
      @if ($pageContent['hero_stats']['enabled'])
      <h3>{{ $pageContent['hero_stats']['title'] }}</h3>
      <div class="hero-stat-grid">
        @foreach ($pageContent['hero_stats']['items'] as $item)
          <div class="hero-stat">
            <div class="num">{{ $item['value'] }}{{ $item['suffix'] }}</div>
            <div class="label">{{ $item['title'] }}</div>
          </div>
        @endforeach
      </div>
      @endif
    </div>
    </div>
  </div>
</section>
    @endif

<!-- STATS BAR -->
@if ($pageContent['statistics']['enabled'])
<section class="stats-bar" aria-label="Key statistics">
  <div class="stats-grid">
    @foreach ($pageContent['statistics']['items'] as $index => $item)
      <div class="stat-item reveal {{ $index > 0 ? 'reveal-delay-'.$index : '' }}">
        <div class="stat-num" data-count="{{ $item['value'] }}" data-suffix="{{ $item['suffix'] }}"
            data-decimals="{{ str_contains($item['value'], '.') ? strlen(explode('.', $item['value'])[1]) : 0 }}">0</div>
        <div class="stat-label">{{ $item['title'] }}</div>
      </div>
    @endforeach
  </div>
</section>
@endif

<!-- SERVICES OVERVIEW -->
@if ($pageContent['services']['enabled'])
<section class="section" style="background: var(--bg);" aria-labelledby="services-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">Our Services</div>
      <h2 class="section-title reveal" id="services-heading">{{ $pageContent['services']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['services']['description'] }}</p>
    </div>
    <div class="services-grid">
      @forelse ($this->featuredServices as $index => $service)
        @php
            $hours = intdiv($service->duration_minutes, 60);
            $minutes = $service->duration_minutes % 60;
            $duration = $hours > 0
                ? $hours.' h'.($minutes > 0 ? ' '.$minutes.' min' : '')
                : $minutes.' min';
        @endphp
        <article class="service-card reveal {{ $index % 3 ? 'reveal-delay-'.($index % 3) : '' }}">
          <div class="service-icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8 2 5 5 5 8c0 4 3 6 3 10a2 2 0 0 0 4 0c0-1-.5-2-.5-4s.5-2 .5-4 .5 2 .5 4-.5 3-.5 4a2 2 0 0 0 4 0c0-4 3-6 3-10 0-3-3-6-7-6z"/></svg>
          </div>
          <h3>{{ $service->name }}</h3>
          <p>{{ $service->description }}</p>
          <div class="service-price">
            <span>{{ $service->price === null ? __('Sur devis') : number_format($service->price, 0, ',', ' ').' DA' }}</span>
            <a href="{{ route('contact', ['tab' => 'booking', 'service' => $service->slug]) }}" class="service-price-link">
              {{ __('Book') }} · {{ $duration }}
            </a>
          </div>
        </article>
      @empty
        <p class="col-span-full text-center text-gray-500">{{ __('No services are currently available.') }}</p>
      @endforelse


    </div>
  </div>
</section>
@endif

<!-- WHY CHOOSE US -->
@if ($pageContent['why']['enabled'])
<section class="section" aria-labelledby="why-heading">
  <div class="container">
    <div class="why-grid">
      <div class="why-img reveal-left">
        <img src="https://images.pexels.com/photos/6812509/pexels-photo-6812509.jpeg?auto=compress&cs=tinysrgb&w=900" alt="Modern dental treatment room at Nova Dental Clinic" loading="lazy" />
        <div class="why-img-badge">
          <svg class="icon" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          <div><strong>ISO Certified</strong><span>Sterilization Standards</span></div>
        </div>
      </div>
      <div class="reveal-right">
        <div class="section-tag">Why Choose Us</div>
        <h2 class="section-title" id="why-heading">{!! nl2br(e($pageContent['why']['title'])) !!}</h2>
        <p class="section-subtitle" style="margin-bottom: 36px;">{{ $pageContent['why']['description'] }}</p>
        <div class="why-features">
          <div class="why-feature">
            <div class="why-feature-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg></div>
            <div><h4>Experienced Specialists</h4><p>Our team of 4 certified dentists brings 15+ years of combined expertise across all dental disciplines.</p></div>
          </div>
          <div class="why-feature">
            <div class="why-feature-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg></div>
            <div><h4>Modern Equipment</h4><p>Digital X-rays, laser dentistry, and 3D imaging technology for precise, comfortable treatments.</p></div>
          </div>
          <div class="why-feature">
            <div class="why-feature-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div>
            <div><h4>Sterilized Environment</h4><p>Hospital-grade sterilization protocols ensure a completely safe and hygienic environment at all times.</p></div>
          </div>
          <div class="why-feature">
            <div class="why-feature-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></div>
            <div><h4>Transparent Pricing</h4><p>Clear, upfront pricing with no hidden fees. Treatment plans are discussed and agreed upon before any procedure.</p></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
@endif

<!-- BEFORE / AFTER -->
@if ($pageContent['cases']['enabled'])
<section class="section" style="background: var(--bg);" aria-labelledby="cases-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">Real Results</div>
      <h2 class="section-title reveal" id="cases-heading">{{ $pageContent['cases']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['cases']['description'] }}</p>
    </div>
    <div class="before-after-grid">
      <div class="ba-card reveal">
        <div class="ba-images">
          <div class="ba-img"><img src="{{ asset('images/Capture.JPG') }}" alt="Before teeth whitening" loading="lazy"  /></div>
          <div class="ba-img"><img src="{{ asset('images/Capture2.JPG') }}" alt="After teeth whitening" loading="lazy" /></div>
          <span class="ba-label before">Before</span><span class="ba-label after">After</span>
        </div>
        <div class="ba-info"><h4>Teeth Whitening</h4><p>6 shades brighter in a single session</p></div>
      </div>
      <div class="ba-card reveal reveal-delay-1">
        <div class="ba-images">
          <div class="ba-img"><img src="{{ asset('images/Capture3.JPG') }}" alt="Before dental care" loading="lazy" /></div>
          <div class="ba-img"><img src="{{ asset('images/Capture4.JPG') }}" alt="After dental care" loading="lazy" /></div>
          <span class="ba-label before">Before</span><span class="ba-label after">After</span>
        </div>
        <div class="ba-info"><h4>Dental Implant</h4><p>Natural-looking permanent replacement</p></div>
      </div>
      <div class="ba-card reveal reveal-delay-2">
        <div class="ba-images">
          <div class="ba-img"><img src="https://images.pexels.com/photos/3779709/pexels-photo-3779709.jpeg?auto=compress&cs=tinysrgb&w=400" alt="Before orthodontics" loading="lazy" style="filter:brightness(0.82) saturate(0.5);" /></div>
          <div class="ba-img"><img src="https://images.pexels.com/photos/3779709/pexels-photo-3779709.jpeg?auto=compress&cs=tinysrgb&w=400" alt="After orthodontics" loading="lazy" /></div>
          <span class="ba-label before">Before</span><span class="ba-label after">After</span>
        </div>
        <div class="ba-info"><h4>Orthodontics</h4><p>Perfectly aligned smile achieved in 18 months</p></div>
      </div>
    </div>
  </div>
</section>
@endif

<!-- TEAM -->
@if ($pageContent['team']['enabled'])
<section class="section" aria-labelledby="team-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">Our Team</div>
      <h2 class="section-title reveal" id="team-heading">{{ $pageContent['team']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['team']['description'] }}</p>
    </div>
    <div class="doctors-grid">
      @forelse ($this->featuredDoctors as $index => $doctor)
        @php
            $initials = collect(explode(' ', preg_replace('/^Dr\.?\s*/i', '', $doctor->name)))
                ->filter()
                ->take(2)
                ->map(fn ($part) => mb_substr($part, 0, 1))
                ->join('');
        @endphp
        <article class="doctor-card reveal {{ $index ? 'reveal-delay-'.$index : '' }}">
          <div class="doctor-img">
            @if ($doctor->getFirstMedia('photo'))
              <img src="{{ $doctor->photo_url }}" alt="{{ $doctor->name }}" loading="lazy" />
            @else
              <div class="flex h-full min-h-48 items-center justify-center bg-primary-50 text-3xl font-semibold text-primary-700 dark:bg-primary-950/30 dark:text-primary-200">
                {{ $initials }}
              </div>
            @endif
            <div class="doctor-overlay">
              <a href="{{ route('contact', ['tab' => 'booking', 'doctor' => $doctor->id]) }}">{{ __('Book') }}</a>
            </div>
          </div>
          <div class="doctor-info">
            <span class="doctor-specialty">{{ $doctor->specialty }}</span>
            <h3>{{ $doctor->name }}</h3>
            <p>{{ $doctor->bio }}</p>
            <div class="doctor-years">{{ $doctor->scheduleSummary() }}</div>
          </div>
        </article>
      @empty
        <p class="col-span-full text-center text-gray-500">{{ __('No practitioners are currently available.') }}</p>
      @endforelse


    </div>
    <div style="text-align:center; margin-top:40px;">
      <a href="{{ route('guest.doctor') }}" class="btn-book">{{ __('Meet All Specialists') }} <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg></a>
    </div>
  </div>
</section>
@endif

<!-- TESTIMONIALS -->
@if ($pageContent['testimonials']['enabled'])
<section class="section testimonials-bg" aria-labelledby="testimonials-heading">
  <div class="container">
    <div class="section-header center" style="margin-bottom:48px;">
      <div class="section-tag reveal" style="color:var(--highlight);">Testimonials</div>
      <h2 class="section-title reveal" style="color:var(--white);" id="testimonials-heading">{{ $pageContent['testimonials']['title'] }}</h2>
      <p class="section-subtitle reveal" style="color:var(--white-75);">{{ $pageContent['testimonials']['description'] }}</p>
    </div>
    <div class="testimonials-grid">
      <div class="testimonial-card reveal">
        <div class="testimonial-stars" aria-label="5 out of 5 stars"><span>★</span><span>★</span><span>★</span><span>★</span><span>★</span></div>
        <p class="testimonial-text">"I was terrified of dentists, but the team at Nova made me feel completely at ease. My teeth whitening results are incredible — I can't stop smiling!"</p>
        <div class="testimonial-author">
          <div class="testimonial-avatar" aria-hidden="true">FM</div>
          <div><div class="testimonial-name">Fatima M.</div><div class="testimonial-service">Teeth Whitening</div></div>
        </div>
      </div>
      <div class="testimonial-card reveal reveal-delay-1">
        <div class="testimonial-stars" aria-label="5 out of 5 stars"><span>★</span><span>★</span><span>★</span><span>★</span><span>★</span></div>
        <p class="testimonial-text">"Dr. Benali performed my implant surgery with amazing precision. 6 months later and it looks and feels exactly like my natural tooth. Worth every dinar."</p>
        <div class="testimonial-author">
          <div class="testimonial-avatar" aria-hidden="true">YB</div>
          <div><div class="testimonial-name">Youcef B.</div><div class="testimonial-service">Dental Implants</div></div>
        </div>
      </div>
      <div class="testimonial-card reveal reveal-delay-2">
        <div class="testimonial-stars" aria-label="5 out of 5 stars"><span>★</span><span>★</span><span>★</span><span>★</span><span>★</span></div>
        <p class="testimonial-text">"Took my daughter here and Dr. Karim was so gentle and patient with her. She actually looks forward to her dental visits now. Outstanding pediatric care!"</p>
        <div class="testimonial-author">
          <div class="testimonial-avatar" aria-hidden="true">NR</div>
          <div><div class="testimonial-name">Nadia R.</div><div class="testimonial-service">Pediatric Dentistry</div></div>
        </div>
      </div>
    </div>
  </div>
</section>
@endif

<!-- PATIENT JOURNEY -->
@if ($pageContent['journey']['enabled'])
<section class="section" style="background:var(--bg);" aria-labelledby="journey-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">The Process</div>
      <h2 class="section-title reveal" id="journey-heading">{{ $pageContent['journey']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['journey']['description'] }}</p>
    </div>
    <div class="timeline">
      <div class="timeline-item">
        <div class="timeline-content timeline-content-left reveal-left"><h4>Book Online or Call</h4><p>Choose a convenient time from our available slots. We'll confirm your appointment within 30 minutes.</p></div>
        <div class="timeline-dot" aria-hidden="true">1</div>
        <div style="flex:1;" aria-hidden="true"></div>
      </div>
      <div class="timeline-item">
        <div style="flex:1;" aria-hidden="true"></div>
        <div class="timeline-dot" aria-hidden="true">2</div>
        <div class="timeline-content reveal-right"><h4>Initial Consultation</h4><p>Meet your specialist for a full examination and digital X-rays. We'll create a custom treatment plan aligned with your goals.</p></div>
      </div>
      <div class="timeline-item">
        <div class="timeline-content timeline-content-left reveal-left"><h4>Treatment</h4><p>Receive your treatment in our modern, fully sterilized environment with the latest dental technology.</p></div>
        <div class="timeline-dot" aria-hidden="true">3</div>
        <div style="flex:1;" aria-hidden="true"></div>
      </div>
      <div class="timeline-item">
        <div style="flex:1;" aria-hidden="true"></div>
        <div class="timeline-dot" aria-hidden="true">4</div>
        <div class="timeline-content reveal-right"><h4>Follow-Up Care</h4><p>We schedule a follow-up to ensure optimal healing and answer any questions. Your smile is our commitment.</p></div>
      </div>
    </div>
  </div>
</section>
@endif

<!-- FAQ -->
@if ($pageContent['faq']['enabled'])
<section class="section" aria-labelledby="faq-heading">
  <div class="container">
    <div class="section-header center">
      <div class="section-tag reveal">FAQ</div>
      <h2 class="section-title reveal" id="faq-heading">{{ $pageContent['faq']['title'] }}</h2>
      <p class="section-subtitle reveal">{{ $pageContent['faq']['description'] }}</p>
    </div>
    <div class="faq-list reveal" role="list">
      <div class="faq-item" role="listitem">
        <button class="faq-question" aria-expanded="false">Is teeth whitening painful? <span class="faq-icon" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 5v14M5 12h14"/></svg></span></button>
        <div class="faq-answer"><div class="faq-answer-inner">Professional teeth whitening at Nova Dental is designed to be comfortable. Some patients experience mild sensitivity during or after treatment, which typically subsides within 24-48 hours. We use professional-grade gels with desensitizing agents to minimize any discomfort.</div></div>
      </div>
      <div class="faq-item" role="listitem">
        <button class="faq-question" aria-expanded="false">How long does a dental implant procedure take? <span class="faq-icon" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 5v14M5 12h14"/></svg></span></button>
        <div class="faq-answer"><div class="faq-answer-inner">The implant placement surgery itself takes 1-2 hours per implant. The complete process — from placement to final crown — typically spans 3-6 months, as the implant needs to osseointegrate (fuse with the jawbone) before the crown is placed. We'll outline a detailed timeline during the consultation.</div></div>
      </div>
      <div class="faq-item" role="listitem">
        <button class="faq-question" aria-expanded="false">Are braces suitable for adults? <span class="faq-icon" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 5v14M5 12h14"/></svg></span></button>
        <div class="faq-answer"><div class="faq-answer-inner">Absolutely. Orthodontic treatment is effective at any age as long as your teeth and gums are healthy. Many adults choose clear aligners for a more discreet option. Dr. Meziani will assess your specific bite and alignment needs and recommend the most suitable treatment.</div></div>
      </div>
      <div class="faq-item" role="listitem">
        <button class="faq-question" aria-expanded="false">How often should I visit the dentist? <span class="faq-icon" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 5v14M5 12h14"/></svg></span></button>
        <div class="faq-answer"><div class="faq-answer-inner">We recommend a routine checkup and professional cleaning every 6 months for most patients. Some individuals with higher risk may benefit from visits every 3-4 months. Regular visits allow us to catch and address small problems before they become costly complications.</div></div>
      </div>
      <div class="faq-item" role="listitem">
        <button class="faq-question" aria-expanded="false">What age should children have their first dental visit? <span class="faq-icon" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 5v14M5 12h14"/></svg></span></button>
        <div class="faq-answer"><div class="faq-answer-inner">We recommend a child's first dental visit around their first birthday, or within 6 months after their first tooth appears. Early visits help establish a positive relationship with dental care and allow us to monitor development and provide parents with guidance on brushing and diet.</div></div>
      </div>
    </div>
  </div>
</section>
@endif

<!-- CTA -->
@if ($pageContent['cta']['enabled'])
<section class="cta-section" aria-labelledby="cta-heading">
  <div class="reveal">
    <h2 id="cta-heading">{{ $pageContent['cta']['title'] }}</h2>
    @if ($pageContent['cta']['description'] !== '')
      <p>{{ $pageContent['cta']['description'] }}</p>
    @endif
    <div class="cta-buttons">
      <a href="{{ route('contact', ['tab' => 'booking']) }}" class="btn-white"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg> {{ __('Book an appointment') }}</a>
      <a href="tel:{{ $clinic['phone'] }}" class="btn-outline-white"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.21h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6.08 6.08l.91-.91a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg> {{ __('Call Us Now') }}</a>
    </div>
    <div class="mx-auto mt-6 flex max-w-4xl flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-white/90">
      <span>{{ $clinic['address'] }}</span>
      <a href="tel:{{ $clinic['phone'] }}" class="underline">{{ $clinic['phone'] }}</a>
      <a href="mailto:{{ $clinic['email'] }}" class="underline">{{ $clinic['email'] }}</a>
      <p class="w-full text-center">{{ $clinic['hours_summary'] }}</p>
    </div>
  </div>
</section>
@endif


</div>