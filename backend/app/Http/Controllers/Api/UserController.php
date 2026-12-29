<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\AccountApproved;
use App\Models\AuditLog;
use App\Models\Notification as UserNotification;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    /**
     * GET /api/users  (admin only)
     * List users with optional role filter and search.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with('zone:id,name')->select('id', 'first_name', 'last_name', 'email', 'phone', 'role', 'zone_id', 'status', 'created_at');

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('first_name', 'like', "%$term%")
                    ->orWhere('last_name', 'like', "%$term%")
                    ->orWhere('email', 'like', "%$term%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));

        return response()->json($query->latest()->paginate($perPage));
    }

    /**
     * POST /api/users  (admin only)
     * Admin creates a collector or another admin account.
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        if ($request->has('phone')) {
            $request->merge(['phone' => User::normalizePhone($request->input('phone'))]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:'.User::PHONE_RULE],
            // Citizens register themselves and are approved by an administrator (PATCH /users/{id}/approve);
            // creating them here would bypass that workflow.
            'role' => ['required', 'in:admin,collector'],
            'zone_id' => ['nullable', 'exists:zones,id'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ], [
            'role.in' => 'Administrators can create admin or collector accounts only. Citizens register themselves and are then approved.',
        ]);

        $user = User::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'],
            'zone_id' => $data['zone_id'] ?? null,
            'password' => Hash::make($data['password']),
            'status' => 'active',
        ]);
        AuditLog::record('user.created', $user, "Created {$user->role} account.", [], [
            'role' => $user->role,
            'status' => $user->status,
        ]);

        return response()->json(['message' => 'User created.', 'data' => $user], 201);
    }

    /**
     * PATCH /api/users/{id}/approve (admin only)
     * Approve a pending citizen account and notify its owner.
     */
    public function approve(User $user): JsonResponse
    {
        if ($user->role !== 'citizen') {
            return response()->json(['message' => 'Only citizen accounts can be approved here.'], 422);
        }

        $approved = DB::transaction(function () use ($user): ?User {
            $changed = User::query()
                ->whereKey($user->id)
                ->where('role', 'citizen')
                ->where('status', 'pending')
                ->update(['status' => 'active']);

            if ($changed !== 1) {
                return null;
            }

            $approvedUser = User::findOrFail($user->id);
            UserNotification::send(
                $approvedUser->id,
                'Account approved',
                'Your SmartWaste citizen account has been approved. You can now sign in.',
                'system',
                $approvedUser,
            );
            AuditLog::record(
                'citizen.approved',
                $approvedUser,
                'Administrator approved a citizen registration.',
                ['status' => 'pending'],
                ['status' => 'active'],
            );

            return $approvedUser;
        });

        if (! $approved) {
            return response()->json(['message' => 'This citizen account is no longer pending approval.'], 409);
        }

        // Queue a confirmation email. MailService::queue() is a no-op when MAIL_MAILER=log
        // so development environments stay quiet without any extra configuration.
        $queued = MailService::queue($approved->email, $approved->full_name, new AccountApproved($approved));

        return response()->json([
            'message' => 'Citizen account approved.',
            'email_notification' => ! MailService::isConfigured() ? 'not_configured' : ($queued ? 'queued' : 'failed'),
            'data' => $approved,
        ]);
    }

    /**
     * GET /api/users/{id}  (admin only)
     */
    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => $user->load('zone:id,name')]);
    }

    /**
     * PUT /api/users/{id}  (admin only)
     */
    public function update(Request $request, User $user): JsonResponse
    {
        if ($request->has('phone')) {
            $request->merge(['phone' => User::normalizePhone($request->input('phone'))]);
        }

        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:'.User::PHONE_RULE],
            'zone_id' => ['sometimes', 'nullable', 'exists:zones,id'],
            'status' => ['sometimes', 'in:active,inactive,suspended'],
        ]);

        if ($user->status === 'pending' && ($data['status'] ?? null) === 'active') {
            return response()->json([
                'message' => 'Use the approval action to activate a pending citizen account.',
            ], 422);
        }

        // Mirror deactivate(): an administrator must not lock themselves out.
        if (isset($data['status']) && $data['status'] !== 'active' && $user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot suspend or deactivate your own account.'], 422);
        }

        $oldValues = $user->only(array_keys($data));
        $user->update($data);
        AuditLog::record('user.updated', $user, "Updated user account {$user->id}.", $oldValues, $user->only(array_keys($data)));

        // A suspended/inactive account must not keep working with tokens issued earlier.
        if (isset($data['status']) && $data['status'] !== 'active') {
            // Revoke all tokens so active sessions are terminated. Cached guard users are
            // dropped too, so a token revoked here cannot authenticate a later request that
            // shares this app instance (queue/Octane-style workers, consecutive test requests).
            $user->tokens()->delete();
            Auth::forgetGuards();
        }

        return response()->json(['message' => 'User updated.', 'data' => $user->fresh()]);
    }

    /**
     * PATCH /api/users/{id}/deactivate  (admin only)
     */
    public function deactivate(User $user): JsonResponse
    {
        if ($user->id === request()->user()->id) {
            return response()->json(['message' => 'You cannot deactivate your own account.'], 422);
        }

        $oldStatus = $user->status;
        $user->update(['status' => 'inactive']);
        AuditLog::record('user.deactivated', $user, "Deactivated user account {$user->id}.",
            ['status' => $oldStatus], ['status' => 'inactive']);
        // Revoke all tokens so active sessions are terminated
        $user->tokens()->delete();

        return response()->json(['message' => 'User deactivated.']);
    }
}
