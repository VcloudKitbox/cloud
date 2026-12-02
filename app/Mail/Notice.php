<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class Notice extends Mailable
{
    public function __construct(public string $heading, public array $lines, public ?string $url = null, public ?string $button = null) {}

    public function envelope(): Envelope { return new Envelope(subject: $this->heading); }
    public function content(): Content { return new Content(view: 'mail.notice'); }
}
