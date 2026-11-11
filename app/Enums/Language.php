<?php

namespace App\Enums;

enum Language: string
{
    case Arabic = 'ar';
    case French = 'fr';
    case English = 'en';

    public function label(): string
    {
        return match ($this) {
            self::Arabic => __('Arabic'),
            self::French => __('French'),
            self::English => __('English'),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
