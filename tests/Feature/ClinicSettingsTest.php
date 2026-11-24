<?php

use App\Enums\Weekday;
use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\ClinicOpeningHour;
use App\Models\ClinicSetting;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\ClinicData;
use App\Services\ClinicHours;
use App\Services\PublicBookingService;
use Carbon\Carbon;
use Livewire\Livewire;

function clinicSettingsTestSave(array $schedules, Weekday $weekStartsOn = Weekday::sunday): void
{
    app(ClinicHours::class)->save([
        'address' => '42 Rue Test, Alger',
        'phone' => '+213 555 12 34 56',
        'email' => 'clinic@example.test',
        'week_starts_on' => $weekStartsOn->value,
        'schedules' => $schedules,
    ]);
}

function clinicSettingsTestBlock(int $weekday, string $start, string $end): array
{
    return ['weekday' => $weekday, 'start_time' => $start, 'end_time' => $end];
}

function clinicSettingsTestBookingSetup(): array
{
    $doctor = Doctor::factory()->create();
    $doctor->schedules()->create([
        'weekday' => Weekday::monday->value,
        'start_time' => '09:00',
        'end_time' => '17:00',
    ]);
    $service = Service::factory()->create(['duration_minutes' => 30]);
    $service->doctors()->attach($doctor);

    return [$doctor, $service, Patient::factory()->create()];
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('saves opening-hour blocks by replacing the previous rows and reads the week start', function () {
    $hours = app(ClinicHours::class);
    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::monday->value, '09:00', '12:00'),
        clinicSettingsTestBlock(Weekday::monday->value, '13:00', '17:00'),
    ], Weekday::monday);

    expect(ClinicOpeningHour::query()->count())->toBe(2)
        ->and($hours->blocksFor(Weekday::monday))->toBe([
            ['opens_at' => '09:00', 'closes_at' => '12:00'],
            ['opens_at' => '13:00', 'closes_at' => '17:00'],
        ])
        ->and($hours->weekStartsOn())->toBe(Weekday::monday);

    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::saturday->value, '10:00', '14:00'),
    ], Weekday::saturday);

    expect(ClinicOpeningHour::query()->count())->toBe(1)
        ->and($hours->blocksFor(Weekday::monday))->toBe([])
        ->and($hours->blocksFor(Weekday::saturday))->toBe([
            ['opens_at' => '10:00', 'closes_at' => '14:00'],
        ])
        ->and($hours->weekStartsOn())->toBe(Weekday::saturday);
});

it('rejects overlapping and reversed opening-hour blocks', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::dashboard.costumize-pages')
        ->call('selectPage', 'contact')
        ->set('clinicSettings.schedules', [
            clinicSettingsTestBlock(Weekday::monday->value, '09:00', '11:00'),
            clinicSettingsTestBlock(Weekday::monday->value, '10:00', '12:00'),
        ])
        ->call('saveClinicSettings')
        ->assertHasErrors(['clinicSettings.schedules.0.start_time']);

    Livewire::test('pages::dashboard.costumize-pages')
        ->call('selectPage', 'contact')
        ->set('clinicSettings.schedules', [
            clinicSettingsTestBlock(Weekday::monday->value, '11:00', '10:00'),
        ])
        ->call('saveClinicSettings')
        ->assertHasErrors(['clinicSettings.schedules.0.end_time' => 'after']);
});

it('validates contact email, phone characters and address length', function () {
    $this->actingAs(User::factory()->admin()->create());
    $editor = Livewire::test('pages::dashboard.costumize-pages')
        ->call('selectPage', 'contact')
        ->set('clinicSettings.email', 'not-an-email')
        ->call('saveClinicSettings')
        ->assertHasErrors(['clinicSettings.email' => 'email']);

    $editor->set('clinicSettings.email', 'clinic@example.test')
        ->set('clinicSettings.phone', '555-ABC-123')
        ->call('saveClinicSettings')
        ->assertHasErrors(['clinicSettings.phone' => 'regex']);

    $editor->set('clinicSettings.phone', '+213 555 12 34')
        ->set('clinicSettings.address', str_repeat('a', 256))
        ->call('saveClinicSettings')
        ->assertHasErrors(['clinicSettings.address' => 'max']);
});

it('warns when every day is closed and allows saving that schedule', function () {
    clinicSettingsTestSave([]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::dashboard.costumize-pages')
        ->call('selectPage', 'contact')
        ->assertSee('All days are currently closed.')
        ->call('saveClinicSettings')
        ->assertHasNoErrors();

    expect(ClinicOpeningHour::query()->count())->toBe(0)
        ->and(app(ClinicHours::class)->isOpenOn(Weekday::monday))->toBeFalse();
});

it('returns no slots on a clinic day off and intersects clinic and doctor hours', function () {
    [$doctor, $service] = clinicSettingsTestBookingSetup();
    $hours = app(ClinicHours::class);

    clinicSettingsTestSave([]);
    expect(app(AvailabilityService::class)->getAvailableSlots(
        $doctor,
        $service,
        Carbon::parse('2026-11-23', 'Africa/Algiers'),
    ))->toBe([]);

    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::monday->value, '10:00', '12:00'),
    ]);
    $slots = app(AvailabilityService::class)->getAvailableSlots(
        $doctor,
        $service,
        Carbon::parse('2026-11-23', 'Africa/Algiers'),
    );

    expect($slots)->toContain('10:00', '11:30')
        ->not->toContain('09:00', '09:45', '11:45', '12:00');
});

it('refuses admin and public bookings outside clinic opening hours', function () {
    [$doctor, $service, $patient] = clinicSettingsTestBookingSetup();
    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::monday->value, '10:00', '12:00'),
    ]);

    $appointmentData = [
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '09:00',
        'source' => 'phone',
        'notes' => null,
    ];

    expect(fn () => app(AppointmentService::class)->create($appointmentData))
        ->toThrow(SlotUnavailableException::class, 'outside the clinic opening hours');

    Carbon::setTestNow(Carbon::parse('2026-11-23 06:00:00', 'Africa/Algiers'));

    expect(fn () => app(PublicBookingService::class)->book([
        'doctor_id' => $doctor->id,
        'service_slug' => $service->slug,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '09:00',
        'first_name' => $patient->first_name,
        'last_name' => $patient->last_name,
        'phone' => $patient->phone,
        'email' => $patient->email,
        'note' => null,
    ]))->toThrow(SlotUnavailableException::class, 'outside the clinic opening hours');
});

it('keeps existing appointments when clinic hours are changed', function () {
    [$doctor, $service, $patient] = clinicSettingsTestBookingSetup();
    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::monday->value, '09:00', '12:00'),
    ]);

    $appointment = app(AppointmentService::class)->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '09:00',
        'source' => 'phone',
    ]);

    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::monday->value, '10:00', '12:00'),
    ]);

    expect($appointment->fresh()->starts_at->format('H:i'))->toBe('09:00')
        ->and($appointment->fresh()->status)->toBe('confirmed');
});

it('updates public contact details after saving and invalidates cached clinic data', function () {
    ClinicData::all();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::dashboard.costumize-pages')
        ->call('selectPage', 'contact')
        ->set('clinicSettings.address', '7 Place des Martyrs, Alger')
        ->set('clinicSettings.phone', '+213 555 44 33 22')
        ->set('clinicSettings.email', 'appointments@example.test')
        ->set('clinicSettings.schedules', [
            clinicSettingsTestBlock(Weekday::monday->value, '09:00', '17:00'),
        ])
        ->call('saveClinicSettings')
        ->assertHasNoErrors()
        ->assertSee('Clinic contact information and opening hours saved.');

    $this->get('/contact')
        ->assertOk()
        ->assertSee('7 Place des Martyrs, Alger')
        ->assertSee('+213 555 44 33 22')
        ->assertSee('appointments@example.test')
        ->assertSee('09:00-17:00');

    $this->get('/home')
        ->assertOk()
        ->assertSee('7 Place des Martyrs, Alger')
        ->assertSee('appointments@example.test');

    expect(ClinicData::all()['clinic']['address'])->toBe('7 Place des Martyrs, Alger')
        ->and(ClinicData::mailRecipient())->toBe('appointments@example.test');
});

it('keeps clinic settings hidden and rejects saves from non-admin users', function () {
    $this->actingAs(User::factory()->receptionist()->create());

    Livewire::test('pages::dashboard.costumize-pages')
        ->call('selectPage', 'contact')
        ->assertDontSee('Clinic contact information')
        ->call('saveClinicSettings')
        ->assertForbidden();
});

it('shows a non-blocking warning for doctor hours outside clinic hours', function () {
    clinicSettingsTestSave([
        clinicSettingsTestBlock(Weekday::monday->value, '10:00', '12:00'),
    ]);

    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->assertSee('This block extends outside the clinic opening hours.');
});

it('uses the saved week start for the appointments this-week filter', function () {
    clinicSettingsTestSave([], Weekday::monday);
    $doctor = Doctor::factory()->create();
    $service = Service::factory()->create();
    $patient = Patient::factory()->create();
    $appointments = [];

    foreach (['2026-11-22', '2026-11-23', '2026-11-28', '2026-11-29'] as $date) {
        $startsAt = Carbon::parse($date.' 10:00', 'Africa/Algiers');
        $appointments[$date] = Appointment::query()->create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(30),
            'source' => 'phone',
            'status' => 'confirmed',
        ]);
    }

    $mondayIds = app(AppointmentService::class)->paginate(['this_week' => true])->getCollection()->pluck('id')->all();
    expect($mondayIds)->toEqualCanonicalizing([
        $appointments['2026-11-23']->id,
        $appointments['2026-11-28']->id,
        $appointments['2026-11-29']->id,
    ]);

    ClinicSetting::query()->where('key', 'week_starts_on')->update(['value' => json_encode(Weekday::sunday->value)]);

    $sundayIds = app(AppointmentService::class)->paginate(['this_week' => true])->getCollection()->pluck('id')->all();
    expect($sundayIds)->toEqualCanonicalizing([
        $appointments['2026-11-22']->id,
        $appointments['2026-11-23']->id,
        $appointments['2026-11-28']->id,
    ]);
});
