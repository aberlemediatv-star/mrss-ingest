<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FeedOperationFailedNotification extends Notification
{

    public function __construct(
        public string $operation,
        public string $target,
        public string $errorMessage,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(config('app.name').': '.$this->operation.' fehlgeschlagen')
            ->line('Vorgang: '.$this->operation)
            ->line('Ziel: '.$this->target)
            ->line('Fehler: '.$this->errorMessage);
    }
}
