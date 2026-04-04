<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * EnsureDesignerRole
 *
 * PHASE 1 STUB — wired into routes but not yet enforcing payment.
 *
 * Phase 3 will complete this middleware with:
 *   - subscription.status state check
 *   - grace period window check
 *   - automatic role downgrade on expiry
 *
 * For now it passes all authenticated users through so existing tests
 * are not broken while subscription infrastructure is being built.
 */
class EnsureDesignerRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message'    => 'Unauthenticated.',
                'error_code' => 'UNAUTHENTICATED',
            ], 401);
        }

        // TODO Phase 3: uncomment and complete enforcement.
        // if ($user->role !== 'designer') {
        //     return response()->json([
        //         'message'     => 'A Designer subscription is required.',
        //         'error_code'  => 'DESIGNER_REQUIRED',
        //         'upgrade_url' => url('/api/mobile/subscription/status'),
        //     ], 403);
        // }

        return $next($request);
    }
}
