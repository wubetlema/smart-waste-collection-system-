<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Register a new citizen account.
     * Public registration is restricted to the citizen role only.
     * Collector and admin accounts must be created by an administrator.
     */
    public function register(Request $request): JsonResponse
    {
        // Store emails lowercased so login (which lowercases) matches on every DB driver.
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        if ($request->has('phone')) {
            $request->merge(['phone' => User::normalizePhone($request->input('phone'))]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:'.User::PHONE_RULE],
            'zone_id' => ['nullable', 'exists:zones,id'],
            'password' => ['required', Password::min(8)->letters()->numbers(), 'confirmed'],
        ]);

        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role' => 'citizen',   // always citizen — never trust client-supplied role
            'zone_id' => $data['zone_id'] ?? null,
            'password' => Hash::make($data['password']),
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Registration received. Your account is pending administrator approval. You can sign in after it is approved.',
            'user' => $this->formatUser($user),
        ], 201);
    }

    /**
     * Login with shared per-IP and per-account throttling.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $normalizedEmail = mb_strtolower(trim((string) $request->input('email')));
        $emailHash = hash('sha256', $normalizedEmail);
        $ipKey = 'login:ip:'.hash('sha256', (string) $request->ip());
        $emailKey = 'login:email:'.$emailHash;
        $maxAttempts = 10;
        $decaySeconds = 60;

        // Both limits use Laravel's shared cache store. Hash the account key so
        // email addresses are not stored in cache keys or rate-limit logs.
        $retryAfter = 0;
        $limitedDimension = null;
        foreach ([['key' => $ipKey, 'name' => 'ip'], ['key' => $emailKey, 'name' => 'account']] as $limit) {
            if (RateLimiter::tooManyAttempts($limit['key'], $maxAttempts)) {
                $wait = RateLimiter::availableIn($limit['key']);
                if ($wait > $retryAfter) {
                    $retryAfter = $wait;
                    $limitedDimension = $limit['name'];
                }
            }
        }

        if ($retryAfter > 0) {
            Log::warning('Login rate limit exceeded.', [
                'ip' => $request->ip(),
                'email_hash' => substr($emailHash, 0, 16),
                'limit_dimension' => $limitedDimension,
            ]);

            return response()->json([
                'message' => 'Too many login attempts. Please try again shortly.',
            ], 429)->header('Retry-After', (string) $retryAfter);
        }

        // Use the session guard explicitly: `auth:sanctum` middleware (and any request that
        // resolved the sanctum guard earlier in the same process) switches the ambient default
        // guard to the Sanctum RequestGuard, which has no attempt()/logout() methods.
        $guard = Auth::guard('web');

        if (! $guard->attempt(['email' => $normalizedEmail, 'password' => $request->input('password')])) {
            RateLimiter::hit($ipKey, $decaySeconds);
            RateLimiter::hit($emailKey, $decaySeconds);
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($emailKey);

        /** @var User $user */
        $user = $guard->user();

        if ($user->status !== 'active') {
            $guard->logout();

            if ($user->status === 'pending') {
                return response()->json([
                    'message' => 'Your account is awaiting administrator approval. You can sign in after it is approved.',
                ], 403);
            }

            return response()->json(['message' => 'Your account has been suspended or deactivated.'], 403);
        }

        // Revoke only the current device's named token, not all devices
        $user->tokens()->where('name', 'swk_token')->delete();
        $plainToken = $user->createToken('swk_token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful.',
            'user' => $this->formatUser($user),
            'token' => $plainToken,
        ]);
    }

    /**
     * Logout – revoke the current bearer token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        // The sanctum RequestGuard caches its resolved user for the lifetime of the app
        // instance. Forget cached guards so the revoked token cannot authenticate a later
        // request sharing the instance (queue/Octane-style workers, consecutive test requests).
        Auth::forgetGuards();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    // ===== PRIVATE =====
    /**
     * Return authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->formatUser($request->user())]);
    }

    /**
     * PUT /api/auth/profile
     * A user may edit their own name and phone. Role, status and zone stay administrator-controlled
     * (a citizen must not be able to move themselves into another zone).
     */
    public function updateProfile(Request $request): JsonResponse
    {
        if ($request->has('phone')) {
            $request->merge(['phone' => User::normalizePhone($request->input('phone'))]);
        }

        $data = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:'.User::PHONE_RULE],
        ]);

        $user = $request->user();
        $oldValues = $user->only(array_keys($data));
        $user->update($data);
        AuditLog::record('profile.updated', $user, 'User updated their own profile.', $oldValues, $user->only(array_keys($data)));

        return response()->json([
            'message' => 'Profile updated.',
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    /**
     * PUT /api/auth/password
     * Requires the current password. All OTHER access tokens are revoked so a stolen session
     * cannot outlive a password change; the token used for this request stays valid.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
        }

        $user->forceFill(['password' => Hash::make($data['password'])])->save();

        $current = $user->currentAccessToken();
        $currentId = $current instanceof PersonalAccessToken ? $current->getKey() : null;
        $user->tokens()->when($currentId, fn ($query) => $query->where('id', '!=', $currentId))->delete();

        // Drop cached guard users so a token revoked above cannot authenticate a later
        // request that shares this app instance (queue/Octane-style workers).
        Auth::forgetGuards();

        AuditLog::record('password.changed', $user, 'User changed their own password.');

        return response()->json(['message' => 'Password changed. Other devices have been signed out.']);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->full_name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'zone_id' => $user->zone_id,
            'zone' => $user->zone?->name,
            'status' => $user->status,
        ];
    }
}
