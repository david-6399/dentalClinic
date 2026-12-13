<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use Illuminate\Console\Command;

class ReindexClinicSearch extends Command
{
    protected $signature = 'clinic:reindex';

    protected $description = 'Rebuild searchable fields and import clinic records into Scout.';

    public function handle(): int
    {
        Patient::withTrashed()->chunkById(500, function ($patients): void {
            $patients->each->refreshSearchableFields();
        });

        Appointment::withTrashed()
            ->with([
                'patient' => fn ($query) => $query->withTrashed(),
                'doctor' => fn ($query) => $query->withTrashed(),
                'service' => fn ($query) => $query->withTrashed(),
            ])
            ->chunkById(500, function ($appointments): void {
                $appointments->each->refreshSearchableFields();
            });

        foreach ([Patient::class, Appointment::class, Doctor::class, Service::class] as $model) {
            $this->info("Importing {$model}");

            if ($this->call('scout:import', ['model' => $model]) !== self::SUCCESS) {
                return self::FAILURE;
            }
        }

        $this->info('Clinic search reindex completed. Run this command after deployment.');

        return self::SUCCESS;
    }
}
