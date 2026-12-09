<?php

namespace App\Exceptions;

use RuntimeException;

class SlotUnavailableException extends RuntimeException
{
    public function __construct(string $message, private readonly bool $outsideClinicHours = false)
    {
        parent::__construct($message);
    }

    public static function forDoctor(): self
    {
        return new self(__('Ce praticien est déjà réservé sur ce créneau.'));
    }

    public static function outsideClinicHours(): self
    {
        return new self(__('This time is outside the clinic opening hours.'), true);
    }

    public function isOutsideClinicHours(): bool
    {
        return $this->outsideClinicHours;
    }
}
