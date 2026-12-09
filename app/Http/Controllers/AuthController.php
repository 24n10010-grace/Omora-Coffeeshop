<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('app.index');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $user = User::where('username', $credentials['username'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Username atau kata sandi tidak sesuai.']);
        }

        if (! $user->is_active) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Akun ini sedang dinonaktifkan. Hubungi Supervisor.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        AuditService::log(
            $user->id,
            'LOGIN',
            'M01 Autentikasi',
            'Pengguna ' . $user->nama_lengkap . ' (' . strtoupper($user->role) . ') masuk ke sistem.',
            $request->ip()
        );

        return redirect()->intended(route('app.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            AuditService::log(
                $user->id,
                'LOGOUT',
                'M01 Autentikasi',
                'Pengguna ' . $user->nama_lengkap . ' keluar dari sistem.',
                $request->ip()
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Sesi Anda telah diakhiri dengan aman.');
    }
}

