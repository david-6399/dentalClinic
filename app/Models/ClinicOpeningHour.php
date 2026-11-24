<?php

namespace App\Models;

use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Model;

class ClinicOpeningHour extends Model
{
    protected $fillable = [
        'weekday',
        'opens_at',
        'closes_at',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => Weekday::class,
        ];
    }
}
