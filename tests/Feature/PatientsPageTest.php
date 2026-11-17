<?php

use App\Livewire\Patients\Index;
use App\Models\Patient;
use App\Models\User;
use Livewire\Livewire;

it('renders the patient directory through its existing dashboard page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard/patients')
        ->assertOk()
        ->assertSee('Répertoire des patients')
        ->assertSee('Ajouter un patient');
});

it('creates a patient from the form and normalizes its phone', function () {
    Livewire::test(Index::class)
        ->call('openCreateForm')
        ->set('form.first_name', 'Amel')
        ->set('form.last_name', 'Bensaid')
        ->set('form.phone', '0555 12 34 56')
        ->set('form.email', '')
        ->set('form.birth_date', '')
        ->set('form.gender', 'female')
        ->set('form.address', '')
        ->set('form.notes', '')
        ->call('savePatient')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertDispatched('patient-notification');

    $this->assertDatabaseHas('patients', [
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555123456',
        'gender' => 'female',
    ]);
});

it('searches patients by their name or phone', function () {
    Patient::factory()->create([
        'first_name' => 'Karim',
        'last_name' => 'Haddad',
        'phone' => '0666123456',
    ]);
    Patient::factory()->create([
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0777123456',
    ]);

    Livewire::test(Index::class)
        ->set('search', 'Haddad')
        ->assertSee('Karim Haddad')
        ->assertDontSee('Amel Bensaid')
        ->set('search', '0777 12 34 56')
        ->assertSee('Amel Bensaid')
        ->assertDontSee('Karim Haddad');
});

it('shows duplicate-phone validation in French in the form', function () {
    Patient::factory()->create(['phone' => '0555123456']);

    Livewire::test(Index::class)
        ->call('openCreateForm')
        ->set('form.first_name', 'Amel')
        ->set('form.last_name', 'Bensaid')
        ->set('form.phone', '0555 12 34 56')
        ->call('savePatient')
        ->assertHasErrors('form.phone')
        ->assertSee('Ce numéro est déjà associé à un patient actif.');
});

it('edits a patient using the update request validation rules', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Ines',
        'last_name' => 'Kaci',
        'phone' => '0555123456',
    ]);

    Livewire::test(Index::class)
        ->call('editPatient', $patient->phone)
        ->assertSet('showForm', true)
        ->set('form.first_name', 'Ines Marie')
        ->set('form.last_name', 'Kaci')
        ->set('form.phone', '0555 12 34 56')
        ->set('form.email', '')
        ->set('form.birth_date', '')
        ->set('form.gender', '')
        ->set('form.address', '')
        ->set('form.notes', '')
        ->call('savePatient')
        ->assertHasNoErrors()
        ->assertDispatched('patient-notification');

    $this->assertDatabaseHas('patients', [
        'id' => $patient->id,
        'first_name' => 'Ines Marie',
        'phone' => '0555123456',
    ]);
});

it('requires confirmation before soft deleting a patient', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Nadia',
        'last_name' => 'Saidi',
        'phone' => '0666123456',
    ]);

    Livewire::test(Index::class)
        ->call('askToDelete', $patient->phone)
        ->assertSet('showDeleteConfirmation', true)
        ->assertSee('Nadia Saidi')
        ->call('deletePatient')
        ->assertSet('showDeleteConfirmation', false)
        ->assertDispatched('patient-notification');

    $this->assertSoftDeleted('patients', ['id' => $patient->id]);
});
