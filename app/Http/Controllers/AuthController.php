<?php

namespace App\Http\Controllers;

use App\Models\ResidentAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        // Strong input validation (prevents injection & attacks)
        $request->validate([
            'email' => 'required|email:rfc,dns',
            'password' => 'required|string|min:6|max:64',
        ]);

        // Login throttle protection (5 attempts per minute)
        if ($rateLimitResponse = $this->checkRateLimit($request)) {
            return $rateLimitResponse;
        }

        $credentials = [
            'email' => strtolower(trim($request->email)),
            'password' => $request->password,
        ];

        // Attempt login (avoid unconditional long-lived remember tokens)
        if (!Auth::attempt($credentials, false)) {
            RateLimiter::hit($this->throttleKey($request), 60);

            return back()->withErrors(['email' => 'Invalid credentials.'])
                         ->withInput();
        }

        RateLimiter::clear($this->throttleKey($request));

        // 🔐 Prevent session fixation attacks
        $request->session()->regenerate();

        $user = Auth::user();

        // Check if banned or soft-deleted
        if ($user->is_active == 0 || !empty($user->deleted_at)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return back()->withErrors(['email' => 'Your account is inactive or deleted.']);
        }

        // Super Admin Login
        if ($user->isSuperAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        // resident (Resident) Login
        if ($user->role === 'resident') {

            $assignment = ResidentAssignment::where('user_id', $user->id)->first();

            if (!$assignment) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return back()->withErrors(['email' => 'You are not assigned to any society.']);
            }

            return redirect()->route('member.dashboard');
        }

        //  Unauthorized Role
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return back()->withErrors(['email' => 'Unauthorized access.']);
    }



    // RATE LIMITER FUNCTION
    protected function checkRateLimit(Request $request)
    {
        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors([
                'email' => 'Too many login attempts. Try again in 1 minute.',
            ]);
        }
    }

    protected function throttleKey(Request $request)
    {
        return Str::lower($request->email) . '|' . $request->ip();
    }
}
