<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Services\DoctorService;
use Illuminate\Database\Seeder;

class DoctorSeeder extends Seeder
{
    public function run(DoctorService $doctorService): void
    {
        $doctors = [
            [
                'name' => 'Dr. Amel Bensaid',
                'specialty' => 'Dentiste généraliste',
                'bio' => 'Spécialiste en soins esthétiques et prévention bucco-dentaire. Elle accompagne les patients avec une approche douce.',
                'languages' => ['fr', 'ar'],
                'phone' => '+213 555 123 456',
                'email' => 'amel.bensaid@clinic.test',
                'years_of_experience' => 15,
                'user_id' => null,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Dr. Karim Haddad',
                'specialty' => 'Orthodontiste',
                'bio' => 'Expert en alignement dentaire et traitements orthodontiques personnalisés. Il privilégie des plans de traitement adaptés à chaque patient.',
                'languages' => ['fr', 'en'],
                'phone' => '+213 554 456 789',
                'email' => 'karim.haddad@clinic.test',
                'years_of_experience' => 10,
                'user_id' => null,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Dr. Lila Messaoudi',
                'specialty' => 'Implantologue',
                'bio' => 'Elle accompagne les patients en chirurgie implantaire et reconstruction dentaire. Son approche met l’accent sur le confort et le suivi.',
                'languages' => ['ar', 'fr'],
                'phone' => '+213 550 987 654',
                'email' => 'lila.messaoudi@clinic.test',
                'years_of_experience' => 8,
                'user_id' => null,
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($doctors as $doctor) {
            $model = Doctor::query()->firstOrCreate(
                ['email' => $doctor['email']],
                $doctor,
            );

            if ($model->sort_order === 3) {
                $doctorService->syncSchedules($model, [
                    ['weekday' => 6, 'start_time' => '09:00', 'end_time' => '13:00'],
                ]);

                continue;
            }

            $schedules = [];
            foreach (range(0, 4) as $weekday) {
                $schedules[] = ['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00'];
                $schedules[] = ['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '17:00'];
            }
            $doctorService->syncSchedules($model, $schedules);
        }
    }
}
