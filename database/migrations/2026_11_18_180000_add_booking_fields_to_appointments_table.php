<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dateTime('ends_at')->nullable()->after('starts_at');
            $table->foreignId('created_by')->nullable()->after('patient_id')->constrained('users')->nullOnDelete();
        });

        DB::table('appointments')
            ->join('services', 'appointments.service_id', '=', 'services.id')
            ->select([
                'appointments.id as appointment_id',
                'appointments.starts_at',
                'services.duration_minutes',
            ])
            ->orderBy('appointments.id')
            ->chunkById(100, function ($appointments): void {
                foreach ($appointments as $appointment) {
                    DB::table('appointments')
                        ->where('id', $appointment->appointment_id)
                        ->update([
                            'ends_at' => Carbon::parse($appointment->starts_at, 'UTC')
                                ->addMinutes($appointment->duration_minutes)
                                ->format('Y-m-d H:i:s'),
                        ]);
                }
            }, 'appointments.id', 'appointment_id');
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('ends_at');
        });
    }
};
