<?php

namespace App\Mail;

use App\Models\Schedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to citizens in a zone when their pickup schedule is created, changed, or removed.
 */
class ScheduleChanged extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Schedule $schedule,
        public readonly string $changeTitle,
        public readonly string $changeMessage,
        public readonly string $zoneName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->changeTitle} – SmartWaste Kombolcha");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.schedule-changed');
    }
}
