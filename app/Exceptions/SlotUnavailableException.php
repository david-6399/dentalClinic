<?php

namespace App\Exceptions;

use RuntimeException;

class SlotUnavailableException extends RuntimeException
{
    public static function forDoctor(): self
    {
        return new self(__('Ce praticien est déjà réservé sur ce créneau.'));
    }

    public static function outsideClinicHours(): self
    {
        return new self(__('This time is outside the clinic opening hours.'));
    }
}
