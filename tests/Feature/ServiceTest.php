<?php

use App\Http\Requests\StoreServiceRequest;
use App\Models\Doctor;
use App\Models\Service;
use App\Services\CatalogService;
use Database\Seeders\ServiceSeeder;
use Illuminate\Support\Facades\Validator;

it('creates a service and attaches its selected doctors', function () {
    $doctors = Doctor::factory()->count(2)->create();

    $service = app(CatalogService::class)->create([
        'name' => 'Détartrage',
        'description' => 'Nettoyage professionnel.',
        'duration_minutes' => 30,
        'price' => 3000,
        'doctor_ids' => $doctors->modelKeys(),
    ]);

    expect($service->slug)->toBe('detartrage')
        ->and($service->doctors->modelKeys())->toEqualCanonicalizing($doctors->modelKeys());

    $this->assertDatabaseHas('doctor_service', [
        'doctor_id' => $doctors->first()->id,
        'service_id' => $service->id,
    ]);
});

it('updates a service by synchronizing added and removed doctors', function () {
    $doctors = Doctor::factory()->count(3)->create();
    $service = app(CatalogService::class)->create([
        'name' => 'Consultation',
        'duration_minutes' => 20,
        'price' => 2000,
        'doctor_ids' => [$doctors[0]->id, $doctors[1]->id],
    ]);

    $updated = app(CatalogService::class)->update($service, [
        'name' => 'Consultation spécialisée',
        'duration_minutes' => 30,
        'price' => null,
        'doctor_ids' => [$doctors[1]->id, $doctors[2]->id],
    ]);

    expect($updated->slug)->toBe('consultation-specialisee')
        ->and($updated->doctors->modelKeys())->toEqualCanonicalizing([$doctors[1]->id, $doctors[2]->id])
        ->and($updated->price)->toBeNull();
});

it('requires at least one valid doctor when creating a service', function () {
    $validator = Validator::make([
        'name' => 'Consultation',
        'duration_minutes' => 20,
        'price' => 2000,
        'doctor_ids' => [],
    ], (new StoreServiceRequest)->rules());

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('doctor_ids'))->toBeTrue();

    $unknownDoctor = Validator::make([
        'name' => 'Consultation',
        'duration_minutes' => 20,
        'price' => 2000,
        'doctor_ids' => [999999],
    ], (new StoreServiceRequest)->rules());

    expect($unknownDoctor->fails())->toBeTrue()
        ->and($unknownDoctor->errors()->has('doctor_ids.0'))->toBeTrue();
});

it('searches services by name, slug, and description', function () {
    Service::factory()->create([
        'name' => 'Soin de carie',
        'slug' => 'soin-de-carie-test',
        'description' => 'Traitement restaurateur.',
    ]);
    Service::factory()->create([
        'name' => 'Implant',
        'slug' => 'implant-test',
        'description' => 'Pose implantaire.',
    ]);

    expect(Service::query()->search('carie')->count())->toBe(1)
        ->and(Service::query()->search('implant-test')->count())->toBe(1)
        ->and(Service::query()->search('restaurateur')->count())->toBe(1)
        ->and(Service::query()->search('introuvable')->count())->toBe(0);
});

it('soft deletes a service and toggles its active state', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $catalog = app(CatalogService::class);

    expect($catalog->toggleActive($service)->is_active)->toBeFalse()
        ->and($catalog->delete($service->fresh()))->toBeTrue();

    $this->assertSoftDeleted('services', ['id' => $service->id]);
});

it('seeds eight services, each attached to one to three seeded doctors', function () {
    $this->seed(ServiceSeeder::class);

    expect(Service::query()->count())->toBe(8)
        ->and(Doctor::query()->count())->toBe(3)
        ->and(Service::query()->withCount('doctors')->get()->every(
            fn (Service $service): bool => $service->doctors_count >= 1 && $service->doctors_count <= 3,
        ))->toBeTrue();
});
