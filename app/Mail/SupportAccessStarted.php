<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SupportAccessStarted extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $schoolName, public string $adminName, public string $asName, public string $reason, public ?string $ticket, public string $until) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Figuraid support opened '.$this->schoolName.' (read-only)');
    }

    public function content(): Content
    {
        $rows = [
            'Support person' => $this->adminName,
            'Viewing as' => $this->asName,
            'Reason' => $this->reason,
            'Ticket' => $this->ticket ?? '—',
            'Ends by' => $this->until,
        ];
        $table = collect($rows)->map(fn ($v, $k) => '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">'.e($k).'</td><td style="padding:4px 0">'.e($v).'</td></tr>')->implode('');

        return new Content(htmlString: '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.5"><p>A member of the Figuraid support team has opened a <strong>read-only</strong> visit to your school.</p><table>'.$table.'</table><p style="color:#6b7280">They cannot change anything. Every visit is listed under Sign-in and security. If you did not expect this, reply to this email or turn off support access there.</p></div>');
    }
}
