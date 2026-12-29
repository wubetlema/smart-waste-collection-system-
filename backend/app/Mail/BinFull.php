<?php

namespace App\Mail;

use App\Models\WasteBin;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to administrators and assigned collectors when a bin crosses the 85 % threshold.
 */
class BinFull extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly WasteBin $bin) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Bin {$this->bin->bin_code} is full – SmartWaste Kombolcha");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.bin-full');
    }
}
