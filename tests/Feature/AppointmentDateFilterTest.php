<?php

use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\ClinicOpeningHour;
use App\Models\ClinicSetting;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Services\AppointmentService;
use Carbon\Carbon;
use Livewire\Livewire;

function dateFilterSetup(): array
{
    return [
        Patient::factory()->create(['first_name' => 'Jean', 'last_name' => 'Filtre']),
        Doctor::factory()->create(),
        Service::factory()->create(),
    ];
}

function dateFilterAppointment(
    Patient $patient,
    Doctor $doctor,
    Service $service,
    string $startsAt,
    string $status = 'confirmed',
    string $source = 'phone',
): Appointment {
    return Appointment::query()->create([
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => Carbon::parse($startsAt, config('app.timezone')),
        'status' => $status,
        'source' => $source,
    ]);
}

function dateFilterSetClinicWeek(Weekday $startsOn): void
{
    ClinicSetting::query()->updateOrCreate(
        ['key' => 'week_starts_on'],
        ['value' => $startsOn->value],
    );

    ClinicOpeningHour::query()->delete();
    foreach (range(Weekday::sunday->value, Weekday::thursday->value) as $weekday) {
        ClinicOpeningHour::query()->create([
            'weekday' => $weekday,
            'opens_at' => '09:00',
            'closes_at' => '17:00',
        ]);
    }
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-23 10:00:00', 'Africa/Algiers'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('sets quick ranges from the database week start and deselects them after manual edits', function () {
    [$patient, $doctor, $service] = dateFilterSetup();
    foreach (range(1, 6) as $hour) {
        dateFilterAppointment($patient, $doctor, $service, "2026-11-23 {$hour}:00:00");
    }

    dateFilterSetClinicWeek(Weekday::sunday);
    $component = Livewire::test('pages::dashboard.appointement')
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->call('setRange', 'today')
        ->assertSet('dateFrom', '2026-11-23')
        ->assertSet('dateTo', '2026-11-23')
        ->assertSet('activeRange', 'today')
        ->assertSet('paginators.page', 1)
        ->call('setRange', 'tomorrow')
        ->assertSet('dateFrom', '2026-11-24')
        ->assertSet('dateTo', '2026-11-24')
        ->assertSet('activeRange', 'tomorrow')
        ->call('setRange', 'week')
        ->assertSet('dateFrom', '2026-11-22')
        ->assertSet('dateTo', '2026-11-28')
        ->assertSet('activeRange', 'week');

    dateFilterSetClinicWeek(Weekday::saturday);
    $component->call('setRange', 'week')
        ->assertSet('dateFrom', '2026-11-21')
        ->assertSet('dateTo', '2026-11-27');

    $component->set('dateFrom', '2026-11-22')
        ->assertSet('activeRange', '')
        ->assertSet('dateFrom', '2026-11-22')
        ->assertSet('dateTo', '2026-11-27')
        ->assertSet('paginators.page', 1)
        ->call('clearDateRange')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSet('activeRange', '');
});

it('filters inclusive day boundaries, one-sided dates, and reversed ranges', function () {
    [$patient, $doctor, $service] = dateFilterSetup();
    $appointments = collect([
        dateFilterAppointment($patient, $doctor, $service, '2026-11-22 23:59:00'),
        dateFilterAppointment($patient, $doctor, $service, '2026-11-23 00:00:00'),
        dateFilterAppointment($patient, $doctor, $service, '2026-11-23 23:59:00'),
        dateFilterAppointment($patient, $doctor, $service, '2026-11-24 00:00:00'),
        dateFilterAppointment($patient, $doctor, $service, '2026-11-24 23:59:00'),
        dateFilterAppointment($patient, $doctor, $service, '2026-11-25 00:00:00'),
    ]);
    $service = app(AppointmentService::class);

    $bounded = $service->paginate([
        'dateFrom' => '2026-11-23',
        'dateTo' => '2026-11-24',
    ]);
    $startOnly = $service->paginate(['dateFrom' => '2026-11-24']);
    $endOnly = $service->paginate(['dateTo' => '2026-11-23']);
    $reversed = $service->paginate([
        'dateFrom' => '2026-11-24',
        'dateTo' => '2026-11-23',
    ]);

    expect($bounded->total())->toBe(4)
        ->and($bounded->getCollection()->pluck('id')->all())->toBe($appointments->slice(1, 4)->pluck('id')->all())
        ->and($startOnly->getCollection()->pluck('id')->all())->toBe($appointments->slice(3, 3)->pluck('id')->all())
        ->and($endOnly->getCollection()->pluck('id')->all())->toBe($appointments->slice(0, 3)->pluck('id')->all())
        ->and($reversed->getCollection()->pluck('id')->all())->toBe($bounded->getCollection()->pluck('id')->all());
});

it('combines the date range with doctor, status, source, and patient search filters', function () {
    [$patient, $doctor, $service] = dateFilterSetup();
    $otherDoctor = Doctor::factory()->create();

    $matching = dateFilterAppointment($patient, $doctor, $service, '2026-11-23 09:00:00', 'pending', 'online');
    dateFilterAppointment($patient, $doctor, $service, '2026-11-23 10:00:00', 'confirmed', 'online');
    dateFilterAppointment($patient, $doctor, $service, '2026-11-24 09:00:00', 'pending', 'phone');
    dateFilterAppointment($patient, $otherDoctor, $service, '2026-11-23 11:00:00', 'pending', 'online');

    $results = app(AppointmentService::class)->paginate([
        'dateFrom' => '2026-11-23',
        'dateTo' => '2026-11-24',
        'doctor_id' => (string) $doctor->id,
        'status' => 'pending',
        'source' => 'online',
        'search' => 'Jean',
    ]);

    expect($results->total())->toBe(1)
        ->and($results->first()->id)->toBe($matching->id);
});

it('binds date filters to the URL and marks closed weekdays in the summary and appointment list', function () {
    [$patient, $doctor, $service] = dateFilterSetup();
    dateFilterSetClinicWeek(Weekday::sunday);
    dateFilterAppointment($patient, $doctor, $service, '2026-11-27 09:00:00');
    dateFilterAppointment($patient, $doctor, $service, '2026-11-28 09:00:00');

    Livewire::withQueryParams([
        'dateFrom' => '2026-11-27',
        'dateTo' => '2026-11-28',
    ])->test('pages::dashboard.appointement')
        ->assertSet('dateFrom', '2026-11-27')
        ->assertSet('dateTo', '2026-11-28')
        ->assertSee('2 appointments')
        ->assertSee('Closed: Fri, Sat')
        ->assertSee('Closed');

    Livewire::test('pages::dashboard.appointement')
        ->call('clearDateRange')
        ->set('dateFrom', '2026-12-01')
        ->set('dateTo', '2026-12-02')
        ->assertSee('No appointment in this period');
});
