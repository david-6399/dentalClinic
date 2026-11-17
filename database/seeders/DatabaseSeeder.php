<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        // $this->call(PageContentSeeder::class);
        $this->call(ServiceSeeder::class);
        $this->call(PatientSeeder::class);

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@clinic.test'],
            ['name' => 'Clinic Admin', 'password' => 'password'],
        );
        if (Schema::hasColumn('users', 'role')) {
            $admin->setAttribute('role', 'admin')->save();
        }
        $admin->syncRoles('admin');

        $receptionist = User::query()->firstOrCreate(
            ['email' => 'receptionist@clinic.test'],
            ['name' => 'Clinic Receptionist', 'password' => 'password'],
        );
        if (Schema::hasColumn('users', 'role')) {
            $receptionist->setAttribute('role', 'receptionist')->save();
        }
        $receptionist->syncRoles('receptionist');
    }
}
