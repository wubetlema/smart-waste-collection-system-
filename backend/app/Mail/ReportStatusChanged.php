<?php

namespace App\Mail;

use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the citizen when their report status changes (resolved or rejected).
 */
class ReportStatusChanged extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Report $report,
        public readonly string $newStatus,
        public readonly string $notes,
        public readonly string $reference,
    ) {}

    public function envelope(): Envelope
    {
        $verb = $this->newStatus === 'resolved' ? 'Resolved' : 'Updated';

        return new Envelope(subject: "Report {$this->reference} {$verb} – SmartWaste Kombolcha");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.report-status-changed');
    }
}
