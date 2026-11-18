<?php

namespace App\Enums;

enum DoctorStatus: string
{
    case active = 'active';
    case inactive = 'inactive';
    case archived = 'archived';

    public function label(): string
    {
        return __(match ($this) {
            self::active => 'Active',
            self::inactive => 'Inactive',
            self::archived => 'Archived',
        });
    }
}