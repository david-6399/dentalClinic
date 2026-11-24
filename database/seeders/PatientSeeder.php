<?php

namespace Database\Seeders;

use App\Models\Patient;
use Illuminate\Database\Seeder;

class PatientSeeder extends Seeder
{
    public function run(): void
    {
        $firstNames = [
            'Amel', 'Yacine', 'Nadia', 'Karim', 'Lina', 'Samir', 'Meriem', 'Riad',
            'Ines', 'Sofiane', 'Amina', 'Mehdi', 'Leila', 'Nassim', 'Sarah',
            'Walid', 'Kenza', 'Ilyes', 'Dounia', 'Adel',
        ];
        $lastNames = [
            'Bensaid', 'Bouzid', 'Benali', 'Haddad', 'Mansouri', 'Khelifi', 'Saidi',
            'Messaoudi', 'Belkacem', 'Amrani', 'Cherif', 'Hamidi', 'Brahimi',
            'Boudiaf', 'Kaci', 'Ait Ahmed', 'Rahmani', 'Zeroual', 'Mokdad', 'Touati',
        ];
        $prefixes = ['05', '06', '07'];

        foreach ($firstNames as $index => $firstName) {
            $phone = sprintf('%s%08d', $prefixes[$index % count($prefixes)], 12345678 + $index);

            Patient::query()->firstOrCreate(
                ['phone' => $phone],
                [
                    'first_name' => $firstName,
                    'last_name' => $lastNames[$index],
                    'email' => null,
                    'birth_date' => sprintf('%04d-%02d-%02d', 1980 + ($index % 20), ($index % 12) + 1, ($index % 27) + 1),
                    'gender' => $index % 2 === 0 ? 'female' : 'male',
                    'address' => ['Alger Centre', 'Oran', 'Constantine', 'Blida', 'Sétif'][$index % 5],
                    'notes' => null,
                ],
            );
        }
    }
}
