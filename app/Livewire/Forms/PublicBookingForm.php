<?php

namespace App\Livewire\Forms;

use App\Http\Requests\PublicBookingRequest;
use App\Support\PhoneNumber;
use Livewire\Form;

class PublicBookingForm extends Form
{
    public string $service_slug = '';

    public string $doctor_id = '';

    public string $appointment_date = '';

    public string $appointment_time = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $phone = '';

    public string $email = '';

    public string $note = '';

    public string $honeypot = '';

    public function rules(): array
    {
        return (new PublicBookingRequest)->rules();
    }

    public function normalizePhone(): void
    {
        $this->phone = PhoneNumber::normalize($this->phone);
    }
}
