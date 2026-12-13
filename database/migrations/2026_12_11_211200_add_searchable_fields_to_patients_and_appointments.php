<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->text('search_full_name')->nullable();
            $table->string('search_phone_spaced', 40)->nullable();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('search_patient_name')->nullable();
            $table->string('search_patient_phone', 40)->nullable();
            $table->string('search_patient_phone_spaced', 48)->nullable();
            $table->string('search_doctor_name')->nullable();
            $table->string('search_service_name')->nullable();
            $table->string('search_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn([
                'search_patient_name',
                'search_patient_phone',
                'search_patient_phone_spaced',
                'search_doctor_name',
                'search_service_name',
                'search_date',
            ]);
        });

        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn(['search_full_name', 'search_phone_spaced']);
        });
    }
};
