<?php

namespace Database\Factories;

use App\Enums\Weekday;
use App\Models\Doctor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    protected $model = Doctor::class;

    private ?int $nextSortOrder = null;

    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake('fr_FR')->randomElement([
                'Dr. Amel Bensaid',
                'Dr. Karim Haddad',
                'Dr. Lila Messaoudi',
                'Dr. Yacine Amrani',
                'Dr. Nadia Belkacem',
            ]),
            'specialty' => fake()->randomElement([
                'Dentiste généraliste',
                'Orthodontiste',
                'Implantologue',
                'Endodontiste',
                'Chirurgien maxillo-facial',
            ]),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+213 5'.fake()->numerify('## ### ###'),
            'years_of_experience' => fake()->numberBetween(0, 40),
            'bio' => fake('fr_FR')->sentences(fake()->numberBetween(1, 2), true),
            'languages' => fake()->randomElement([['fr', 'ar'], ['fr', 'en'], ['ar', 'fr', 'en']]),
            'is_active' => true,
            'sort_order' => $this->nextSortOrder(),
        ];
    }

    private function nextSortOrder(): int
    {
        $this->nextSortOrder ??= (int) (Doctor::max('sort_order') ?? 0);

        return ++$this->nextSortOrder;
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withSchedules(): static
    {
        return $this->afterCreating(function (Doctor $doctor): void {
            $schedules = [];
            foreach (range(Weekday::sunday->value, Weekday::thursday->value) as $weekday) {
                $schedules[] = ['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00'];
                $schedules[] = ['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '17:00'];
            }

            $doctor->schedules()->createMany($schedules);
        });
    }
}
