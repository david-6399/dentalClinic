<?php

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardStatsService;
use Carbon\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

it('fills missing appointment days and keeps cancelled and no-show statuses separate', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Africa/Algiers'));

    $doctor = Doctor::factory()->create();
    $service = Service::factory()->create();
    $patient = Patient::factory()->create();

    foreach ([
        ['2026-12-13 09:00:00', 'confirmed'],
        ['2026-12-13 10:00:00', 'cancelled'],
        ['2026-12-15 11:00:00', 'no_show'],
    ] as [$startsAt, $status]) {
        Appointment::query()->create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse($startsAt, 'Africa/Algiers'),
            'source' => 'phone',
            'status' => $status,
        ]);
    }

    $stats = app(DashboardStatsService::class);
    $daily = $stats->appointmentsPerDay(
        Carbon::parse('2026-12-12', 'Africa/Algiers'),
        Carbon::parse('2026-12-15', 'Africa/Algiers'),
    );

    expect($daily['data'])->toBe([0, 2, 0, 1])
        ->and($daily['labels'])->toHaveCount(4)
        ->and($stats->statusBreakdown(
            Carbon::parse('2026-12-12', 'Africa/Algiers'),
            Carbon::parse('2026-12-15', 'Africa/Algiers'),
        ))->toMatchArray([
            'confirmed' => 1,
            'cancelled' => 1,
            'no_show' => 1,
        ]);
});

it('groups services and booking sources and returns timezone-aware dashboard kpis', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Africa/Algiers'));

    $doctor = Doctor::factory()->create();
    $patient = Patient::factory()->create([
        'created_at' => Carbon::parse('2026-12-02 09:00:00', 'Africa/Algiers'),
    ]);
    Patient::factory()->create([
        'created_at' => Carbon::parse('2026-11-30 09:00:00', 'Africa/Algiers'),
    ]);
    $topService = Service::factory()->create(['name' => 'Détartrage']);
    $otherService = Service::factory()->create(['name' => 'Consultation']);

    foreach ([
        [$topService, '2026-12-15 09:00:00', 'online', 'pending'],
        [$topService, '2026-12-15 10:00:00', 'phone', 'cancelled'],
        [$otherService, '2026-12-14 10:00:00', 'walk_in', 'no_show'],
    ] as [$service, $startsAt, $source, $status]) {
        Appointment::query()->create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse($startsAt, 'Africa/Algiers'),
            'source' => $source,
            'status' => $status,
        ]);
    }

    $stats = app(DashboardStatsService::class);
    $from = Carbon::parse('2026-12-14', 'Africa/Algiers');
    $to = Carbon::parse('2026-12-15', 'Africa/Algiers');

    expect($stats->topServices($from, $to, 1))->toBe([
        ['id' => $topService->id, 'name' => 'Détartrage', 'count' => 2],
    ])
        ->and($stats->bookingSources($from, $to))->toMatchArray([
            'online' => 1,
            'phone' => 1,
            'walk_in' => 1,
        ])
        ->and($stats->kpis())->toBe([
            'appointments_today' => 2,
            'pending_online_requests' => 1,
            'new_patients_this_month' => 1,
        ]);
});

it('renders the overview appointments chart from dashboard statistics', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Africa/Algiers'));

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('appointments-per-day')
        ->assertSee('data-chart-type="line"', false)
        ->assertSee('Rendez-vous par jour');
});
