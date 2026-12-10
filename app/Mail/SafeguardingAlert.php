<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Who and where to look; never what the child wrote. */
class SafeguardingAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $alert) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'URGENT: safeguarding alert');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5"><p>'.e($this->alert).'</p><p style="color:#6b7280">Please do not forward this message. The details are in FigureEdu.</p></div>');
    }
}
