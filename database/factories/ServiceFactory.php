<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    protected $model = Service::class;

    private ?int $nextSortOrder = null;

    public function definition(): array
    {
        $catalog = [
            ['name' => 'Détartrage', 'duration_minutes' => 30, 'price' => 3000],
            ['name' => 'Blanchiment', 'duration_minutes' => 60, 'price' => 12000],
            ['name' => 'Implant', 'duration_minutes' => 90, 'price' => 50000],
            ['name' => 'Orthodontie', 'duration_minutes' => 45, 'price' => 8000],
            ['name' => 'Extraction', 'duration_minutes' => 40, 'price' => 6000],
            ['name' => 'Soin de carie', 'duration_minutes' => 45, 'price' => 4500],
            ['name' => 'Consultation', 'duration_minutes' => 20, 'price' => 2000],
        ];
        $service = fake('fr_FR')->randomElement($catalog);

        return [
            ...$service,
            'slug' => Str::slug($service['name']).'-'.fake()->unique()->numerify('###'),
            'description' => fake('fr_FR')->sentence(),
            'is_active' => true,
            'sort_order' => $this->nextSortOrder(),
        ];
    }

    private function nextSortOrder(): int
    {
        $this->nextSortOrder ??= (int) (Service::query()->max('sort_order') ?? 0);

        return ++$this->nextSortOrder;
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
