<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A short daily "this needs you" email: a heading, a few lines and one button. */
class StaffDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param list<string> $lines */
    public function __construct(public string $heading, public array $lines, public string $url, public string $button) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        $items = collect($this->lines)->map(fn ($l) => '<li style="margin:2px 0">'.e($l).'</li>')->implode('');

        return new Content(htmlString: '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5"><p><strong>'.e($this->heading).'</strong></p><ul>'.$items.'</ul>'
            .'<p><a href="'.e($this->url).'" style="display:inline-block;background:#4f46e5;color:#fff;padding:8px 14px;border-radius:6px;text-decoration:none">'.e($this->button).'</a></p></div>');
    }
}
