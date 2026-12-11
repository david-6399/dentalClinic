<?php

use App\Exceptions\SlotUnavailableException;
use App\Livewire\Forms\ContactMessageForm;
use App\Livewire\Forms\PublicBookingForm;
use App\Mail\ClinicContactMessage;
use App\Models\Doctor;
use App\Models\Service;
use App\Notifications\NewContactMessage;
use App\Services\ClinicData;
use App\Services\ClinicNotificationService;
use App\Services\DoctorService;
use App\Services\PageContent;
use App\Services\PublicBookingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component
{
    public ContactMessageForm $contactForm;

    public PublicBookingForm $bookingForm;

    #[Url(except: 'message')]
    public string $tab = 'message';

    #[Url(except: '')]
    public string $service = '';

    #[Url(except: '')]
    public string $doctor = '';

    public string $notice = '';

    public ?array $confirmation = null;

    public function mount(): void
    {
        $query = request()->query();
        $hasBookingSelection = filled($query['service'] ?? null) || filled($query['doctor'] ?? null);
        $this->tab = ($query['tab'] ?? $this->tab) === 'booking' || $hasBookingSelection
            ? 'booking'
            : 'message';
        if (! in_array($this->tab, ['message', 'booking'], true)) {
            $this->tab = 'message';
        }

        $selectedService = Service::query()
            ->active()
            ->where('slug', $this->service)
            ->whereHas('doctors', fn ($query) => $query->active())
            ->first();

        if ($selectedService === null) {
            $this->service = '';
        } else {
            $this->bookingForm->service_slug = $selectedService->slug;
        }

        $selectedDoctor = Doctor::query()->active()->find((int) $this->doctor);
        if ($selectedDoctor !== null && $selectedService !== null
            && ! $selectedDoctor->services()->whereKey($selectedService->id)->exists()) {
            $selectedDoctor = null;
        }

        if ($selectedDoctor !== null && $selectedService === null) {
            $selectedService = $selectedDoctor->services()
                ->active()
                ->whereHas('doctors', fn ($query) => $query->active())
                ->orderBy('sort_order')
                ->first();
            if ($selectedService === null) {
                $selectedDoctor = null;
                $this->doctor = '';
            } else {
                $this->service = $selectedService->slug;
                $this->bookingForm->service_slug = $selectedService->slug;
            }
        } elseif ($selectedDoctor === null) {
            $this->doctor = '';
        }

        if ($selectedDoctor !== null) {
            $this->bookingForm->doctor_id = (string) $selectedDoctor->id;
        }

        $this->bookingForm->appointment_date = Carbon::now('Africa/Algiers')->toDateString();
    }

    #[Computed]
    public function serviceOptions(): array
    {
        return Service::query()
            ->active()
            ->whereHas('doctors', fn ($query) => $query->active())
            ->with(['doctors' => fn ($query) => $query->active()->select('doctors.id')])
            ->orderBy('sort_order')
            ->get(['id', 'slug', 'name', 'duration_minutes', 'price'])
            ->all();
    }

    #[Computed]
    public function doctorOptions()
    {
        if ($this->service === '') {
            return collect();
        }

        $service = Service::query()->active()->where('slug', $this->service)->first();
        if ($service === null) {
            return collect();
        }

        return app(DoctorService::class)->optionsForSelect($service->id);
    }

    #[Computed]
    public function availableDates(): array
    {
        [$doctor, $service] = $this->selectedBookingModels();

        return $doctor === null || $service === null
            ? []
            : app(PublicBookingService::class)->availableDates($doctor, $service);
    }

    #[Computed]
    public function availableSlots(): array
    {
        [$doctor, $service] = $this->selectedBookingModels();
        if ($doctor === null || $service === null || $this->bookingForm->appointment_date === '') {
            return [];
        }

        return app(PublicBookingService::class)->slotsFor(
            $doctor,
            $service,
            Carbon::parse($this->bookingForm->appointment_date, 'Africa/Algiers'),
        );
    }

    #[Computed]
    public function nextAvailableDate(): ?string
    {
        foreach ($this->availableDates as $date) {
            if ($date > $this->bookingForm->appointment_date) {
                return Carbon::parse($date, 'Africa/Algiers')->translatedFormat('l d/m');
            }
        }

        return null;
    }

    public function updatedService(): void
    {
        $this->bookingForm->service_slug = $this->service;
        $this->doctor = '';
        $this->bookingForm->doctor_id = '';
        $this->bookingForm->appointment_time = '';
        $this->bookingForm->appointment_date = '';
        $this->resetValidation();
        unset($this->doctorOptions, $this->availableDates, $this->availableSlots, $this->nextAvailableDate);
    }

    public function updatedDoctor(): void
    {
        $this->bookingForm->doctor_id = $this->doctor;
        $this->bookingForm->appointment_time = '';
        $this->bookingForm->appointment_date = '';
        $this->resetValidation(['bookingForm.doctor_id', 'bookingForm.appointment_date', 'bookingForm.appointment_time']);
        unset($this->availableDates, $this->availableSlots, $this->nextAvailableDate);
    }

    public function updatedBookingFormAppointmentDate(): void
    {
        $this->bookingForm->appointment_time = '';
        $this->resetValidation(['bookingForm.appointment_date', 'bookingForm.appointment_time']);
        unset($this->availableSlots);
    }

    public function updatedBookingFormAppointmentTime(): void
    {
        $this->resetValidation('bookingForm.appointment_time');
    }

    public function selectTab(string $tab): void
    {
        $this->tab = in_array($tab, ['message', 'booking'], true) ? $tab : 'message';
        $this->notice = '';
        $this->confirmation = null;
    }

    public function selectSlot(string $time): void
    {
        if (! in_array($time, $this->availableSlots, true)) {
            $this->addError('bookingForm.appointment_time', __('This time is no longer available.'));

            return;
        }

        $this->bookingForm->appointment_time = $time;
        $this->resetValidation('bookingForm.appointment_time');
    }

    public function sendMessage(): void
    {
        if (! $this->allowSubmission('contact-message', 5)) {
            $this->notice = __('Too many attempts. Please try again in a minute.');

            return;
        }

        $data = $this->contactForm->validate();

        try {
            Mail::to(ClinicData::mailRecipient())->send(new ClinicContactMessage(
                $data['name'],
                $data['email'],
                $data['phone'] ?: null,
                $data['message'],
            ));
            try {
                app(ClinicNotificationService::class)->notifyStaff(
                    new NewContactMessage($data['name'], mb_substr(trim($data['message']), 0, 80)),
                    'contact_message',
                );
            } catch (Throwable $exception) {
                Log::error('Public contact message notification failed.', ['exception' => $exception]);
            }
            $this->contactForm->reset();
            $this->notice = __('Your message has been sent. We will get back to you soon.');
        } catch (Throwable $exception) {
            Log::error('Public contact message email failed.', ['exception' => $exception]);
            $this->notice = __('We could not send your message right now. Please try again later.');
        }
    }

    public function submitBooking(PublicBookingService $bookings): void
    {
        if (! $this->allowSubmission('public-booking', 5)) {
            $this->addError('bookingForm.appointment_time', __('Too many attempts. Please try again in a minute.'));

            return;
        }

        $this->bookingForm->normalizePhone();
        $data = $this->bookingForm->validate();

        try {
            $appointment = $bookings->book($data);
            $this->confirmation = [
                'service' => $appointment->service->name,
                'doctor' => $appointment->doctor->name,
                'date' => $appointment->starts_at->translatedFormat('l d/m/Y'),
                'time' => $appointment->starts_at->format('H:i'),
                'duration' => $appointment->service->duration_minutes,
            ];
            $this->notice = '';
        } catch (SlotUnavailableException $exception) {
            unset($this->availableSlots, $this->availableDates);
            $this->addError('bookingForm.appointment_time', __('This time was just taken, please pick another.'));
        } catch (DomainException $exception) {
            $this->addError('bookingForm.appointment_time', $exception->getMessage());
        }
    }

    public function bookingStartDate(): string
    {
        return Carbon::now('Africa/Algiers')->toDateString();
    }

    public function bookingEndDate(): string
    {
        $days = ClinicData::all()['booking']['max_days_ahead'];

        return Carbon::now('Africa/Algiers')->addDays($days)->toDateString();
    }

    private function allowSubmission(string $purpose, int $maxAttempts): bool
    {
        $key = $purpose.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    private function selectedBookingModels(): array
    {
        if ($this->service === '' || $this->doctor === '') {
            return [null, null];
        }

        $service = Service::query()
            ->active()
            ->where('slug', $this->service)
            ->whereHas('doctors', fn ($query) => $query->active()->whereKey((int) $this->doctor))
            ->first();
        $doctor = $service === null
            ? null
            : Doctor::query()->active()->with('schedules')->find((int) $this->doctor);

        return [$doctor, $service];
    }

    public function render()
    {
        return $this->view()->layout('layouts::app');
    }
};
?>

@php
    $pageContent = PageContent::forPage('contact');
@endphp

<div>
    <!-- PAGE HERO -->
    @if ($pageContent['hero']['enabled'])
    <section class="page-hero" aria-labelledby="page-heading">
        <div class="page-hero-content">
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('guest.home') }}">{{ __('Home') }}</a>
                <span class="breadcrumb-sep" aria-hidden="true">/</span>
                <span>Contact</span>
            </nav>
            <h1 id="page-heading">{{ $pageContent['hero']['title'] }}</h1>
            <p>{{ $pageContent['hero']['description'] }}</p>
        </div>
    </section>
    @endif

    <!-- CONTACT SECTION -->
    @if ($pageContent['contact']['enabled'])
    <section class="section" aria-labelledby="contact-main-heading">
        <div class="container">
            <h2 class="sr-only" id="contact-main-heading">Contact Information and Consultation Form</h2>
            <div class="contact-grid">

                <!-- INFO COLUMN -->
                <div class="reveal-left">
                    <div class="contact-info-card">
                        <h3 style="font-size:1.1rem;font-weight:700;color:var(--heading);margin-bottom:4px;">{{ $pageContent['contact']['title'] }}</h3>
                        <p style="font-size:0.85rem;color:var(--text-light);margin-bottom:8px;">{{ $pageContent['contact']['description'] }}</p>

                        <div class="contact-info-item">
                            <div class="contact-info-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
                                    <circle cx="12" cy="10" r="3" />
                                </svg>
                            </div>
                            <div>
                                <h4>Address</h4>
                                <p>{{ $c['clinic']['address'] }}</p>
                            </div>
                        </div>

                        <div class="contact-info-item">
                            <div class="contact-info-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2">
                                    <path
                                        d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.21h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6.08 6.08l.91-.91a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
                                </svg>
                            </div>
                            <div>
                                <h4>Phone</h4>
                                <a href="tel:{{ $c['clinic']['phone'] }}">{{ $c['clinic']['phone'] }}</a>
                            </div>
                        </div>

                        <div class="contact-info-item">
                            <div class="contact-info-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2">
                                    <path
                                        d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
                                    <polyline points="22,6 12,13 2,6" />
                                </svg>
                            </div>
                            <div>
                                <h4>Email</h4>
                                <a href="mailto:{{ $c['clinic']['email'] }}">{{ $c['clinic']['email'] }}</a>
                            </div>
                        </div>

                        <div class="contact-info-item">
                            <div class="contact-info-icon" aria-hidden="true">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2">
                                    <circle cx="12" cy="12" r="10" />
                                    <path d="M12 8v4l3 3" />
                                </svg>
                            </div>
                            <div>
                                <h4>Opening Hours</h4>
                                <div class="hours-grid">
                                    @foreach ($c['clinic']['hours'] as $openingHours)
                                        <span class="hours-day">{{ __($openingHours['day']) }}</span>

                                        <span class="hours-time {{ $openingHours['hours'] === 'Closed' ? 'closed' : '' }}">
                                            {{ $openingHours['hours'] === 'Closed' ? __('Closed') : $openingHours['hours'] }}
                                        </span>
{{--                                         
                                        <span class="hours-time {{ ! $openingHours['is_open'] ? 'closed' : '' }}">
                                            {{ $openingHours['hours'] }}
                                        </span> --}}
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- QUICK ACTION CARDS -->
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:16px;">
                        <a href="tel:{{ $c['clinic']['phone'] }}"
                            style="background:var(--primary);color:var(--white);border-radius:12px;padding:16px;text-decoration:none;display:flex;align-items:center;gap:10px;transition:background 0.2s;"
                            onmouseover="this.style.background='var(--primary-dark)'"
                            onmouseout="this.style.background='var(--primary)'">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" aria-hidden="true">
                                <path
                                    d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.21h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6.08 6.08l.91-.91a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
                            </svg>
                            <div>
                                <div style="font-size:0.75rem;opacity:0.85;">Call Us</div>
                                <div style="font-weight:700;font-size:0.85rem;">{{ $c['clinic']['phone'] }}</div>
                            </div>
                        </a>
                        <a href="mailto:{{ $c['clinic']['email'] }}"
                            style="background:var(--soft-accent);color:var(--accent);border-radius:12px;padding:16px;text-decoration:none;display:flex;align-items:center;gap:10px;border:1px solid var(--soft-accent-border);transition:background 0.2s;"
                            onmouseover="this.style.background='var(--soft-cyan)'" onmouseout="this.style.background='var(--soft-accent)'">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" aria-hidden="true">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z" />
                                <polyline points="22,6 12,13 2,6" />
                            </svg>
                            <div>
                                <div style="font-size:0.75rem;opacity:0.75;color:var(--cyan);">Email Us</div>
                                <div style="font-weight:700;font-size:0.82rem;color:var(--deep-cyan);">Send a Message</div>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- FORM COLUMN -->
                <div class="reveal-right">
                    <div class="contact-form-card">
                        <div class="mb-5 flex gap-2" role="tablist" aria-label="{{ __('Contact options') }}">
                            <button type="button" wire:click="selectTab('message')" role="tab"
                                aria-selected="{{ $tab === 'message' ? 'true' : 'false' }}"
                                @class([
                                    'rounded-lg px-4 py-2 text-sm font-semibold transition',
                                    'bg-primary-600 text-white' => $tab === 'message',
                                    'bg-gray-100 text-gray-700 hover:bg-primary-50 dark:bg-gray-700 dark:text-gray-200' => $tab !== 'message',
                                ])>
                                {{ __('Send a message') }}
                            </button>
                            <button type="button" wire:click="selectTab('booking')" role="tab"
                                aria-selected="{{ $tab === 'booking' ? 'true' : 'false' }}"
                                @class([
                                    'rounded-lg px-4 py-2 text-sm font-semibold transition',
                                    'bg-primary-600 text-white' => $tab === 'booking',
                                    'bg-gray-100 text-gray-700 hover:bg-primary-50 dark:bg-gray-700 dark:text-gray-200' => $tab !== 'booking',
                                ])>
                                {{ __('Book an appointment') }}
                            </button>
                        </div>

                        @if ($notice !== '')
                            <p role="status" class="mb-4 rounded-lg bg-accent-50 p-3 text-sm text-accent-800 dark:bg-accent-950/30 dark:text-accent-200">
                                {{ $notice }}
                            </p>
                        @endif

                        @if ($tab === 'message')
                            <h3>{{ __('Send a message') }}</h3>
                            <p>{{ __('Send us a question and the clinic will reply directly to your email.') }}</p>
                            <form wire:submit="sendMessage" class="space-y-4" aria-label="{{ __('Contact message form') }}">
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label for="contact-name">{{ __('Name') }}</label>
                                        <input id="contact-name" wire:model="contactForm.name" autocomplete="name" />
                                        @error('contactForm.name') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="form-group">
                                        <label for="contact-email">{{ __('Email') }}</label>
                                        <input id="contact-email" type="email" wire:model="contactForm.email" autocomplete="email" />
                                        @error('contactForm.email') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="form-group">
                                        <label for="contact-phone">{{ __('Phone (optional)') }}</label>
                                        <input id="contact-phone" type="tel" wire:model="contactForm.phone" autocomplete="tel" />
                                        @error('contactForm.phone') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="form-group full">
                                        <label for="contact-message">{{ __('Message') }}</label>
                                        <textarea id="contact-message" wire:model="contactForm.message" rows="5"></textarea>
                                        @error('contactForm.message') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="absolute -left-[10000px] h-px w-px overflow-hidden" aria-hidden="true">
                                        <label for="contact-honeypot">{{ __('Leave this field empty') }}</label>
                                        <input id="contact-honeypot" type="text" tabindex="-1" autocomplete="off" wire:model="contactForm.honeypot" />
                                    </div>
                                </div>
                                <button type="submit" class="btn-submit" wire:loading.attr="disabled" wire:target="sendMessage">
                                    <span wire:loading.remove wire:target="sendMessage">{{ __('Send message') }}</span>
                                    <span wire:loading wire:target="sendMessage">{{ __('Sending...') }}</span>
                                </button>
                            </form>
                        @else
                            @if ($confirmation !== null)
                                <div class="rounded-xl border border-accent-200 bg-accent-50 p-5 dark:border-accent-800 dark:bg-accent-950/30" role="status">
                                    <h3 class="font-semibold">{{ __('Appointment request received') }}</h3>
                                    <p class="mt-2 text-sm">{{ $confirmation['doctor'] }} · {{ $confirmation['service'] }}</p>
                                    <p class="text-sm">{{ $confirmation['date'] }} · {{ $confirmation['time'] }} ({{ __('about :minutes min', ['minutes' => $confirmation['duration']]) }})</p>
                                    <p class="mt-3 text-sm font-medium">{{ __('Your request is pending, the clinic will contact you to confirm.') }}</p>
                                </div>
                            @else
                                <h3>{{ __('Book an appointment') }}</h3>
                                <p>{{ __('Choose a service, practitioner and available start time. Your request will be pending until the clinic confirms it.') }}</p>

                                <form wire:submit="submitBooking" class="space-y-4" aria-label="{{ __('Online appointment booking form') }}">
                                    <div class="form-group">
                                        <label for="booking-service">{{ __('Service') }}</label>
                                        <select id="booking-service" wire:model.live="service">
                                            <option value="">{{ __('Choose a service') }}</option>
                                            @foreach ($this->serviceOptions as $serviceOption)
                                                <option value="{{ $serviceOption->slug }}">{{ $serviceOption->name }} · {{ $serviceOption->duration_minutes }} {{ __('min') }}</option>
                                            @endforeach
                                        </select>
                                        @error('bookingForm.service_slug') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                        @if ($this->serviceOptions === [])
                                            <p class="text-sm text-gray-500">{{ __('No services are currently available for booking.') }}</p>
                                        @endif
                                    </div>

                                    @if ($service !== '')
                                        <div class="form-group">
                                            <label for="booking-doctor">{{ __('Practitioner') }}</label>
                                            <select id="booking-doctor" wire:model.live="doctor">
                                                <option value="">{{ __('Choose a practitioner') }}</option>
                                                @foreach ($this->doctorOptions as $doctorOption)
                                                    <option value="{{ $doctorOption->id }}">{{ $doctorOption->name }} — {{ $doctorOption->specialty }}</option>
                                                @endforeach
                                            </select>
                                            @error('bookingForm.doctor_id') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            @if ($this->doctorOptions->isEmpty())
                                                <p class="text-sm text-gray-500">{{ __('No active practitioner offers this service.') }}</p>
                                            @endif
                                        </div>
                                    @endif

                                    @if ($doctor !== '')
                                        <div class="form-group">
                                            <label for="booking-date">{{ __('Date') }}</label>
                                            <input id="booking-date" type="date"
                                                min="{{ $this->bookingStartDate() }}"
                                                max="{{ $this->bookingEndDate() }}"
                                                wire:model.live="bookingForm.appointment_date" />
                                            @error('bookingForm.appointment_date') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            @if ($this->availableDates !== [])
                                                <div class="mt-2 flex flex-wrap gap-2" aria-label="{{ __('Available dates') }}">
                                                    @foreach ($this->availableDates as $availableDate)
                                                        <button type="button" wire:click="$set('bookingForm.appointment_date', '{{ $availableDate }}')"
                                                            @class([
                                                                'rounded-lg border px-3 py-1.5 text-xs font-medium',
                                                                'border-primary-600 bg-primary-600 text-white' => $bookingForm->appointment_date === $availableDate,
                                                                'border-gray-300 text-gray-700 hover:border-primary-500 dark:border-gray-600 dark:text-gray-200' => $bookingForm->appointment_date !== $availableDate,
                                                            ])>
                                                            {{ Carbon::parse($availableDate, 'Africa/Algiers')->translatedFormat('D d/m') }}
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>

                                        @if ($bookingForm->appointment_date !== '')
                                            <div wire:loading.class="opacity-50" wire:target="bookingForm.appointment_date,service,doctor" class="form-group">
                                                <p class="mb-2 text-sm font-medium">{{ __('Available start times') }}</p>
                                                @if ($this->availableSlots !== [])
                                                    <div class="flex flex-wrap gap-2">
                                                        @foreach ($this->availableSlots as $slot)
                                                            <button type="button" wire:click="selectSlot('{{ $slot }}')"
                                                                @class([
                                                                    'rounded-lg border px-3 py-2 text-sm font-semibold',
                                                                    'border-primary-600 bg-primary-600 text-white' => $bookingForm->appointment_time === $slot,
                                                                    'border-gray-300 text-gray-700 hover:border-primary-500 dark:border-gray-600 dark:text-gray-200' => $bookingForm->appointment_time !== $slot,
                                                                ])>{{ $slot }}</button>
                                                        @endforeach
                                                    </div>

                                                @else
                                                    <p class="text-sm text-gray-500">{{ __('No availability on this day.') }}</p>
                                                    @if ($this->nextAvailableDate !== null)
                                                        <p class="mt-1 text-sm text-gray-500">{{ __('Next available day: :date', ['date' => $this->nextAvailableDate]) }}</p>
                                                    @endif
                                                @endif
                                                @error('bookingForm.appointment_time') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                        @endif
                                    @endif

                                    @if ($bookingForm->appointment_time !== '')
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label for="booking-first-name">{{ __('First name') }}</label>
                                                <input id="booking-first-name" wire:model="bookingForm.first_name" autocomplete="given-name" />
                                                @error('bookingForm.first_name') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="form-group">
                                                <label for="booking-last-name">{{ __('Last name') }}</label>
                                                <input id="booking-last-name" wire:model="bookingForm.last_name" autocomplete="family-name" />
                                                @error('bookingForm.last_name') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="form-group">
                                                <label for="booking-phone">{{ __('Phone') }}</label>
                                                <input id="booking-phone" type="tel" wire:model="bookingForm.phone" autocomplete="tel" />
                                                @error('bookingForm.phone') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="form-group">
                                                <label for="booking-email">{{ __('Email (optional)') }}</label>
                                                <input id="booking-email" type="email" wire:model="bookingForm.email" autocomplete="email" />
                                                @error('bookingForm.email') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="form-group full">
                                                <label for="booking-note">{{ __('Note (optional)') }}</label>
                                                <textarea id="booking-note" wire:model="bookingForm.note" rows="3"></textarea>
                                                @error('bookingForm.note') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="absolute -left-[10000px] h-px w-px overflow-hidden" aria-hidden="true">
                                                <label for="booking-honeypot">{{ __('Leave this field empty') }}</label>
                                                <input id="booking-honeypot" type="text" tabindex="-1" autocomplete="off" wire:model="bookingForm.honeypot" />
                                            </div>
                                        </div>

                                        @php
                                            $summaryService = collect($this->serviceOptions)->firstWhere('slug', $service);
                                            $summaryDoctor = $this->doctorOptions->firstWhere('id', (int) $doctor);
                                        @endphp
                                        @if ($summaryService && $summaryDoctor)
                                            <p class="rounded-lg bg-primary-50 p-3 text-sm text-primary-900 dark:bg-primary-950/30 dark:text-primary-100">
                                                {{ __(':doctor, :service, :date :time (about :minutes min)', [
                                                    'doctor' => $summaryDoctor->name,
                                                    'service' => $summaryService->name,
                                                    'date' => Carbon::parse($bookingForm->appointment_date, 'Africa/Algiers')->translatedFormat('l'),
                                                    'time' => $bookingForm->appointment_time,
                                                    'minutes' => $summaryService->duration_minutes,
                                                ]) }}
                                            </p>
                                        @endif

                                        <button type="submit" class="btn-submit" wire:loading.attr="disabled" wire:target="submitBooking">
                                            <span wire:loading.remove wire:target="submitBooking">{{ __('Request appointment') }}</span>
                                            <span wire:loading wire:target="submitBooking">{{ __('Submitting...') }}</span>
                                        </button>
                                    @endif
                                </form>
                            @endif
                        @endif
                    </div>
                </div>

            </div>
        </div>
    </section>
    @endif

    <!-- MAP PLACEHOLDER -->
    <section class="section-sm" style="background:var(--bg);" aria-label="Clinic location">
        <div class="container">
            <div
                style="border-radius:20px;overflow:hidden;border:1px solid var(--border);position:relative;height:320px;background:linear-gradient(135deg,var(--soft-primary) 0%,var(--soft-primary-hover) 100%);display:flex;align-items:center;justify-content:center;flex-direction:column;gap:16px;">
                <div style="width:64px;height:64px;background:var(--primary);border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 8px 24px var(--primary-30);"
                    aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--white)"
                        stroke-width="2">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
                        <circle cx="12" cy="10" r="3" />
                    </svg>
                </div>
                <div style="text-align:center;">
                    <h4 style="font-size:1rem;font-weight:700;color:var(--heading);margin-bottom:6px;">Nova Dental Clinic</h4>
                    <p style="font-size:0.875rem;color:var(--text-light);">123 Rue Didouche Mourad, Alger Centre,
                        Algeria</p>
                </div>
                <a href="https://maps.google.com" target="_blank" rel="noopener noreferrer"
                    style="background:var(--primary);color:var(--white);padding:10px 20px;border-radius:8px;text-decoration:none;font-size:0.875rem;font-weight:600;display:inline-flex;align-items:center;gap:6px;transition:background 0.2s;"
                    onmouseover="this.style.background='var(--primary-dark)'"
                    onmouseout="this.style.background='var(--primary)'">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.5" aria-hidden="true">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z" />
                        <circle cx="12" cy="10" r="3" />
                    </svg>
                    Get Directions
                </a>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    @if ($pageContent['faq']['enabled'])
    <section class="section" aria-labelledby="faq-heading">
        <div class="container">
            <div class="section-header center">
                <div class="section-tag reveal">Before You Visit</div>
                <h2 class="section-title reveal" id="faq-heading">{{ $pageContent['faq']['title'] }}</h2>
                @if ($pageContent['faq']['description'] !== '')
                    <p class="section-subtitle reveal">{{ $pageContent['faq']['description'] }}</p>
                @endif
            </div>
            <div class="faq-list reveal" role="list" style="max-width:700px;">
                @foreach ($pageContent['faq']['items'] as $item)
                    <div class="faq-item" role="listitem">
                        <button class="faq-question" aria-expanded="false">{{ $item['title'] }}
                            <span class="faq-icon" aria-hidden="true"><svg width="12" height="12"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                    <path d="M12 5v14M5 12h14" />
                                </svg></span></button>
                        <div class="faq-answer">
                            <div class="faq-answer-inner">{{ $item['description'] }}</div>
                        </div>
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
                <a href="tel:+21321000000" class="btn-white"><svg width="16" height="16" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                        <path
                            d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.4 2 2 0 0 1 3.6 1.21h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9a16 16 0 0 0 6.08 6.08l.91-.91a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
                    </svg> Call +213 21 00 00 00</a>
                <a href="{{ route('guest.service') }}" class="btn-outline-white">{{ __('View All Services') }}</a>
            </div>
        </div>
    </section>
    @endif

</div>
