<?php

namespace App\Notifications;

use App\Notifications\Concerns\PreferenceControlledMail;
use App\Support\NotificationPreferences;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewContactMessage extends Notification
{
    use PreferenceControlledMail;

    public function __construct(
        public readonly string $senderName,
        public readonly string $messageExcerpt,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, NotificationPreferences::CONTACT_MESSAGE);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Nouveau message de contact'))
            ->greeting(__('Nouveau message de :name', ['name' => $this->senderName]))
            ->line($this->messageExcerpt)
            ->action(__('Ouvrir les notifications'), route('dashboard.notifications'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => NotificationPreferences::CONTACT_MESSAGE,
            'title' => __('Nouveau message de contact'),
            'body' => __(':name :message', [
                'name' => $this->senderName,
                'message' => $this->messageExcerpt,
            ]),
            'url' => route('dashboard.notifications'),
            'icon' => 'mail',
            'sender_name' => $this->senderName,
        ];
    }
}
