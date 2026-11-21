<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class ClinicData
{
    private const DEFAULT_HERO = [
        'title' => 'Healthy Smiles',
        'description' => 'Advanced dental care for adults and children in a comfortable, modern environment. Experience dentistry that puts you first.',
    ];

    private const DEFAULT_THEME = [
        'primary' => '#d4eb25',
        'accent' => '#06d409',
    ];

    private const DEFAULT_CLINIC = [
        'name' => 'Nova Dental Clinic',
        'email' => 'contact@novadental.dz',
        'phone' => '+213 21 00 00 00',
        'address' => '123 Rue Didouche Mourad, Alger Centre, Algeria',
        'hours' => [
            ['day' => 'Saturday', 'hours' => '08:00 – 18:00'],
            ['day' => 'Sunday', 'hours' => '08:00 – 18:00'],
            ['day' => 'Monday', 'hours' => '08:00 – 18:00'],
            ['day' => 'Tuesday', 'hours' => '08:00 – 18:00'],
            ['day' => 'Wednesday', 'hours' => '08:00 – 18:00'],
            ['day' => 'Thursday', 'hours' => '08:00 – 18:00'],
            ['day' => 'Friday', 'hours' => 'Closed'],
        ],
    ];

    private const DEFAULT_BOOKING = [
        'min_notice_hours' => 2,
        'max_days_ahead' => 30,
        'max_active_per_phone' => 2,
    ];

    public static function all(): array
    {
        $path = storage_path('app/clinic.json');
        $modifiedAt = is_file($path) ? @filemtime($path) : false;
        $cacheKey = 'clinic-data:'.($modifiedAt === false ? 'missing' : $modifiedAt);

        return Cache::remember($cacheKey, now()->addYear(), static function () use ($path): array {
            $contents = is_readable($path) ? @file_get_contents($path) : false;
            $data = is_string($contents) ? json_decode($contents, true) : null;
            $theme = is_array($data['theme'] ?? null) ? $data['theme'] : [];
            $hero = is_array($data['hero'] ?? null) ? $data['hero'] : [];
            $clinic = is_array($data['clinic'] ?? null) ? $data['clinic'] : [];
            $booking = is_array($data['booking'] ?? null) ? $data['booking'] : [];

            return [
                'theme' => [
                    'primary' => self::validColor($theme['primary'] ?? null, self::DEFAULT_THEME['primary']),
                    'accent' => self::validColor($theme['accent'] ?? null, self::DEFAULT_THEME['accent']),
                ],
                'hero' => [
                    'title' => self::validString($hero['title'] ?? null, self::DEFAULT_HERO['title']),
                    'description' => self::validString($hero['description'] ?? null, self::DEFAULT_HERO['description']),
                ],
                'clinic' => [
                    'name' => self::validString($clinic['name'] ?? null, self::DEFAULT_CLINIC['name']),
                    'email' => self::validEmail($clinic['email'] ?? null, self::DEFAULT_CLINIC['email']),
                    'phone' => self::validString($clinic['phone'] ?? null, self::DEFAULT_CLINIC['phone']),
                    'address' => self::validString($clinic['address'] ?? null, self::DEFAULT_CLINIC['address']),
                    'hours' => self::validHours($clinic['hours'] ?? null),
                ],
                'booking' => [
                    'min_notice_hours' => self::validInteger(
                        $booking['min_notice_hours'] ?? null,
                        self::DEFAULT_BOOKING['min_notice_hours'],
                        0,
                        168,
                    ),
                    'max_days_ahead' => self::validInteger(
                        $booking['max_days_ahead'] ?? null,
                        self::DEFAULT_BOOKING['max_days_ahead'],
                        1,
                        365,
                    ),
                    'max_active_per_phone' => self::validInteger(
                        $booking['max_active_per_phone'] ?? null,
                        self::DEFAULT_BOOKING['max_active_per_phone'],
                        1,
                        20,
                    ),
                ],
            ];
        });
    }

    private static function validString(mixed $value, string $fallback): string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : $fallback;
    }

    private static function validEmail(mixed $value, string $fallback): string
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : $fallback;
    }

    private static function validInteger(mixed $value, int $fallback, int $min, int $max): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            return $fallback;
        }

        return max($min, min($max, (int) $value));
    }

    private static function validHours(mixed $hours): array
    {
        if (! is_array($hours)) {
            return self::DEFAULT_CLINIC['hours'];
        }

        $validHours = array_values(array_filter(
            $hours,
            fn (mixed $day): bool => is_array($day)
                && is_string($day['day'] ?? null)
                && is_string($day['hours'] ?? null),
        ));

        return $validHours !== [] ? $validHours : self::DEFAULT_CLINIC['hours'];
    }

    private static function validColor(mixed $color, string $fallback): string
    {
        return is_string($color) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $color)
            ? $color
            : $fallback;
    }
}
