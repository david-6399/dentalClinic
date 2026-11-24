<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\Service;
use App\Services\CatalogService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DoctorSeeder::class);
        $doctors = Doctor::query()->active()->orderBy('id')->get();

        if ($doctors->isEmpty()) {
            throw new RuntimeException('At least one active doctor is required to seed services.');
        }

        $services = [
            ['name' => 'Détartrage', 'description' => 'Nettoyage professionnel et prévention bucco-dentaire.', 'duration_minutes' => 30, 'price' => 3000],
            ['name' => 'Blanchiment', 'description' => 'Soin esthétique pour éclaircir le sourire.', 'duration_minutes' => 60, 'price' => 12000],
            ['name' => 'Implant', 'description' => 'Pose implantaire et planification du traitement.', 'duration_minutes' => 90, 'price' => 50000],
            ['name' => 'Orthodontie', 'description' => 'Évaluation et suivi de l’alignement dentaire.', 'duration_minutes' => 45, 'price' => 8000],
            ['name' => 'Extraction', 'description' => 'Extraction dentaire avec prise en charge adaptée.', 'duration_minutes' => 40, 'price' => 6000],
            ['name' => 'Soin de carie', 'description' => 'Traitement restaurateur d’une dent cariée.', 'duration_minutes' => 45, 'price' => 4500],
            ['name' => 'Consultation', 'description' => 'Examen initial et proposition de soins.', 'duration_minutes' => 20, 'price' => 2000],
            ['name' => 'Détartrage approfondi', 'description' => 'Nettoyage approfondi et bilan des gencives.', 'duration_minutes' => 45, 'price' => 5000],
        ];
        $catalogService = app(CatalogService::class);

        foreach ($services as $index => $attributes) {
            $doctorCount = min($doctors->count(), ($index % 3) + 1);
            $doctorIds = $doctors->slice($index % $doctors->count())
                ->concat($doctors)
                ->unique('id')
                ->take($doctorCount)
                ->pluck('id')
                ->all();
            $slug = Str::slug($attributes['name']);
            $existing = Service::query()->where('slug', $slug)->first();
            $data = [...$attributes, 'doctor_ids' => $doctorIds, 'is_active' => true, 'sort_order' => $index + 1];

            if ($existing) {
                $catalogService->update($existing, $data);
            } else {
                $catalogService->create($data);
            }
        }
    }
}
