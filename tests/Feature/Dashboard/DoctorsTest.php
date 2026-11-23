<?php

use App\Enums\Weekday;
use App\Livewire\Forms\DoctorForm;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Services\DoctorService;
use Database\Seeders\DoctorSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('lists seeded doctors', function () {
    $this->seed(DoctorSeeder::class);

    Livewire::test('pages::dashboard.doctors')
        ->assertSee('Dr. Amel Bensaid')
        ->assertSee('Dr. Karim Haddad')
        ->assertSee('Dr. Lila Messaoudi');

    expect(Doctor::query()->where('email', 'amel.bensaid@clinic.test')->firstOrFail()->schedules)->toHaveCount(10)
        ->and(Doctor::query()->where('email', 'karim.haddad@clinic.test')->firstOrFail()->schedules)->toHaveCount(10)
        ->and(Doctor::query()->where('email', 'lila.messaoudi@clinic.test')->firstOrFail()->schedules->first()->weekday)->toBe(Weekday::saturday);
});

it('filters doctors by search', function () {
    Doctor::factory()->create(['name' => 'Dr. Search Match', 'specialty' => 'Implantology']);
    Doctor::factory()->create(['name' => 'Dr. Other Doctor', 'specialty' => 'Orthodontics']);

    Livewire::test('pages::dashboard.doctors')
        ->set('search', 'implantology')
        ->assertSee('Dr. Search Match')
        ->assertDontSee('Dr. Other Doctor');
});

it('filters doctors by active status', function () {
    Doctor::factory()->create(['name' => 'Dr. Available', 'is_active' => true]);
    Doctor::factory()->inactive()->create(['name' => 'Dr. On Leave']);

    Livewire::test('pages::dashboard.doctors')
        ->set('statusFilter', 'inactive')
        ->assertSee('Dr. On Leave')
        ->assertDontSee('Dr. Available');
});

it('resets pagination when search changes', function () {
    Doctor::factory()->count(8)->create();

    Livewire::test('pages::dashboard.doctors')
        ->call('nextPage')
        ->assertSet('paginators.page', 2)
        ->set('search', 'no matching doctor')
        ->assertSet('paginators.page', 1)
        ->assertSee('Showing 0 doctors');
});

it('validates required fields when creating a doctor', function () {
    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->call('saveDoctor')
        ->assertHasErrors([
            'form.name' => 'required',
            'form.specialty' => 'required',
        ])
        ->assertSet('formReady', true)
        ->assertNotDispatched('close-modal')
        ->call('resetForm')
        ->assertSet('form.name', '')
        ->assertSet('formReady', false)
        ->assertHasNoErrors();
});

it('shows overlap errors on the schedule block that conflicts', function () {
    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->set('form.name', 'Dr. Overlap')
        ->set('form.specialty', 'Orthodontiste')
        ->set('form.schedules.1.start_time', '11:00')
        ->call('saveDoctor')
        ->assertHasErrors(['form.schedules.0.start_time'])
        ->assertSee('Sunday: 09:00-12:00 overlaps 11:00-17:00');
});

it('edits working hours in the existing doctor form', function () {
    $doctor = Doctor::factory()->withSchedules()->create();

    Livewire::test('pages::dashboard.doctors')
        ->call('editDoctor', $doctor->id)
        ->assertSet('form.schedules.0.weekday', 0)
        ->assertSee('Working hours')
        ->set('form.schedules.0.start_time', '08:30')
        ->call('saveDoctor')
        ->assertHasNoErrors();

    expect($doctor->schedules()->where('weekday', 0)->first()->start_time)->toStartWith('08:30');
});

it('copies working hours to working days and shows the schedule summary in the doctor list', function () {
    $doctor = Doctor::factory()->withSchedules()->create();

    Livewire::test('pages::dashboard.doctors')
        ->assertSee('Sun-Thu 09:00-17:00')
        ->call('editDoctor', $doctor->id)
        ->set('form.schedules.0.start_time', '08:00')
        ->call('copyFirstWorkingDaySchedule')
        ->assertSet('form.schedules.2.start_time', '08:00')
        ->call('toggleScheduleDay', 5)
        ->assertSet('form.schedules.10.weekday', 5)
        ->call('addScheduleBlock', 5)
        ->assertSet('form.schedules.12.weekday', 5)
        ->call('removeScheduleBlock', 12)
        ->assertCount('form.schedules', 12);
});

it('rejects invalid language codes', function () {
    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->set('form.name', 'Dr. Invalid Language')
        ->set('form.specialty', 'Orthodontiste')
        ->set('form.languages', ['xx'])
        ->call('saveDoctor')
        ->assertHasErrors(['form.languages.0']);
});

it('rejects duplicate email addresses', function () {
    app(DoctorService::class)->create([
        'name' => 'Dr. Existing Email',
        'specialty' => 'Orthodontiste',
        'email' => 'duplicate@clinic.test',
    ]);

    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->set('form.name', 'Dr. Duplicate Email')
        ->set('form.specialty', 'Implantologue')
        ->set('form.email', 'duplicate@clinic.test')
        ->call('saveDoctor')
        ->assertHasErrors(['form.email' => 'unique']);
});

it('rejects biographies longer than 1000 characters', function () {
    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->set('form.name', 'Dr. Long Biography')
        ->set('form.specialty', 'Implantologue')
        ->set('form.bio', str_repeat('a', 1001))
        ->call('saveDoctor')
        ->assertHasErrors(['form.bio' => 'max']);
});

it('creates a doctor with a photo', function () {
    if (! extension_loaded('gd') && ! extension_loaded('imagick')) {
        $this->markTestSkipped('GD or Imagick is required for synchronous photo conversions.');
    }

    Storage::fake('public');

    Livewire::test('pages::dashboard.doctors')
        ->call('prepareCreate')
        ->set('form.name', 'Dr. Photo Test')
        ->set('form.specialty', 'Endodontics')
        ->set('form.email', 'photo.test@clinic.test')
        ->set('form.years_of_experience', '12')
        ->set('form.is_active', true)
        ->set('form.photo', UploadedFile::fake()->createWithContent(
            'doctor.png',
            file_get_contents(base_path('image.png')),
        ))
        ->call('saveDoctor');

    $doctor = Doctor::query()->where('email', 'photo.test@clinic.test')->firstOrFail();

    expect($doctor->years_of_experience)->toBe(12)
        ->and($doctor->getMedia('photo'))->toHaveCount(1)
        ->and(Storage::disk('public')->allFiles())->not->toBeEmpty();
});

it('updates an existing doctor', function () {
    $doctor = Doctor::factory()->create([
        'name' => 'Dr. Before Edit',
        'years_of_experience' => 3,
        'email' => 'editing@clinic.test',
        'bio' => 'Existing biography',
        'languages' => ['ar', 'en'],
    ]);

    Livewire::test('pages::dashboard.doctors')
        ->call('editDoctor', $doctor->id)
        ->assertSet('form.name', 'Dr. Before Edit')
        ->assertSet('form.specialty', $doctor->specialty)
        ->assertSet('form.email', 'editing@clinic.test')
        ->assertSet('form.bio', 'Existing biography')
        ->assertSet('form.languages', ['ar', 'en'])
        ->set('form.name', 'Dr. After Edit')
        ->set('form.years_of_experience', '8')
        ->set('form.is_active', false)
        ->call('saveDoctor')
        ->assertDispatched('close-modal', name: 'doctor-form');

    expect($doctor->fresh()->name)->toBe('Dr. After Edit')
        ->and($doctor->fresh()->years_of_experience)->toBe(8)
        ->and($doctor->fresh()->is_active)->toBeFalse();
});

it('archives a doctor through the confirmation modal', function () {
    $doctor = Doctor::factory()->create();

    Livewire::test('pages::dashboard.doctors')
        ->call('deleteDoctor', $doctor->id)
        ->assertSee('Archive')
        ->assertSee('Delete permanently')
        ->assertDispatched('close-modal', name: 'doctor-delete')
        ->assertDispatched('doctor-notification', message: 'Doctor archived');

    $this->assertSoftDeleted('doctors', ['id' => $doctor->id]);
    expect(Doctor::query()->find($doctor->id))->toBeNull()
        ->and(Doctor::withTrashed()->findOrFail($doctor->id)->is_active)->toBeFalse();
});

it('renders one doctor archive dialog for the page regardless of row count', function () {
    $doctors = Doctor::factory()->count(3)->create();

    $component = Livewire::test('pages::dashboard.doctors');

    expect(substr_count($component->html(), 'id="doctor-delete-title"'))->toBe(1);
});

it('restores archived doctors from the archived filter', function () {
    $doctor = Doctor::factory()->create();
    $service = Service::factory()->create(['name' => 'Archived Doctor Service']);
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

    Livewire::test('pages::dashboard.doctors')
        ->set('statusFilter', 'archived')
        ->assertSee($doctor->name)
        ->assertSee('Deleted on')
        ->assertSee($service->name)
        ->assertSee('Appointments')
        ->assertSee('1')
        ->call('restoreDoctor', $doctor->id)
        ->assertDispatched('doctor-notification', message: 'Doctor restored and set to active');

    expect($doctor->fresh()->is_active)->toBeTrue();
});

it('shows permanent deletion refusal inside the doctor confirmation modal', function () {
    $doctor = Doctor::factory()->create();
    Appointment::query()->create([
        'patient_id' => Patient::factory()->create()->id,
        'doctor_id' => $doctor->id,
        'service_id' => Service::factory()->create()->id,
        'starts_at' => now()->addDay(),
        'source' => 'phone',
        'status' => 'confirmed',
    ]);

    Livewire::test('pages::dashboard.doctors')
        ->call('forceDeleteDoctor', $doctor->id)
        ->assertNotDispatched('close-modal')
        ->assertSee('This doctor has appointment history and cannot be permanently deleted.');

    expect($doctor->fresh())->not->toBeNull();
});

it('shows database-backed statistics', function () {
    Doctor::factory()->create(['specialty' => 'Implantology', 'is_active' => true]);
    Doctor::factory()->create(['specialty' => 'Implantology', 'is_active' => false]);
    Doctor::factory()->create(['specialty' => 'Orthodontics', 'is_active' => true]);

    Livewire::test('pages::dashboard.doctors')
        ->assertSeeInOrder([
            'Total doctors',
            '3',
            'Available',
            '2',
            'Specialties',
            '2',
            'Patient panel',
            '0',
        ]);
});

it('does not keep a doctor list in public component properties', function () {
    $component = Livewire::test('pages::dashboard.doctors')->instance();
    $properties = $component->all();

    expect($properties)->not->toHaveKey('doctors')
        ->and($properties['form'])->toBeInstanceOf(DoctorForm::class);

    foreach ($properties as $value) {
        expect($value)->not->toBeInstanceOf(Model::class)
            ->not->toBeInstanceOf(Collection::class);
    }

    foreach ($properties['form']->all() as $value) {
        expect($value)->not->toBeInstanceOf(Model::class)
            ->not->toBeInstanceOf(Collection::class);
    }
});
