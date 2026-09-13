<?php

namespace App\Notifications;

use App\Mail\CollycNotificationMail;
use Illuminate\Notifications\Notification;

final class CollycNotification extends Notification
{
    /**
     * @param  array<string, string|int>  $details
     */
    public function __construct(
        public readonly string $titre,
        public readonly string $message,
        public readonly string $icone = 'bell',
        public readonly string $type = 'info',
        public readonly array $details = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): CollycNotificationMail
    {
        return (new CollycNotificationMail($this->titre, $this->message, $this->details))
            ->to($notifiable->routeNotificationFor('mail', $notifiable));
    }

    /**
     * @return array{titre: string, message: string, icone: string, type: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->titre,
            'message' => $this->message,
            'icone' => $this->icone,
            'type' => $this->type,
        ];
    }
}
