<?php

namespace App\Mail;

use App\Models\Etablissement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class CollycNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, string|int>  $details
     */
    public function __construct(
        public readonly string $titre,
        public readonly string $message,
        public readonly array $details = [],
        public ?string $destinataire = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "ColLyc — {$this->titre}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.collyc-notification',
            with: [
                'titre' => $this->titre,
                'message' => $this->message,
                'details' => $this->details,
                'etablissement' => Etablissement::query()->first(),
                'destinataire' => $this->destinataire,
            ],
        );
    }

    /** Prénom du destinataire (extrait du nom du compte), injecté à la volée dans la vue. */
    public function withDestinataire(object $notifiable): static
    {
        $this->destinataire = mb_ucfirst(trim(mb_strtok((string) $notifiable->name, ' ')));

        return $this;
    }
}
