<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Minimal staff login — no starter kit installed, so this is the whole
 * auth surface: a form, Auth::attempt, and a role-based landing page.
 * Customers never log in here; guests order without an account.
 */
final class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'These credentials do not match our records.']);
        }

        $user = Auth::user();

        if ($user === null || ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This account is disabled. Ask an admin to reactivate it.']);
        }

        $request->session()->regenerate();

        return redirect()->intended($this->landingFor($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function landingFor(User $user): string
    {
        return match ($user->role) {
            'admin' => '/admin',
            'kitchen' => '/kitchen',
            'rider' => '/deliveries',
            'sales' => '/sales',
            default => '/',
        };
    }
}
