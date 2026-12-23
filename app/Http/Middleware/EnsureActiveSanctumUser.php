<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSanctumUser
{
    /**
     * Reject API requests authenticated with Sanctum tokens belonging to
     * inactive or soft-deleted accounts, and revoke persistent tokens.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (!$user->is_active || !empty($user->deleted_at))) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'Your account is inactive or has been deleted. Please login again.',
            ], 401);
        }

        return $next($request);
    }
}
