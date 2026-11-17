<?php

use App\Models\Doctor;
use App\Models\Service;
use Livewire\Livewire;

it('lists services and filters by search and active status on the existing page', function () {
    $doctor = Doctor::factory()->create(['name' => 'Dr. Amel Bensaid']);
    $active = Service::factory()->create([
        'name' => 'Détartrage',
        'is_active' => true,
        'price' => 3000,
    ]);
    $active->doctors()->attach($doctor);
    Service::factory()->inactive()->create(['name' => 'Blanchiment']);

    Livewire::test('pages::dashboard.service')
        ->assertSee('Détartrage')
        ->assertSee('Dr. Amel Bensaid')
        ->assertSee('3 000 DA')
        ->set('search', 'Détartrage')
        ->assertSee('Détartrage')
        ->assertDontSee('Blanchiment')
        ->set('search', '')
        ->set('activeFilter', 'inactive')
        ->assertSee('Blanchiment')
        ->assertDontSee('Détartrage');
});

it('creates a service from the existing page and associates selected doctors', function () {
    $doctor = Doctor::factory()->create(['name' => 'Dr. Karim Haddad']);

    Livewire::test('pages::dashboard.service')
        ->call('openCreateForm')
        ->set('form.name', 'Consultation')
        ->set('form.description', 'Examen initial.')
        ->set('form.duration_minutes', '20')
        ->set('form.price', '2000')
        ->set('form.doctor_ids', [(string) $doctor->id])
        ->call('saveService')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertDispatched('service-notification');

    $service = Service::query()->where('slug', 'consultation')->firstOrFail();

    expect($service->doctors->modelKeys())->toBe([$doctor->id]);
});

it('rejects a service without any selected doctors', function () {
    Livewire::test('pages::dashboard.service')
        ->call('openCreateForm')
        ->set('form.name', 'Soin de carie')
        ->set('form.duration_minutes', '45')
        ->call('saveService')
        ->assertHasErrors(['form.doctor_ids']);

    expect(Service::query()->count())->toBe(0);
});

it('updates service fields and synchronizes its selected doctors', function () {
    $doctors = Doctor::factory()->count(3)->create();
    $service = Service::factory()->create([
        'name' => 'Détartrage',
        'duration_minutes' => 30,
        'price' => 3000,
    ]);
    $service->doctors()->attach([$doctors[0]->id, $doctors[1]->id]);

    Livewire::test('pages::dashboard.service')
        ->call('editService', $service->id)
        ->assertSet('form.doctor_ids', [$doctors[0]->id, $doctors[1]->id])
        ->set('form.name', 'Détartrage approfondi')
        ->set('form.doctor_ids', [$doctors[1]->id, $doctors[2]->id])
        ->call('saveService')
        ->assertHasNoErrors()
        ->assertDispatched('service-notification');

    expect($service->fresh()->slug)->toBe('detartrage-approfondi')
        ->and($service->fresh()->doctors->modelKeys())->toEqualCanonicalizing([$doctors[1]->id, $doctors[2]->id]);
});

it('toggles service availability and confirms deletion on the same page', function () {
    $service = Service::factory()->create(['name' => 'Extraction', 'is_active' => true]);

    Livewire::test('pages::dashboard.service')
        ->call('toggleService', $service->id)
        ->assertDispatched('service-notification')
        ->call('askToDelete', $service->id)
        ->assertSet('showDeleteConfirmation', true)
        ->assertSee('Extraction')
        ->call('deleteService')
        ->assertSet('showDeleteConfirmation', false)
        ->assertDispatched('service-notification');

    expect($service->fresh()->is_active)->toBeFalse();
    $this->assertSoftDeleted('services', ['id' => $service->id]);
});
