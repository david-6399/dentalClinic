<?php

use App\Http\Requests\StoreDoctorRequest;
use App\Models\Doctor;
use App\Services\DoctorService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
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

it('searches doctors by name or specialty', function () {
    Doctor::factory()->create(['name' => 'Dr. Ali Benali', 'specialty' => 'Implantologie']);
    Doctor::factory()->create(['name' => 'Dr. Lila Hachemi', 'specialty' => 'Orthodontie']);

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
