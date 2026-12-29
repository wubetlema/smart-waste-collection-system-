<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Throwable;

class PasswordResetController extends Controller
{
    public function forgot(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', $data['email'])->first();

        // Always return the same response so account existence is not disclosed.
        if ($user && $user->status === 'active') {
            $token = Password::broker()->createToken($user);
            $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');
            $url = $base.'/pages/reset-password.html?token='.urlencode($token).'&email='.urlencode($user->email);
            // A mail failure must not change the response (it would reveal that the account exists).
            try {
                Mail::raw("Use this link to reset your SmartWaste password. It expires in 60 minutes:\n\n{$url}", function ($message) use ($user): void {
                    $message->to($user->email)->subject('Reset your SmartWaste password');
                });
            } catch (Throwable $error) {
                Log::warning('Password reset email could not be sent.', ['user_id' => $user->id, 'error' => $error->getMessage()]);
            }
        }

        return response()->json(['message' => 'If an active account matches that address, a reset link has been sent.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $status = Password::reset($data, function ($user, $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'This password reset link is invalid or expired. Request a new one.'], 422);
        }

        return response()->json(['message' => 'Password reset successfully. You can now sign in.']);
    }
}
