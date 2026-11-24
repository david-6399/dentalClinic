<?php

use App\Enums\Weekday;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('clinic_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('clinic_opening_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();
            $table->unique(['weekday', 'opens_at']);
        });

        $path = storage_path('app/clinic.json');
        $contents = is_readable($path) ? file_get_contents($path) : false;
        $data = is_string($contents) ? json_decode($contents, true) : null;
        $clinic = is_array($data) && is_array($data['clinic'] ?? null) ? $data['clinic'] : [];
        $timestamp = now()->toDateTimeString();
        $settings = [];

        foreach ([
            'address' => '123 Rue Didouche Mourad, Alger Centre, Algeria',
            'phone' => '+213 21 00 00 00',
            'email' => 'contact@novadental.dz',
        ] as $key => $fallback) {
            $value = $clinic[$key] ?? null;
            $settings[] = [
                'key' => $key,
                'value' => json_encode(is_string($value) && trim($value) !== '' ? trim($value) : $fallback),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        $settings[] = [
            'key' => 'week_starts_on',
            'value' => json_encode(Weekday::sunday->value),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
        DB::table('clinic_settings')->insert($settings);

        $weekdays = [
            'sunday' => Weekday::sunday,
            'monday' => Weekday::monday,
            'tuesday' => Weekday::tuesday,
            'wednesday' => Weekday::wednesday,
            'thursday' => Weekday::thursday,
            'friday' => Weekday::friday,
            'saturday' => Weekday::saturday,
        ];
        $openingHours = [];

        foreach (($clinic['hours'] ?? []) as $entry) {
            if (! is_array($entry)
                || ! is_string($entry['day'] ?? null)
                || ! is_string($entry['hours'] ?? null)
                || ! preg_match('/\A(\d{2}:\d{2})\s*[–—-]\s*(\d{2}:\d{2})\z/u', trim($entry['hours']), $matches)) {
                continue;
            }

            $weekday = $weekdays[strtolower($entry['day'])] ?? null;
            if ($weekday === null) {
                continue;
            }

            $openingHours[] = [
                'weekday' => $weekday->value,
                'opens_at' => $matches[1].':00',
                'closes_at' => $matches[2].':00',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        if ($openingHours !== []) {
            DB::table('clinic_opening_hours')->insert($openingHours);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clinic_opening_hours');
        Schema::dropIfExists('clinic_settings');
    }
};
