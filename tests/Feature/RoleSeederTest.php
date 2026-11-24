<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;

it('seeds exactly the three application roles', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['admin', 'doctor', 'receptionist'])
        ->and(User::where('email', 'admin@clinic.test')->firstOrFail()->hasRole('admin'))->toBeTrue()
        ->and(User::where('email', 'receptionist@clinic.test')->firstOrFail()->hasRole('receptionist'))->toBeTrue();
});

it('assigns the requested role from each user factory state', function () {
    $this->seed(RoleSeeder::class);

    expect(User::factory()->admin()->create()->hasRole('admin'))->toBeTrue()
        ->and(User::factory()->receptionist()->create()->hasRole('receptionist'))->toBeTrue()
        ->and(User::factory()->doctor()->create()->hasRole('doctor'))->toBeTrue();
});
