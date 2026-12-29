<?php

namespace App\Mail;

use App\Models\CollectionTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to administrators when a collector marks a collection task as missed.
 */
class MissedCollection extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CollectionTask $task) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Missed collection – SmartWaste Kombolcha');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.missed-collection');
    }
}
