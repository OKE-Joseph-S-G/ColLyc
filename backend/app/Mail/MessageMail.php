<?php

namespace App\Mail;

use App\Models\Eleve;
use App\Models\Etablissement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class MessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $sujet,
        public readonly string $contenu,
        public readonly Eleve $eleve,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "ColLyc — {$this->sujet}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.message',
            with: [
                'sujet' => $this->sujet,
                'contenu' => $this->contenu,
                'eleve' => $this->eleve,
                'etablissement' => Etablissement::query()->first(),
            ],
        );
    }
}
