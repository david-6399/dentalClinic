<?php

namespace App\Enums;

enum Weekday: int
{
    case sunday = 0;
    case monday = 1;
    case tuesday = 2;
    case wednesday = 3;
    case thursday = 4;
    case friday = 5;
    case saturday = 6;

    public function label(): string
    {
        return __(match ($this) {
            self::sunday => 'Sunday',
            self::monday => 'Monday',
            self::tuesday => 'Tuesday',
            self::wednesday => 'Wednesday',
            self::thursday => 'Thursday',
            self::friday => 'Friday',
            self::saturday => 'Saturday',
        });
    }

    public function shortLabel(): string
    {
        return __(match ($this) {
            self::sunday => 'Sun',
            self::monday => 'Mon',
            self::tuesday => 'Tue',
            self::wednesday => 'Wed',
            self::thursday => 'Thu',
            self::friday => 'Fri',
            self::saturday => 'Sat',
        });
    }
}
