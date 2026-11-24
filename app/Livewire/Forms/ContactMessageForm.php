<?php

namespace App\Livewire\Forms;

use App\Http\Requests\ContactMessageRequest;
use Livewire\Form;

class ContactMessageForm extends Form
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $message = '';

    public string $honeypot = '';

    public function rules(): array
    {
        return (new ContactMessageRequest)->rules();
    }
}
