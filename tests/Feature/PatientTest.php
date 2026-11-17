<?php

use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use App\Models\Patient;
use App\Services\PatientService;
use Database\Seeders\PatientSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::post('/_test/patients', function (StorePatientRequest $request) {
        $patient = app(PatientService::class)->create($request->validated());

        return response()->json(['id' => $patient->id, 'phone' => $patient->phone], 201);
    });

    Route::put('/_test/patients/{patient}', function (UpdatePatientRequest $request, string $patientId) {
        $patient = app(PatientService::class)->update(Patient::query()->findOrFail($patientId), $request->validated());

        return response()->json(['id' => $patient->id, 'phone' => $patient->phone]);
    });
});

it('creates a patient and normalizes the phone number', function () {
    $patient = app(PatientService::class)->create([
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555 12-34 56',
        'email' => null,
        'birth_date' => '1990-05-10',
        'gender' => 'female',
    ]);

    expect($patient->phone)->toBe('0555123456')
        ->and($patient->full_name)->toBe('Amel Bensaid')
        ->and($patient->age)->toBe(now()->year - 1990 - (now()->format('md') < '0510' ? 1 : 0));

    $this->assertDatabaseHas('patients', ['id' => $patient->id, 'phone' => '0555123456']);
});

it('rejects duplicate active phones after normalizing the request', function () {
    Patient::factory()->create(['phone' => '0555123456']);

    $this->postJson('/_test/patients', [
        'first_name' => 'Karim',
        'last_name' => 'Haddad',
        'phone' => '0555 12 34 56',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
});

it('allows a phone number to be reused after its patient is soft deleted', function () {
    $patient = Patient::factory()->create(['phone' => '0555123456']);
    $patient->delete();

    $this->postJson('/_test/patients', [
        'first_name' => 'Karim',
        'last_name' => 'Haddad',
        'phone' => '0555 12 34 56',
    ])->assertCreated()
        ->assertJsonPath('phone', '0555123456');
});

it('enforces active phone uniqueness in the database while permitting deleted duplicates', function () {
    $patient = Patient::factory()->create(['phone' => '0555123456']);

    expect(fn () => Patient::factory()->create(['phone' => '0555 12 34 56']))
        ->toThrow(QueryException::class);

    $patient->delete();
    $replacement = Patient::factory()->create(['phone' => '0555 12 34 56']);

    expect($replacement->phone)->toBe('0555123456');
});

it('searches patients by first name, last name, and normalized phone', function () {
    Patient::factory()->create([
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555123456',
    ]);
    Patient::factory()->create([
        'first_name' => 'Karim',
        'last_name' => 'Haddad',
        'phone' => '0666123456',
    ]);

    expect(Patient::query()->search('Amel')->count())->toBe(1)
        ->and(Patient::query()->search('Haddad')->count())->toBe(1)
        ->and(Patient::query()->search('0555 12 34 56')->count())->toBe(1)
        ->and(app(PatientService::class)->searchForSelect('0666 12 34 56'))->toHaveCount(1);
});

it('updates a patient while ignoring its own phone in uniqueness validation', function () {
    $patient = Patient::factory()->create([
        'first_name' => 'Ines',
        'last_name' => 'Kaci',
        'phone' => '0555123456',
    ]);

    $this->putJson("/_test/patients/{$patient->id}", [
        'first_name' => 'Ines',
        'last_name' => 'Kaci',
        'phone' => '0555 12 34 56',
    ])->assertOk()
        ->assertJsonPath('phone', '0555123456');
});

it('soft deletes a patient', function () {
    $patient = Patient::factory()->create();

    expect(app(PatientService::class)->delete($patient))->toBeTrue();

    $this->assertSoftDeleted('patients', ['id' => $patient->id]);
    expect(Patient::query()->find($patient->id))->toBeNull();
});

it('seeds twenty patients', function () {
    $this->seed(PatientSeeder::class);

    expect(Patient::query()->count())->toBe(20);
});
