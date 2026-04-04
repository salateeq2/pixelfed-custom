<?php

namespace App\Services;

use App\User;
use Illuminate\Http\Request;

class MobileTokenService
{
    /**
     * Issue a Passport token with Mastodon API scopes for the given user.
     *
     * The token includes scopes required by Pixelfed's Mastodon API endpoints.
     * Returns an array ready to be serialised into the API response.
     *
     * @param  User    $user
     * @param  string  $deviceName  Human-readable label (e.g. "iPhone 14 Pro")
     * @return array{access_token: string, token_type: string, expires_at: string}
     */
    public function issueToken(User $user, string $deviceName): array
    {
        // Revoke any previous token with the exact same device name
        // so that re-login from the same device doesn't accumulate orphaned tokens.
        $user->tokens()
             ->where('name', $deviceName)
             ->where('revoked', false)
             ->update(['revoked' => true]);

        // Create token with Mastodon API scopes so /api/v1/* endpoints work
        $scopes = ['read', 'write', 'follow', 'push'];
        $tokenResult = $user->createToken($deviceName, $scopes);

        // Sync the scopes to the token (required for Personal Access Tokens)
        $tokenResult->token->scopes = $scopes;
        $tokenResult->token->save();

        // The expiry time mirrors what Passport configured globally
        // in AuthServiceProvider (default ~356 days).
        // Phase 2 will shorten this and add rotation.
        $expiresAt = $tokenResult->token->expires_at
            ? $tokenResult->token->expires_at->toIso8601String()
            : now()->addDays(356)->toIso8601String();

        return [
            'access_token' => $tokenResult->accessToken,
            'token_type'   => 'Bearer',
            'expires_at'   => $expiresAt,
        ];
    }

    /**
     * Revoke all active tokens for a given user.
     * Used by the "logout from all devices" endpoint.
     */
    public function revokeAll(User $user): void
    {
        $user->tokens()->update(['revoked' => true]);
    }

    /**
     * Revoke only the token that is currently making this request.
     * Used by the single-device logout endpoint.
     */
    public function revokeCurrentToken(Request $request): void
    {
        $request->user()->token()->revoke();
    }
}
