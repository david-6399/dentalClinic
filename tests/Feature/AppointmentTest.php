<?php

use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\DoctorService;
use Carbon\Carbon;
use Livewire\Livewire;

function appointmentTestData(Patient $patient, Doctor $doctor, Service $service, array $overrides = []): array
{
    return [
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'appointment_date' => '2026-12-01',
        'appointment_time' => '09:00',
        'source' => 'phone',
        'notes' => null,
        ...$overrides,
    ];
}

function appointmentTestDoctor(): Doctor
{
    $doctor = Doctor::factory()->create();
    $schedules = [];
    foreach (range(0, 4) as $weekday) {
        $schedules[] = ['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00'];
        $schedules[] = ['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '17:00'];
    }
    $doctor->schedules()->createMany($schedules);

    return $doctor;
}

function appointmentTestSetup(int $duration = 45): array
{
    $doctor = appointmentTestDoctor();
    $patient = Patient::factory()->create();
    $service = Service::factory()->create(['duration_minutes' => $duration]);
    $service->doctors()->attach($doctor);

    return [$patient, $doctor, $service];
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('creates appointments and lists them with related data and search filters', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();

    $appointment = app(AppointmentService::class)->create(appointmentTestData($patient, $doctor, $service));

    expect($appointment->status)->toBe('confirmed')
        ->and($appointment->patient->is($patient))->toBeTrue()
        ->and($appointment->doctor->is($doctor))->toBeTrue()
        ->and($appointment->service->is($service))->toBeTrue();

    $results = app(AppointmentService::class)->paginate(['search' => $patient->phone]);

    expect($results->total())->toBe(1)
        ->and($results->first()->id)->toBe($appointment->id);
});

it('rejects overlapping appointments for the same doctor', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointments = app(AppointmentService::class);
    $appointments->create(appointmentTestData($patient, $doctor, $service));

    expect(fn () => $appointments->create(appointmentTestData(
        Patient::factory()->create(),
        $doctor,
        $service,
        ['appointment_time' => '09:30'],
    )))->toThrow(SlotUnavailableException::class);
});

it('blocks identical and overlapping local-time appointments', function () {
    [$patient, $doctor, $service] = appointmentTestSetup(30);
    $appointments = app(AppointmentService::class);
    $data = appointmentTestData($patient, $doctor, $service);

    $appointments->create($data);

    expect(app(AvailabilityService::class)->getAvailableSlots(
        $doctor,
        $service,
        Carbon::parse('2026-12-01', 'Africa/Algiers'),
    ))->not->toContain('09:00')
        ->and(fn () => $appointments->create($data))
        ->toThrow(SlotUnavailableException::class)
        ->and(fn () => $appointments->create(appointmentTestData(
            Patient::factory()->create(),
            $doctor,
            $service,
            ['appointment_time' => '09:15'],
        )))->toThrow(SlotUnavailableException::class);
});

it('supports confirmed, completed, cancelled and no-show status changes', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointments = app(AppointmentService::class);
    $appointment = $appointments->create(appointmentTestData($patient, $doctor, $service));

    $cancelled = $appointments->changeStatus($appointment, 'cancelled', 'Patient requested cancellation.');
    expect($cancelled->status)->toBe('cancelled')
        ->and($cancelled->cancellation_reason)->toBe('Patient requested cancellation.');

    $noShow = $appointments->changeStatus($cancelled, 'no_show');
    expect($noShow->status)->toBe('no_show')
        ->and($noShow->cancellation_reason)->toBeNull();

    expect($appointments->changeStatus($noShow, 'completed')->status)->toBe('completed');
});

it('renders persistent appointments and creates them from the existing page', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();

    Livewire::test('pages::dashboard.appointement')
        ->assertSee('Appointment schedule')
        ->call('prepareCreate')
        ->set('patientSearch', $patient->full_name)
        ->call('selectPatient', $patient->id)
        ->assertSet('patientId', $patient->id)
        ->set('serviceId', (string) $service->id)
        ->set('doctorId', (string) $doctor->id)
        ->set('appointmentDate', '2026-12-01')
        ->call('selectAppointmentTime', '10:00')
        ->set('source', 'walk_in')
        ->assertSet('serviceId', (string) $service->id)
        ->assertSet('doctorId', (string) $doctor->id)
        ->assertSet('appointmentDate', '2026-12-01')
        ->assertSet('appointmentTime', '10:00')
        ->assertSet('source', 'walk_in')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertDispatched('close-modal', name: 'appointment-form')
        ->assertSee('Rendez-vous créé avec succès.')
        ->assertSee($patient->full_name)
        ->assertSee($service->name)
        ->assertSee($doctor->name);

    expect(Appointment::query()->count())->toBe(1);
});

it('edits an appointment from the same page and resets doctor selection when service changes', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $otherDoctor = appointmentTestDoctor();
    $otherService = Service::factory()->create(['duration_minutes' => 30]);
    $otherService->doctors()->attach($otherDoctor);
    $appointment = app(AppointmentService::class)->create(appointmentTestData($patient, $doctor, $service));

    Livewire::test('pages::dashboard.appointement')
        ->call('editAppointment', $appointment->id)
        ->assertSet('formReady', true)
        ->assertSet('patientId', $patient->id)
        ->assertSet('serviceId', (string) $service->id)
        ->assertSet('doctorId', (string) $doctor->id)
        ->assertSeeHtml('value="'.$doctor->id.'"')
        ->assertSee('09:00')
        ->set('serviceId', (string) $otherService->id)
        ->assertSet('doctorId', '')
        ->set('doctorId', (string) $otherDoctor->id)
        ->set('appointmentTime', '11:00')
        ->set('notes', 'Updated note')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertDispatched('close-modal', name: 'appointment-form')
        ->call('editAppointment', $appointment->id)
        ->assertSet('appointmentTime', '11:00');

    expect($appointment->fresh()->starts_at->format('H:i'))->toBe('11:00')
        ->and($appointment->fresh()->doctor_id)->toBe($otherDoctor->id)
        ->and($appointment->fresh()->notes)->toBe('Updated note');
});

it('resets the selected slot when the service, doctor or date changes', function () {
    [, $doctor, $service] = appointmentTestSetup();
    $otherDoctor = appointmentTestDoctor();
    $service->doctors()->attach($otherDoctor);
    $otherService = Service::factory()->create();
    $otherService->doctors()->attach($otherDoctor);

    Livewire::test('pages::dashboard.appointement')
        ->call('prepareCreate')
        ->set('serviceId', (string) $service->id)
        ->set('doctorId', (string) $doctor->id)
        ->set('appointmentDate', '2026-12-01')
        ->call('selectAppointmentTime', '09:00')
        ->assertSet('appointmentTime', '09:00')
        ->set('appointmentDate', '2026-12-02')
        ->assertSet('appointmentTime', '')
        ->call('selectAppointmentTime', '09:00')
        ->set('doctorId', (string) $otherDoctor->id)
        ->assertSet('appointmentTime', '')
        ->call('selectAppointmentTime', '09:00')
        ->set('serviceId', (string) $otherService->id)
        ->assertSet('doctorId', '')
        ->assertSet('appointmentTime', '');
});

it('offers slots inside schedule blocks but not through the lunch gap or past block end', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();

    $slots = app(AvailabilityService::class)->getAvailableSlots(
        $doctor,
        $service,
        Carbon::parse('2026-12-01', 'Africa/Algiers'),
    );

    expect($slots)->toContain('09:00', '11:15', '13:00', '16:15')
        ->and($slots)->not->toContain('11:30', '12:00', '12:45', '16:30');
});

it('does not offer a service that cannot fit in the remaining schedule block', function () {
    $doctor = Doctor::factory()->create();
    app(DoctorService::class)->syncSchedules($doctor, [
        ['weekday' => 2, 'start_time' => '09:00', 'end_time' => '10:00'],
    ]);
    $service = Service::factory()->create(['duration_minutes' => 75]);

    expect(app(AvailabilityService::class)->getAvailableSlots(
        $doctor,
        $service,
        Carbon::parse('2026-12-01', 'Africa/Algiers'),
    ))->toBe([]);
});

it('does not offer slots on a day without a schedule', function () {
    [, $doctor, $service] = appointmentTestSetup();

    expect(app(AvailabilityService::class)->getAvailableSlots(
        $doctor,
        $service,
        Carbon::parse('2026-11-28', 'Africa/Algiers'),
    ))->toBe([]);
});

it('does not offer slots in the past in the Algiers timezone', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Africa/Algiers'));

    try {
        $slots = app(AvailabilityService::class)->getAvailableSlots(
            $doctor,
            $service,
            Carbon::parse('2026-12-01', 'Africa/Algiers'),
        );
    } finally {
        Carbon::setTestNow();
    }

    expect($slots)->not->toContain('09:00', '09:15', '09:30', '09:45')
        ->and($slots)->toContain('10:00');
});

it('removes booked slots and makes them available again after cancellation', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointments = app(AppointmentService::class);
    $appointment = $appointments->create(appointmentTestData($patient, $doctor, $service));
    $availability = app(AvailabilityService::class);
    $date = Carbon::parse('2026-12-01', 'Africa/Algiers');

    expect($availability->getAvailableSlots($doctor, $service, $date))->not->toContain('09:00');

    $appointments->changeStatus($appointment, 'cancelled', 'Patient requested cancellation.');

    expect($availability->getAvailableSlots($doctor, $service, $date))->toContain('09:00');
});

it('rejects booking outside the doctors schedule', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();

    expect(fn () => app(AppointmentService::class)->create(
        appointmentTestData($patient, $doctor, $service, ['appointment_time' => '12:00']),
    ))->toThrow(DomainException::class, $doctor->name.' does not work at this time.');
});

it('rejects moving an appointment outside the doctors schedule', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointments = app(AppointmentService::class);
    $appointment = $appointments->create(appointmentTestData($patient, $doctor, $service));

    expect(fn () => $appointments->update(
        $appointment,
        appointmentTestData($patient, $doctor, $service, ['appointment_time' => '12:00']),
    ))->toThrow(DomainException::class, $doctor->name.' does not work at this time.');
});

it('keeps an existing appointment visible and editable after its schedule changes', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointments = app(AppointmentService::class);
    $appointment = $appointments->create(appointmentTestData($patient, $doctor, $service));
    app(DoctorService::class)->syncSchedules($doctor, [
        ['weekday' => 2, 'start_time' => '10:00', 'end_time' => '12:00'],
    ]);

    Livewire::test('pages::dashboard.appointement')
        ->assertSee($patient->full_name)
        ->assertSee('Outside working hours')
        ->call('editAppointment', $appointment->id)
        ->assertSet('editingOutsideSchedule', true)
        ->set('notes', 'Updated without moving the appointment')
        ->call('saveAppointment')
        ->assertHasNoErrors();

    expect($appointments->find($appointment->id)->notes)->toBe('Updated without moving the appointment')
        ->and($appointments->paginate()->total())->toBe(1);
});

it('requires a cancellation reason in the page workflow', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointment = app(AppointmentService::class)->create(appointmentTestData($patient, $doctor, $service));

    Livewire::test('pages::dashboard.appointement')
        ->call('cancelAppointment', $appointment->id)
        ->assertHasErrors(['cancellationReason' => 'required'])
        ->assertNotDispatched('close-modal')
        ->set('cancellationReason', 'Patient requested cancellation.')
        ->call('cancelAppointment', $appointment->id)
        ->assertHasNoErrors()
        ->assertDispatched('close-modal', name: 'appointment-cancel');

    expect($appointment->fresh()->status)->toBe('cancelled');
});

it('keeps the appointment form open on validation failure and resets it on manual close', function () {
    Livewire::test('pages::dashboard.appointement')
        ->call('prepareCreate')
        ->call('saveAppointment')
        ->assertHasErrors(['patient_id'])
        ->assertSet('formReady', true)
        ->assertNotDispatched('close-modal')
        ->call('resetForm')
        ->assertSet('patientId', null)
        ->assertSet('appointmentDate', '')
        ->assertSet('formReady', false)
        ->assertHasNoErrors();
});

it('keeps the appointment form open when its selected slot becomes unavailable', function () {
    [$bookedPatient, $doctor, $service] = appointmentTestSetup();
    app(AppointmentService::class)->create(appointmentTestData($bookedPatient, $doctor, $service));
    $patient = Patient::factory()->create();

    Livewire::test('pages::dashboard.appointement')
        ->call('prepareCreate')
        ->set('patientId', $patient->id)
        ->set('serviceId', (string) $service->id)
        ->set('doctorId', (string) $doctor->id)
        ->set('appointmentDate', '2026-12-01')
        ->set('appointmentTime', '09:00')
        ->call('saveAppointment')
        ->assertSet('formReady', true)
        ->assertHasErrors('appointment_time')
        ->assertNotDispatched('close-modal')
        ->assertSee('Ce praticien est déjà réservé sur ce créneau.');
});
