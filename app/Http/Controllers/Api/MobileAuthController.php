<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\LoginRequest;
use App\Http\Requests\Mobile\RegisterRequest;
use App\Services\MobileTokenService;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class MobileAuthController extends Controller
{
    public function __construct(private MobileTokenService $tokenService) {}

    // ──────────────────────────────────────────────────────────────
    // POST /api/mobile/auth/register
    //
    // Creates a new user account and immediately issues a Passport
    // Personal Access Token. The profile, settings, and avatar job
    // are created automatically by UserObserver::created().
    //
    // A 'designer' role intent is stored in the response but role
    // stays 'regular' until payment is confirmed (Phase 3).
    // ──────────────────────────────────────────────────────────────
    public function register(RegisterRequest $request): JsonResponse
    {
        // Respect the instance's open/closed registration setting.
        if (! (bool) config_cache('pixelfed.open_registration')) {
            return response()->json([
                'message' => 'Registration is currently closed.',
            ], 403);
        }

        $user = User::create([
            'name'              => $request->filled('name') ? strip_tags($request->name) : $request->username,
            'username'          => strtolower($request->username),
            'email'             => strtolower($request->email),
            'password'          => Hash::make($request->password),
            'app_register_ip'   => $request->ip(),
            'role'              => 'regular',
            'subscription_status' => 'none',
            'register_source'   => 'mobile',
        ]);

        // Reload so profile_id is populated (set by UserObserver in same request).
        $user->refresh();

        $tokenData = $this->tokenService->issueToken($user, $request->device_name);

        return response()->json([
            'message'           => 'Account created successfully.',
            'user'              => $this->formatUser($user),
            'intent'            => $request->role ?? 'regular',
            'access_token'      => $tokenData['access_token'],
            'token_type'        => $tokenData['token_type'],
            'expires_at'        => $tokenData['expires_at'],
        ], 201);
    }

    // ──────────────────────────────────────────────────────────────
    // POST /api/mobile/auth/login
    //
    // Validates credentials, records the attempt, and issues a
    // Passport PAT if successful. Rate-limited at 5 attempts per
    // 5 minutes per IP to prevent brute force.
    // ──────────────────────────────────────────────────────────────
    public function login(LoginRequest $request): JsonResponse
    {
        $rateLimitKey = 'mobile-login:' . $request->ip();

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $this->recordLoginAttempt($request, null, false, 'rate_limited');

            return response()->json([
                'message'    => 'Too many login attempts. Please try again later.',
                'error_code' => 'RATE_LIMITED',
                'retry_after' => RateLimiter::availableIn($rateLimitKey),
            ], 429);
        }

        $user = User::where('email', strtolower($request->email))->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($rateLimitKey, 300); // 5 minute decay

            $this->recordLoginAttempt($request, $user, false, 'invalid_credentials');

            // Throw a ValidationException so the response structure matches
            // a standard 422 — client can render field-level errors.
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        // Credentials are valid — clear the rate limiter and record success.
        RateLimiter::clear($rateLimitKey);
        $this->recordLoginAttempt($request, $user, true, null);

        // Update last active timestamp without touching updated_at on profile.
        $user->timestamps = false;
        $user->last_active_at = now();
        $user->save();
        $user->timestamps = true;

        $tokenData = $this->tokenService->issueToken($user, $request->device_name);

        return response()->json([
            'user'         => $this->formatUser($user),
            'access_token' => $tokenData['access_token'],
            'token_type'   => $tokenData['token_type'],
            'expires_at'   => $tokenData['expires_at'],
        ]);
    }

    // ──────────────────────────────────────────────────────────────
    // POST /api/mobile/auth/logout
    // Requires: auth:api middleware
    //
    // Revokes only the token used in this request.
    // The user stays authenticated on all other devices.
    // ──────────────────────────────────────────────────────────────
    public function logout(Request $request): JsonResponse
    {
        $this->tokenService->revokeCurrentToken($request);

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    // ──────────────────────────────────────────────────────────────
    // POST /api/mobile/auth/logout-all
    // Requires: auth:api middleware
    //
    // Revokes every active token for this user across all devices.
    // ──────────────────────────────────────────────────────────────
    public function logoutAll(Request $request): JsonResponse
    {
        $this->tokenService->revokeAll($request->user());

        return response()->json([
            'message' => 'All sessions have been terminated.',
        ]);
    }

    // ──────────────────────────────────────────────────────────────
    // GET /api/mobile/auth/me
    // Requires: auth:api middleware
    //
    // Returns current authenticated user's data plus role and
    // subscription state for the mobile client to gate UI with.
    // ──────────────────────────────────────────────────────────────
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->refresh();

        return response()->json([
            'user' => $this->formatUser($user),
        ]);
    }

    // ──────────────────────────────────────────────────────────────
    // Private helpers
    // ──────────────────────────────────────────────────────────────

    /**
     * Insert a record into login_attempts.
     * Uses DB::table to avoid needing a full Eloquent model in Phase 1.
     */
    private function recordLoginAttempt(
        Request $request,
        ?User $user,
        bool $succeeded,
        ?string $failureReason
    ): void {
        try {
            DB::table('login_attempts')->insert([
                'user_id'        => $user?->id,
                'email'          => strtolower($request->email ?? ''),
                'ip_address'     => $request->ip(),
                'user_agent'     => $request->userAgent(),
                'device_hash'    => $request->device_hash,
                'succeeded'      => $succeeded,
                'failure_reason' => $failureReason,
                'attempted_at'   => now(),
            ]);
        } catch (\Throwable) {
            // Never let audit logging break the auth flow.
        }
    }

    /**
     * Consistent user object returned to the mobile client.
     * Only exposes what the client needs — nothing sensitive.
     */
    private function formatUser(User $user): array
    {
        return [
            'id'                  => (string) $user->id,
            'name'                => $user->name,
            'username'            => $user->username,
            'avatar'              => $user->avatar(),
            'role'                => $user->role ?? 'regular',
            'subscription_status' => $user->subscription_status ?? 'none',
            'email_verified'      => (bool) $user->email_verified_at,
        ];
    }
}
