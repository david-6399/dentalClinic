<?php

namespace App\Mail;

use App\Services\ClinicData;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DailyClinicSummary extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $date,
        public readonly array $appointments,
        public readonly int $pendingOnlineRequests,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Résumé quotidien de la clinique'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.daily-clinic-summary',
            with: [
                'clinic' => ClinicData::all()['clinic'],
                'dateLabel' => Carbon::parse($this->date, config('app.timezone'))
                    ->locale('fr')
                    ->isoFormat('D MMMM YYYY'),
            ],
        );
    }
}
