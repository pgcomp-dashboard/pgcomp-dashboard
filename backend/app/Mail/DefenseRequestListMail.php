<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Solicitação de banca enviada à lista (ver DefenseRequestListMailer). */
class DefenseRequestListMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Dashboard PGCOMP - {$this->request['type_label']}: {$this->request['student_name']}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.defense_request_list');
    }
}
