<?php

namespace App\Exceptions;

use RuntimeException;

class SlotUnavailableException extends RuntimeException
{
    public static function forDoctor(): self
    {
        return new self(__('Ce praticien est déjà réservé sur ce créneau.'));
    }
}
