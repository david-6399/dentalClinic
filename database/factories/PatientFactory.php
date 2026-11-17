<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    public function definition(): array
    {
        return [
            'first_name' => fake('fr_FR')->randomElement([
                'Amel', 'Yacine', 'Nadia', 'Karim', 'Lina', 'Samir', 'Meriem', 'Riad',
                'Ines', 'Sofiane', 'Amina', 'Mehdi', 'Leila', 'Nassim', 'Sarah',
            ]),
            'last_name' => fake('fr_FR')->randomElement([
                'Bensaid', 'Bouzid', 'Benali', 'Haddad', 'Mansouri', 'Khelifi', 'Saidi',
                'Messaoudi', 'Belkacem', 'Amrani', 'Cherif', 'Hamidi', 'Brahimi',
            ]),
            'phone' => fake()->unique()->numerify(fake()->randomElement([
                '05########',
                '06########',
                '07########',
            ])),
            'email' => fake()->optional()->safeEmail(),
            'birth_date' => fake()->optional()->dateTimeBetween('-80 years', '-1 day')?->format('Y-m-d'),
            'gender' => fake()->optional()->randomElement(Gender::cases())?->value,
            'address' => fake()->optional()->randomElement([
                'Alger Centre', 'Oran', 'Constantine', 'Blida', 'Tizi Ouzou', 'Sétif',
            ]),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
