<?php

use App\Enums\DoctorStatus;
use App\Enums\Weekday;
use App\Http\Requests\StoreDoctorRequest;
use App\Http\Resources\DoctorResource;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Services\DoctorService;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
});

it('creates a doctor record', function () {
    $service = app(DoctorService::class);

    $doctor = $service->create([
        'name' => 'Dr. Sabrina Djerbi',
        'specialty' => 'Endodontiste',
        'bio' => 'Spécialiste en traitements de canal.',
        'languages' => ['fr', 'en'],
        'phone' => '+213 555 111 222',
        'is_active' => true,
        'sort_order' => 10,
    ]);

    expect($doctor)->toBeInstanceOf(Doctor::class)
        ->and($doctor->name)->toBe('Dr. Sabrina Djerbi')
        ->and($doctor->specialty)->toBe('Endodontiste')
        ->and($doctor->is_active)->toBeTrue();

    $this->assertDatabaseHas('doctors', ['name' => 'Dr. Sabrina Djerbi', 'specialty' => 'Endodontiste']);
});

it('assigns sequential sort order and default languages when creating doctors', function () {
    Doctor::factory()->create(['sort_order' => 6]);

    $service = app(DoctorService::class);
    $first = $service->create([
        'name' => 'Dr. Amira Test',
        'specialty' => 'Orthodontiste',
    ]);
    $second = $service->create([
        'name' => 'Dr. Nabil Test',
        'specialty' => 'Implantologue',
    ]);

    expect($first->sort_order)->toBe(7)
        ->and($second->sort_order)->toBe(8)
        ->and($first->user_id)->toBeNull()
        ->and($second->user_id)->toBeNull()
        ->and($first->languages)->toBe(['fr', 'ar'])
        ->and($second->languages)->toBe(['fr', 'ar']);
});

it('creates factory doctors with sequential order and no user account', function () {
    $doctors = Doctor::factory()->count(3)->create();

    expect($doctors->pluck('sort_order')->all())->toBe([1, 2, 3])
        ->and($doctors->pluck('user_id')->unique()->all())->toBe([null]);
});

it('creates default weekday schedules through the factory and exposes loaded schedules in the resource', function () {
    $doctor = Doctor::factory()->withSchedules()->create();
    $doctor->load('schedules');
    $resource = DoctorResource::make($doctor)->resolve();
    $scheduleResource = $resource['schedules']->resolve(request())[0];

    expect($doctor->schedules)->toHaveCount(10)
        ->and($doctor->worksOn(Weekday::sunday))->toBeTrue()
        ->and($doctor->worksOn(Weekday::saturday))->toBeFalse()
        ->and($doctor->scheduleSummary())->toBe('Sun-Thu 09:00-17:00')
        ->and($scheduleResource)->toMatchArray([
            'weekday' => 0,
            'weekday_label' => 'Sunday',
            'start_time' => '09:00',
            'end_time' => '12:00',
        ]);
});

it('provides weekday labels in French with the English name as fallback', function () {
    expect(Weekday::sunday->label())->toBe('Sunday');

    app()->setLocale('fr');
    expect(Weekday::sunday->label())->toBe('Dimanche')
        ->and(Weekday::saturday->label())->toBe('Samedi');
});

it('updates a doctor record', function () {
    $doctor = Doctor::factory()->create([
        'name' => 'Dr. Old Name',
        'specialty' => 'Dentiste généraliste',
        'phone' => '+213 555 000 000',
    ]);

    $updated = app(DoctorService::class)->update($doctor, [
        'name' => 'Dr. New Name',
        'specialty' => 'Orthodontiste',
        'phone' => '+213 555 123 456',
    ]);

    expect($updated->name)->toBe('Dr. New Name')
        ->and($updated->specialty)->toBe('Orthodontiste')
        ->and($updated->phone)->toBe('+213 555 123 456');

    $this->assertDatabaseHas('doctors', ['id' => $doctor->id, 'name' => 'Dr. New Name']);
});

it('creates and replaces doctor schedules atomically', function () {
    $doctorService = app(DoctorService::class);
    $doctor = $doctorService->create([
        'name' => 'Dr. Schedule Test',
        'specialty' => 'Orthodontiste',
        'schedules' => [
            ['weekday' => 0, 'start_time' => '09:00', 'end_time' => '12:00'],
            ['weekday' => 0, 'start_time' => '13:00', 'end_time' => '17:00'],
        ],
    ]);

    expect($doctor->schedules)->toHaveCount(2)
        ->and($doctor->schedules[0]->weekday)->toBe(Weekday::sunday);

    $updated = $doctorService->update($doctor, [
        'name' => $doctor->name,
        'specialty' => $doctor->specialty,
        'schedules' => [
            ['weekday' => 6, 'start_time' => '08:30', 'end_time' => '12:30'],
        ],
    ]);

    expect($updated->schedules)->toHaveCount(1)
        ->and($updated->schedules[0]->weekday)->toBe(Weekday::saturday)
        ->and($updated->schedules[0]->start_time)->toStartWith('08:30');
});

it('rejects overlapping or reversed schedule blocks and accepts a gap', function () {
    $base = [
        'name' => 'Dr. Valid Schedule',
        'specialty' => 'Orthodontiste',
        'schedules' => [
            ['weekday' => '0', 'start_time' => '09:00', 'end_time' => '12:00'],
            ['weekday' => '0', 'start_time' => '13:00', 'end_time' => '17:00'],
        ],
    ];
    $valid = Validator::make($base, (new StoreDoctorRequest)->rules());

    expect($valid->fails())->toBeFalse();

    $overlap = Validator::make([
        ...$base,
        'schedules' => [
            ['weekday' => '0', 'start_time' => '09:00', 'end_time' => '12:00'],
            ['weekday' => '0', 'start_time' => '11:00', 'end_time' => '14:00'],
        ],
    ], (new StoreDoctorRequest)->rules());

    expect($overlap->fails())->toBeTrue()
        ->and(collect($overlap->errors()->all())->contains(fn (string $message): bool => str_contains($message, 'Sunday: 09:00-12:00 overlaps 11:00-14:00')))->toBeTrue();

    $reversed = Validator::make([
        ...$base,
        'schedules' => [
            ['weekday' => '0', 'start_time' => '12:00', 'end_time' => '09:00'],
        ],
    ], (new StoreDoctorRequest)->rules());

    expect($reversed->fails())->toBeTrue()
        ->and($reversed->errors()->has('schedules.0.end_time'))->toBeTrue();
});

it('checks schedule intervals in Africa Algiers time and requires one uninterrupted block', function () {
    $doctor = Doctor::factory()->create();
    app(DoctorService::class)->syncSchedules($doctor, [
        ['weekday' => 0, 'start_time' => '09:00', 'end_time' => '12:00'],
        ['weekday' => 0, 'start_time' => '13:00', 'end_time' => '17:00'],
    ]);
    $doctorService = app(DoctorService::class);

    expect($doctorService->isWithinSchedule(
        $doctor,
        Carbon::parse('2026-11-22 09:30:00', 'Africa/Algiers'),
        Carbon::parse('2026-11-22 10:30:00', 'Africa/Algiers'),
    ))->toBeTrue()
        ->and($doctorService->isWithinSchedule(
            $doctor,
            Carbon::parse('2026-11-22 12:30:00', 'Africa/Algiers'),
            Carbon::parse('2026-11-22 13:30:00', 'Africa/Algiers'),
        ))->toBeFalse()
        ->and($doctorService->isWithinSchedule(
            $doctor,
            Carbon::parse('2026-11-22 11:30:00', 'Africa/Algiers'),
            Carbon::parse('2026-11-22 12:30:00', 'Africa/Algiers'),
        ))->toBeFalse()
        ->and($doctorService->isWithinSchedule(
            $doctor,
            Carbon::parse('2026-11-27 09:30:00', 'Africa/Algiers'),
            Carbon::parse('2026-11-27 10:30:00', 'Africa/Algiers'),
        ))->toBeFalse();
});

it('searches doctors by name or specialty', function () {
    Doctor::factory()->create([
        'name' => 'Dr. Ali Benali',
        'specialty' => 'Implantologie',
        'email' => 'ali.benali@example.test',
    ]);
    Doctor::factory()->create([
        'name' => 'Dr. Lila Hachemi',
        'specialty' => 'Orthodontie',
        'email' => 'lila.hachemi@example.test',
    ]);

    expect(Doctor::query()->search('ali')->count())->toBe(1)
        ->and(Doctor::query()->search('orthodontie')->count())->toBe(1)
        ->and(Doctor::query()->search('boulanger')->count())->toBe(0);
});

it('toggles a doctor active state', function () {
    $doctor = Doctor::factory()->create(['is_active' => true]);

    $result = app(DoctorService::class)->toggleActive($doctor);

    expect($result->is_active)->toBeFalse()
        ->and($doctor->fresh()->is_active)->toBeFalse();
});

it('archives a doctor without removing service links or appointments', function () {
    $doctor = Doctor::factory()->create(['is_active' => true]);
    app(DoctorService::class)->syncSchedules($doctor, [
        ['weekday' => 0, 'start_time' => '09:00', 'end_time' => '12:00'],
    ]);
    $service = Service::factory()->create();
    $service->doctors()->attach($doctor);
    $appointment = Appointment::query()->create([
        'patient_id' => Patient::factory()->create()->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => now()->addDay(),
        'source' => 'phone',
        'status' => 'confirmed',
    ]);

    expect(app(DoctorService::class)->delete($doctor))->toBeTrue();
    $archived = Doctor::withTrashed()->findOrFail($doctor->id);

    expect($archived->is_active)->toBeFalse()
        ->and($archived->deleted_at)->not->toBeNull()
        ->and($archived->schedules()->count())->toBe(1)
        ->and($service->doctors()->withTrashed()->whereKey($doctor->id)->exists())->toBeTrue()
        ->and($appointment->fresh()->deleted_at)->toBeNull();
});

it('restores a doctor as active with service links and appointments visible', function () {
    $doctor = Doctor::factory()->create(['is_active' => true]);
    app(DoctorService::class)->syncSchedules($doctor, [
        ['weekday' => 1, 'start_time' => '10:00', 'end_time' => '14:00'],
    ]);
    $service = Service::factory()->create();
    $service->doctors()->attach($doctor);
    Appointment::query()->create([
        'patient_id' => Patient::factory()->create()->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => now()->addDay(),
        'source' => 'phone',
        'status' => 'confirmed',
    ]);
    app(DoctorService::class)->delete($doctor);

    $restored = app(DoctorService::class)->restore($doctor->id);

    expect($restored->is_active)->toBeTrue()
        ->and($restored->trashed())->toBeFalse()
        ->and($restored->services()->count())->toBe(1)
        ->and($restored->appointments()->count())->toBe(1)
        ->and($restored->schedules()->count())->toBe(1);
});

it('refuses permanent deletion for active or soft-deleted appointment history', function () {
    $service = Service::factory()->create();
    $doctorWithAppointment = Doctor::factory()->create();
    $doctorWithDeletedAppointment = Doctor::factory()->create();

    foreach ([$doctorWithAppointment, $doctorWithDeletedAppointment] as $doctor) {
        $appointment = Appointment::query()->create([
            'patient_id' => Patient::factory()->create()->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'starts_at' => now()->addDay(),
            'source' => 'phone',
            'status' => 'confirmed',
        ]);

        if ($doctor->is($doctorWithDeletedAppointment)) {
            $appointment->delete();
        }
    }

    $doctors = app(DoctorService::class);
    expect(fn () => $doctors->forceDelete($doctorWithAppointment->id))
        ->toThrow(DomainException::class, 'This doctor has appointment history and cannot be permanently deleted.');
    expect(fn () => $doctors->forceDelete($doctorWithDeletedAppointment->id))
        ->toThrow(DomainException::class, 'This doctor has appointment history and cannot be permanently deleted.');
});

it('permanently deletes a doctor without appointment history and detaches services', function () {
    $doctor = Doctor::factory()->create();
    app(DoctorService::class)->syncSchedules($doctor, [
        ['weekday' => 1, 'start_time' => '10:00', 'end_time' => '14:00'],
    ]);
    $service = Service::factory()->create();
    $service->doctors()->attach($doctor);

    expect(app(DoctorService::class)->forceDelete($doctor->id))->toBeTrue()
        ->and(Doctor::withTrashed()->find($doctor->id))->toBeNull()
        ->and(DB::table('doctor_service')->where('doctor_id', $doctor->id)->exists())->toBeFalse()
        ->and(DB::table('doctor_schedules')->where('doctor_id', $doctor->id)->exists())->toBeFalse();
});

it('filters doctors by each status enum case', function () {
    $active = Doctor::factory()->create(['name' => 'Dr. Status Active', 'is_active' => true]);
    $inactive = Doctor::factory()->inactive()->create(['name' => 'Dr. Status Inactive']);
    $archived = Doctor::factory()->create(['name' => 'Dr. Status Archived']);
    app(DoctorService::class)->delete($archived);
    $service = app(DoctorService::class);

    expect($service->paginate(['status' => DoctorStatus::active])->getCollection()->modelKeys())
        ->toContain($active->id)
        ->not->toContain($inactive->id, $archived->id);
    expect($service->paginate(['status' => DoctorStatus::inactive])->getCollection()->modelKeys())
        ->toContain($inactive->id)
        ->not->toContain($active->id, $archived->id);
    expect($service->paginate(['status' => DoctorStatus::archived])->getCollection()->modelKeys())
        ->toContain($archived->id)
        ->not->toContain($active->id, $inactive->id);
});

it('provides translated doctor status labels with English fallback', function () {
    expect(DoctorStatus::active->label())->toBe('Active');

    app()->setLocale('fr');
    expect(DoctorStatus::active->label())->toBe('Actif')
        ->and(DoctorStatus::inactive->label())->toBe('Inactif')
        ->and(DoctorStatus::archived->label())->toBe('Archivé');
});

it('stores and replaces a photo media item, then clears it', function () {
    if (! extension_loaded('gd') && ! extension_loaded('imagick')) {
        $this->markTestSkipped('GD or Imagick is required for synchronous photo conversions.');
    }

    $service = app(DoctorService::class);
    $doctor = Doctor::factory()->create();

    $first = UploadedFile::fake()->image('first.jpg', 300, 300);
    $service->update($doctor, ['name' => $doctor->name, 'specialty' => $doctor->specialty, 'photo' => $first]);

    expect($doctor->fresh()->getMedia('photo'))->toHaveCount(1)
        ->and($doctor->fresh()->photo_url)->not->toBe(asset('images/doctor-placeholder.svg'));

    $second = UploadedFile::fake()->image('second.jpg', 250, 250);
    $service->update($doctor, ['name' => $doctor->name, 'specialty' => $doctor->specialty, 'photo' => $second]);

    expect($doctor->fresh()->getMedia('photo'))->toHaveCount(1)
        ->and($doctor->fresh()->photo_url)->not->toBe(asset('images/doctor-placeholder.svg'));

    $service->update($doctor, ['name' => $doctor->name, 'specialty' => $doctor->specialty, 'remove_photo' => true]);

    expect($doctor->fresh()->getMedia('photo'))->toHaveCount(0)
        ->and($doctor->fresh()->photo_url)->toBe(asset('images/doctor-placeholder.svg'));
});

it('returns the placeholder photo url when no photo is attached', function () {
    $doctor = Doctor::factory()->create();

    expect($doctor->photo_url)->toBe(asset('images/doctor-placeholder.svg'))
        ->and($doctor->photo_thumb_url)->toBe(asset('images/doctor-placeholder.svg'));
});

it('rejects non-image uploads in the doctor request validation', function () {
    $validator = Validator::make([
        'photo' => UploadedFile::fake()->create('document.pdf', 120, 'application/pdf'),
    ], (new StoreDoctorRequest)->rules());

    expect($validator->fails())->toBeTrue();
});
