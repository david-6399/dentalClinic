<?php

use App\Enums\Weekday;
use App\Exceptions\SlotUnavailableException;
use App\Mail\ClinicContactMessage;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Notifications\NewContactMessage;
use App\Notifications\NewOnlineBooking;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\ClinicData;
<<<<<<< HEAD
use App\Services\ClinicHours;
=======
use App\Services\ClinicNotificationService;
>>>>>>> db
use App\Services\PublicBookingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function publicBookingSetup(array $serviceAttributes = []): array
{
    $doctor = Doctor::factory()->create();
    $doctor->schedules()->create([
        'weekday' => 1,
        'start_time' => '09:00',
        'end_time' => '12:00',
    ]);
    $doctor->schedules()->create([
        'weekday' => 1,
        'start_time' => '13:00',
        'end_time' => '17:00',
    ]);
    $service = Service::factory()->create([
        'name' => 'Consultation',
        'duration_minutes' => 30,
        ...$serviceAttributes,
    ]);
    $service->doctors()->attach($doctor);

    return [$doctor, $service];
}

function publicBookingData(Doctor $doctor, Service $service, array $overrides = []): array
{
    return [
        'doctor_id' => $doctor->id,
        'service_slug' => $service->slug,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '09:00',
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555 12 34 56',
        'email' => null,
        'note' => null,
        'honeypot' => '',
        ...$overrides,
    ];
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-23 06:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('keeps the home hero and clinic hours backed by clinic settings', function () {
    $title = ClinicData::all()['hero']['title'];

    expect($title)->not->toBeEmpty()
        ->and(ClinicData::all()['clinic']['hours'])->not->toBeEmpty();

    Livewire::test('pages::guest.home')
        ->assertSee($title)
        ->assertSee('Book an appointment');
});

it('shows only services with active doctors and only active non-archived doctors publicly', function () {
    $activeDoctor = Doctor::factory()->create(['name' => 'Visible Dentist']);
    $inactiveDoctor = Doctor::factory()->inactive()->create(['name' => 'Inactive Dentist']);
    $archivedDoctor = Doctor::factory()->create(['name' => 'Archived Dentist']);
    $archivedDoctor->delete();

    $listedService = Service::factory()->create(['name' => 'Bookable Service']);
    $listedService->doctors()->attach($activeDoctor);

    $inactiveService = Service::factory()->inactive()->create(['name' => 'Inactive Service']);
    $inactiveService->doctors()->attach($activeDoctor);

    $unbookableService = Service::factory()->create(['name' => 'No Active Provider']);
    $unbookableService->doctors()->attach($inactiveDoctor);

    Livewire::test('pages::guest.services')
        ->assertSee('Bookable Service')
        ->assertDontSee('Inactive Service')
        ->assertDontSee('No Active Provider')
        ->assertSee(
            'href="'.e(route('contact', ['tab' => 'booking', 'service' => $listedService->slug])).'"',
            false,
        );

    Livewire::test('pages::guest.doctor')
        ->assertSee('Visible Dentist')
        ->assertDontSee('Inactive Dentist')
        ->assertDontSee('Archived Dentist');
});

it('preselects valid booking links and safely ignores invalid query selections', function () {
    [$doctor, $service] = publicBookingSetup();

    Livewire::withQueryParams([
        'service' => $service->slug,
        'tab' => 'booking',
    ])->test('pages::guest.contact')
        ->assertSet('tab', 'booking')
        ->assertSet('service', $service->slug)
        ->assertSet('doctor', '');

    Livewire::withQueryParams([
        'service' => 'missing-service',
        'doctor' => '999999',
    ])->test('pages::guest.contact')
        ->assertSet('tab', 'booking')
        ->assertSet('service', '')
        ->assertSet('doctor', '');

    Livewire::withQueryParams([
        'service' => $service->slug,
        'doctor' => (string) $doctor->id,
    ])->test('pages::guest.contact')
        ->assertSee($doctor->name)
        ->assertSet('doctor', (string) $doctor->id);
});

it('offers only active doctors who provide the selected service', function () {
    [$doctor, $service] = publicBookingSetup();
    $otherDoctor = Doctor::factory()->create(['name' => 'Other Dentist']);
    $inactiveDoctor = Doctor::factory()->inactive()->create(['name' => 'Inactive Provider']);
    $anotherService = Service::factory()->create();
    $anotherService->doctors()->attach($otherDoctor);
    $service->doctors()->attach($inactiveDoctor);

    Livewire::withQueryParams([
        'tab' => 'booking',
        'service' => $service->slug,
    ])->test('pages::guest.contact')
        ->assertSee($doctor->name)
        ->assertDontSee('Other Dentist')
        ->assertDontSee('Inactive Provider');
});

it('applies notice and booking-window limits to schedule-based start slots', function () {
    [$doctor, $service] = publicBookingSetup(['duration_minutes' => 60]);
    $bookings = app(PublicBookingService::class);
    $date = Carbon::parse('2026-11-23', 'Africa/Algiers');

    expect($bookings->slotsFor($doctor, $service, $date))
        ->toContain('09:00', '10:00', '13:00')
        ->not->toContain('11:15', '12:00', '12:45')
        ->and($bookings->slotsFor($doctor, $service, $date->copy()->addDays(31)))->toBe([]);

    Carbon::setTestNow(Carbon::parse('2026-11-23 11:01:00', 'Africa/Algiers'));

    expect($bookings->slotsFor($doctor, $service, $date))
        ->not->toContain('09:00', '10:00', '11:00', '13:00')
        ->and($bookings->slotsFor($doctor, $service, $date))->toContain('13:15');
});

it('removes pending bookings from slots and restores cancelled slots', function () {
    [$doctor, $service] = publicBookingSetup();
    $patient = Patient::factory()->create();
    $startsAt = Carbon::parse('2026-11-23 09:00', 'Africa/Algiers');
    $appointment = Appointment::query()->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addMinutes(30),
        'source' => 'online',
        'status' => 'pending',
    ]);
    $availability = app(AvailabilityService::class);
    $date = Carbon::parse('2026-11-23', 'Africa/Algiers');

    expect($availability->getAvailableSlots($doctor, $service, $date))->not->toContain('09:00');

    app(AppointmentService::class)->changeStatus($appointment, 'cancelled', 'Patient requested.');

    expect($availability->getAvailableSlots($doctor, $service, $date))->toContain('09:00');

    app(AppointmentService::class)->changeStatus($appointment, 'no_show');

    expect($availability->getAvailableSlots($doctor, $service, $date))->toContain('09:00');
});

it('reuses existing patients without overwriting their saved details and emails the clinic', function () {
    Mail::fake();
    Notification::fake();
    [$doctor, $service] = publicBookingSetup();
    $patient = Patient::factory()->create([
        'first_name' => 'Saved',
        'last_name' => 'Patient',
        'phone' => '0555123456',
        'email' => 'saved@example.test',
    ]);

    $appointment = app(PublicBookingService::class)->book(publicBookingData($doctor, $service, [
        'first_name' => 'New',
        'last_name' => 'Visitor',
        'phone' => '0555.12-34 56',
        'email' => 'visitor@example.test',
    ]));

    expect($appointment->status)->toBe('pending')
        ->and($appointment->source)->toBe('online')
        ->and($appointment->created_by)->toBeNull()
        ->and($appointment->starts_at->diffInMinutes($appointment->ends_at))->toBe(30.0)
        ->and($appointment->patient_id)->toBe($patient->id)
        ->and($patient->fresh()->first_name)->toBe('Saved')
        ->and($patient->fresh()->email)->toBe('saved@example.test');

    Notification::assertSentOnDemand(NewOnlineBooking::class);
});

it('rejects unavailable slots and sequential duplicate bookings', function () {
    Mail::fake();
    [$doctor, $service] = publicBookingSetup();
    $bookings = app(PublicBookingService::class);
    $availability = app(AvailabilityService::class);
    $date = Carbon::parse('2026-11-23', 'Africa/Algiers');

    expect(fn () => $bookings->book(publicBookingData($doctor, $service, [
        'appointment_time' => '12:00',
    ])))->toThrow(DomainException::class);

    $bookings->book(publicBookingData($doctor, $service));

    expect($availability->getAvailableSlots($doctor, $service, $date))->not->toContain('09:00')
        ->and(fn () => $bookings->book(publicBookingData($doctor, $service)))
        ->toThrow(SlotUnavailableException::class)
        ->and(fn () => $bookings->book(publicBookingData($doctor, $service, [
            'appointment_time' => '09:15',
        ])))->toThrow(SlotUnavailableException::class)
        ->and(Appointment::query()->count())->toBe(1);
});

it('shows a friendly message when a submitted slot falls outside clinic hours', function () {
    [$doctor, $service] = publicBookingSetup();
    app(ClinicHours::class)->save([
        'address' => '42 Rue Test, Alger',
        'phone' => '+213 555 12 34 56',
        'email' => 'clinic@example.test',
        'week_starts_on' => Weekday::sunday->value,
        'schedules' => [
            [
                'weekday' => Weekday::monday->value,
                'start_time' => '10:00',
                'end_time' => '12:00',
            ],
        ],
    ]);

    Livewire::withQueryParams([
        'tab' => 'booking',
        'service' => $service->slug,
        'doctor' => (string) $doctor->id,
    ])->test('pages::guest.contact')
        ->set('bookingForm.appointment_date', '2026-11-23')
        ->set('bookingForm.appointment_time', '09:00')
        ->set('bookingForm.first_name', 'Amel')
        ->set('bookingForm.last_name', 'Bensaid')
        ->set('bookingForm.phone', '0555123456')
        ->call('submitBooking')
        ->assertHasErrors(['bookingForm.appointment_time'])
        ->assertSee('This time is outside the clinic opening hours.');
});

it('enforces the active appointment limit and survives notification mail failures', function () {
    [$doctor, $service] = publicBookingSetup();
    $patient = Patient::factory()->create(['phone' => '0555123456']);
    foreach (['14:00', '15:00'] as $time) {
        $startsAt = Carbon::parse('2026-11-23 '.$time, 'Africa/Algiers');
        Appointment::query()->create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(30),
            'source' => 'phone',
            'status' => 'confirmed',
        ]);
    }

    expect(fn () => app(PublicBookingService::class)->book(publicBookingData($doctor, $service)))
        ->toThrow(DomainException::class);

    $patient->appointments()->delete();
    Notification::fake();
    $notifications = Mockery::mock(ClinicNotificationService::class);
    $notifications->shouldReceive('notifyStaff')->once()->andThrow(new RuntimeException('Notification unavailable.'));
    $notifications->shouldReceive('staffEmailAddresses')->once()->andReturn([]);
    app()->instance(ClinicNotificationService::class, $notifications);

    $appointment = app(PublicBookingService::class)->book(publicBookingData($doctor, $service));

    expect($appointment->exists)->toBeTrue()
        ->and(Appointment::query()->where('source', 'online')->count())->toBe(1);
});

it('sends validated contact messages and rejects filled booking honeypots', function () {
    Mail::fake();
    Notification::fake();
    $admin = User::factory()->admin()->create();

    Livewire::test('pages::guest.contact')
        ->call('sendMessage')
        ->assertHasErrors([
            'contactForm.name' => 'required',
            'contactForm.email' => 'required',
            'contactForm.message' => 'required',
        ]);

    Livewire::test('pages::guest.contact')
        ->set('contactForm.name', 'Amel Bensaid')
        ->set('contactForm.email', 'amel@example.test')
        ->set('contactForm.phone', '0555123456')
        ->set('contactForm.message', 'I would like to know more about your clinic.')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertSee('Your message has been sent.');

    Mail::assertSent(ClinicContactMessage::class);
    Notification::assertSentTo($admin, NewContactMessage::class, function ($notification, array $channels): bool {
        return $channels === ['database'] && mb_strlen($notification->messageExcerpt) <= 80;
    });

    [$doctor, $service] = publicBookingSetup();
    Livewire::withQueryParams([
        'tab' => 'booking',
        'service' => $service->slug,
        'doctor' => (string) $doctor->id,
    ])->test('pages::guest.contact')
        ->set('bookingForm.appointment_date', '2026-11-23')
        ->call('selectSlot', '09:00')
        ->set('bookingForm.first_name', 'Amel')
        ->set('bookingForm.last_name', 'Bensaid')
        ->set('bookingForm.phone', '0555123456')
        ->set('bookingForm.honeypot', 'bot')
        ->call('submitBooking')
        ->assertHasErrors(['bookingForm.honeypot' => 'prohibited']);

    expect(Appointment::query()->count())->toBe(0);
});

it('shows the online source badge in the existing appointment dashboard', function () {
    [$doctor, $service] = publicBookingSetup();
    $patient = Patient::factory()->create();
    $startsAt = Carbon::parse('2026-11-23 09:00', 'Africa/Algiers');
    Appointment::query()->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addMinutes(30),
        'source' => 'online',
        'status' => 'pending',
    ]);

    Livewire::test('pages::dashboard.appointement')
        ->assertSee('Online')
        ->assertSee($patient->full_name);
});
