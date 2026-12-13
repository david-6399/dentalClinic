<?php

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\GlobalSearchService;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

function globalSearchAppointment(Patient $patient, Doctor $doctor, Service $service): Appointment
{
    return Appointment::query()->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => Carbon::parse('2026-12-11 10:00:00', config('app.timezone')),
        'ends_at' => Carbon::parse('2026-12-11 10:30:00', config('app.timezone')),
        'source' => 'phone',
        'status' => 'pending',
    ]);
}

it('searches patient full names in either order', function () {
    Patient::factory()->create([
        'first_name' => 'Meriem',
        'last_name' => 'Belkacem',
        'phone' => '0555123456',
    ]);

    $search = app(GlobalSearchService::class);

    expect($search->search('Meriem Belkacem')['patients'])->toHaveCount(1)
        ->and($search->search('Belkacem Meriem')['patients'])->toHaveCount(1);
});

it('finds patients using normalized and spaced phone numbers', function () {
    Patient::factory()->create([
        'first_name' => 'Nadia',
        'last_name' => 'Cherif',
        'phone' => '0555123456',
    ]);

    $search = app(GlobalSearchService::class);

    foreach (['0555 12 34 56', '0555123456', '555123456'] as $term) {
        expect($search->search($term)['patients'])->toHaveCount(1);
    }
});

it('searches patients by email', function () {
    Patient::factory()->create([
        'first_name' => 'Samir',
        'last_name' => 'Hamidi',
        'email' => 'samir.hamidi@example.test',
    ]);

    expect(app(GlobalSearchService::class)->search('samir.hamidi@example.test')['patients'])->toHaveCount(1);
});

it('searches services and doctors by their names', function () {
    Service::factory()->create(['name' => 'Implant dentaire premium']);
    Doctor::factory()->create(['name' => 'Dr. Yacine Amrani']);

    $search = app(GlobalSearchService::class);

    expect($search->search('Implant dentaire')['services'])->toHaveCount(1)
        ->and($search->search('Yacine Amrani')['doctors'])->toHaveCount(1);
});

it('does not return archived doctors', function () {
    $doctor = Doctor::factory()->create(['name' => 'Dr. Archived Search']);
    $doctor->delete();

    expect(app(GlobalSearchService::class)->search('Archived Search')['doctors'])->toBeEmpty();
});

it('returns no results for a one-character term', function () {
    Doctor::factory()->create(['name' => 'Dr. Amina Bensaid']);

    expect(app(GlobalSearchService::class)->search('A'))
        ->toBe([
            'patients' => [],
            'appointments' => [],
            'doctors' => [],
            'services' => [],
        ]);
});

it('treats SQL LIKE wildcards as literal search characters', function () {
    Service::factory()->create(['name' => 'Soin 100% dentaire']);
    Service::factory()->create(['name' => 'Soin 1000 dentaire']);

    $results = app(GlobalSearchService::class)->search('100% dentaire');

    expect($results['services'])->toHaveCount(1)
        ->and($results['services'][0]['title'])->toBe('Soin 100% dentaire');
});

it('finds appointments using the patient name and returns the matching list URL', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Amina',
        'last_name' => 'Mansouri',
    ]);
    $doctor = Doctor::factory()->create(['name' => 'Dr. Search Doctor']);
    $service = Service::factory()->create(['name' => 'Search Service']);
    globalSearchAppointment($patient, $doctor, $service);

    $results = app(GlobalSearchService::class)->search('Amina Mansouri');

    expect($results['appointments'])->toHaveCount(1)
        ->and($results['appointments'][0]['title'])->toBe('Amina Mansouri')
        ->and($results['appointments'][0]['url'])->toContain('/dashboard/appointments?search=Amina%20Mansouri');
});

it('refreshes appointment search fields when a related name changes', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Before',
        'last_name' => 'Update',
    ]);
    $doctor = Doctor::factory()->create();
    $service = Service::factory()->create();
    $appointment = globalSearchAppointment($patient, $doctor, $service);

    $patient->update(['first_name' => 'After']);

    expect($appointment->fresh()->search_patient_name)->toBe('After Update')
        ->and(app(GlobalSearchService::class)->search('After Update')['appointments'])->toHaveCount(1);
});

it('refreshes appointment search fields when the doctor or service name changes', function () {
    $patient = Patient::factory()->create();
    $doctor = Doctor::factory()->create(['name' => 'Dr. Old Name']);
    $service = Service::factory()->create(['name' => 'Old Service']);
    $appointment = globalSearchAppointment($patient, $doctor, $service);

    $doctor->update(['name' => 'Dr. Updated Name']);
    $service->update(['name' => 'Updated Service']);

    expect($appointment->fresh()->search_doctor_name)->toBe('Dr. Updated Name')
        ->and($appointment->fresh()->search_service_name)->toBe('Updated Service')
        ->and(app(GlobalSearchService::class)->search('Updated Name')['appointments'])->toHaveCount(1)
        ->and(app(GlobalSearchService::class)->search('Updated Service')['appointments'])->toHaveCount(1);
});

it('allows doctor-role users the same results because no per-doctor policy exists', function () {
    $user = User::factory()->doctor()->create();
    $doctor = Doctor::factory()->create();
    $otherDoctor = Doctor::factory()->create();
    $service = Service::factory()->create();
    $patient = Patient::factory()->create([
        'first_name' => 'Restricted',
        'last_name' => 'Patient',
    ]);
    $otherPatient = Patient::factory()->create([
        'first_name' => 'Other',
        'last_name' => 'Patient',
    ]);
    globalSearchAppointment($patient, $doctor, $service);
    globalSearchAppointment($otherPatient, $otherDoctor, $service);
    $this->actingAs($user);

    $results = app(GlobalSearchService::class)->search('Patient');

    expect($results['patients'])->toHaveCount(2)
        ->and($results['appointments'])->toHaveCount(2);
});

it('renders the dashboard search control for authenticated staff', function () {
    $this->get(route('dashboard.appointments'))
        ->assertOk()
        ->assertSee('dashboard-global-search');
});

it('binds appointment list search state to the query string', function () {
    Livewire::withQueryParams(['search' => 'Amina'])
        ->test('pages::dashboard.appointement')
        ->assertSet('search', 'Amina');
});

it('provides the clinic reindex command for deployments', function () {
    $this->artisan('clinic:reindex')->assertSuccessful();
});
