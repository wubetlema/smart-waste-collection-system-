<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        $recipient = config('mail.contact_address');
        if (! $recipient || in_array(config('mail.default'), ['log', 'array'], true)) {
            return response()->json([
                'message' => 'The contact mailbox is not configured for delivery yet. Please try again later.',
            ], 503);
        }

        $subject = preg_replace('/[\r\n]+/', ' ', $data['subject']);
        try {
            Mail::raw("Name: {$data['name']}\nEmail: {$data['email']}\n\n{$data['message']}", function ($mail) use ($data, $subject, $recipient): void {
                $mail->to($recipient)
                    ->replyTo($data['email'], $data['name'])
                    ->subject('[Website contact] '.$subject);
            });
        } catch (Throwable $error) {
            Log::warning('Contact form email could not be sent.', ['error' => $error->getMessage()]);

            return response()->json([
                'message' => 'Your message could not be sent right now. Please try again later.',
            ], 503);
        }

        return response()->json(['message' => 'Your message has been sent.']);
    }
}
