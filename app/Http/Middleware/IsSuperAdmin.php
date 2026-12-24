<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IsSuperAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if ($user && $user->role === 'super_admin') {
            if (!$user->is_active || !empty($user->deleted_at)) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
                return redirect()->route('login')->with('error', 'Your account is inactive or deleted.');
            }
            return $next($request);
        }

        // Optional: redirect instead of abort
        return redirect()->route('login')->with('error', 'Unauthorized — Only Super Admins can access this page.');
    }
}
