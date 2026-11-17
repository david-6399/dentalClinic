<?php

use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Services\AppointmentService;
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

function appointmentTestSetup(): array
{
    $doctor = Doctor::factory()->create();
    $patient = Patient::factory()->create();
    $service = Service::factory()->create(['duration_minutes' => 45]);
    $service->doctors()->attach($doctor);

    return [$patient, $doctor, $service];
}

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
        ->call('openCreateForm')
        ->set('patientSearch', $patient->full_name)
        ->call('selectPatient', $patient->id)
        ->assertSet('patientId', $patient->id)
        ->set('serviceId', (string) $service->id)
        ->set('doctorId', (string) $doctor->id)
        ->set('appointmentDate', '2026-12-01')
        ->set('appointmentTime', '10:00')
        ->set('source', 'walk_in')
        ->assertSet('serviceId', (string) $service->id)
        ->assertSet('doctorId', (string) $doctor->id)
        ->assertSet('appointmentDate', '2026-12-01')
        ->assertSet('appointmentTime', '10:00')
        ->assertSet('source', 'walk_in')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee('Rendez-vous créé avec succès.')
        ->assertSee($patient->full_name)
        ->assertSee($service->name)
        ->assertSee($doctor->name);

    expect(Appointment::query()->count())->toBe(1);
});

it('edits an appointment from the same page and resets doctor selection when service changes', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $otherDoctor = Doctor::factory()->create();
    $otherService = Service::factory()->create();
    $otherService->doctors()->attach($otherDoctor);
    $appointment = app(AppointmentService::class)->create(appointmentTestData($patient, $doctor, $service));

    Livewire::test('pages::dashboard.appointement')
        ->call('editAppointment', $appointment->id)
        ->assertSet('patientId', $patient->id)
        ->assertSet('serviceId', (string) $service->id)
        ->assertSet('doctorId', (string) $doctor->id)
        ->set('serviceId', (string) $otherService->id)
        ->assertSet('doctorId', '')
        ->set('doctorId', (string) $otherDoctor->id)
        ->set('appointmentTime', '11:00')
        ->set('notes', 'Updated note')
        ->call('saveAppointment')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    expect($appointment->fresh()->starts_at->format('H:i'))->toBe('11:00')
        ->and($appointment->fresh()->doctor_id)->toBe($otherDoctor->id)
        ->and($appointment->fresh()->notes)->toBe('Updated note');
});

it('requires a cancellation reason in the page workflow', function () {
    [$patient, $doctor, $service] = appointmentTestSetup();
    $appointment = app(AppointmentService::class)->create(appointmentTestData($patient, $doctor, $service));

    Livewire::test('pages::dashboard.appointement')
        ->call('changeAppointmentStatus', $appointment->id, 'cancelled')
        ->assertSet('showCancelForm', true)
        ->call('confirmCancellation')
        ->assertHasErrors(['cancellationReason' => 'required']);

    expect($appointment->fresh()->status)->toBe('confirmed');
});
