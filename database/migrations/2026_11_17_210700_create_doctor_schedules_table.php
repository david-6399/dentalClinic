<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
            $table->unique(['doctor_id', 'weekday', 'start_time']);
            $table->index(['doctor_id', 'weekday']);
        });

        $timestamp = now()->toDateTimeString();
        $doctors = DB::table('doctors')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('doctor_schedules')
                ->whereColumn('doctor_schedules.doctor_id', 'doctors.id'))
            ->pluck('id');

        foreach ($doctors as $doctorId) {
            $schedules = [];
            foreach (range(0, 4) as $weekday) {
                foreach ([['09:00:00', '12:00:00'], ['13:00:00', '17:00:00']] as [$start, $end]) {
                    $schedules[] = [
                        'doctor_id' => $doctorId,
                        'weekday' => $weekday,
                        'start_time' => $start,
                        'end_time' => $end,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }
            }
            DB::table('doctor_schedules')->insert($schedules);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_schedules');
    }
};
