<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('admin.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required'],
            'password' => ['required'],
        ]);

        // Limit guessing per username and IP: 5 failed attempts, then a five-minute wait.
        $throttleKey = 'admin-login:'.Str::lower((string) $request->input('username')).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()->withErrors([
                'username' => __('messages.too_many_login_attempts', ['minutes' => (int) ceil(RateLimiter::availableIn($throttleKey) / 60)]),
            ]);
        }

        if (Auth::guard('admin')->attempt($credentials)) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return redirect('/admin');
        }

        RateLimiter::hit($throttleKey, 300);

        return back()->withErrors([
            'username' => 'Invalid credentials.',
        ]);
    }

    public function dashboard()
    {
        $admin = Auth::guard('admin')->user();

        return view('admin.dashboard', compact('admin'));
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}