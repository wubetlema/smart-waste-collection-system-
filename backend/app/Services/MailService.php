<?php

namespace App\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Thin wrapper around Laravel Mail that:
 *
 *  1. Skips sending when the application is running against a stub mailer
 *     (log / array / null) so development and test environments stay quiet.
 *  2. Queues every real email so the HTTP request is never blocked by an SMTP
 *     round-trip (requires the queue worker to be running).
 *  3. Catches all delivery errors and logs a warning instead of letting them
 *     bubble up and roll back a database transaction.
 *
 * Usage:
 *   MailService::queue('user@example.com', 'Full Name', new AccountApproved($user));
 *   MailService::queueMany($emailList, new ScheduleChanged($schedule, ...));
 */
class MailService
{
    /**
     * The mailer drivers that do not deliver real email.
     * Sending through these in production would be a misconfiguration.
     */
    private const STUB_DRIVERS = ['log', 'array', 'null'];

    /**
     * Returns true when a real mail transport is configured.
     */
    public static function isConfigured(): bool
    {
        return ! in_array(config('mail.default'), self::STUB_DRIVERS, true);
    }

    /**
     * Queue a single email.
     *
     * @param  string  $address  Recipient email address.
     * @param  string  $name  Recipient display name.
     */
    public static function queue(string $address, string $name, Mailable $mailable): bool
    {
        if (! self::isConfigured()) {
            return false;
        }

        try {
            Mail::to($address, $name)->queue($mailable);

            return true;
        } catch (Throwable $error) {
            Log::warning('Email could not be queued.', [
                'to' => $address,
                'mailable' => $mailable::class,
                'error' => $error->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Queue the same mailable to a list of recipients.
     *
     * Each recipient gets a separate queued job so a bad address cannot
     * block others. The list is an array of ['email' => ..., 'name' => ...].
     *
     * @param  array<int, array{email: string, name: string}>  $recipients
     */
    public static function queueMany(array $recipients, Mailable $mailable): void
    {
        if (! self::isConfigured() || empty($recipients)) {
            return;
        }

        foreach ($recipients as $recipient) {
            self::queue($recipient['email'], $recipient['name'], clone $mailable);
        }
    }
}
