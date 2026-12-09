<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ItFlowSessionController extends Controller
{
    public function create(): View
    {
        return view('itflow.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'nip' => ['required', 'string'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'nip.required' => 'Masukkan NIP.',
            'nip.regex' => 'NIP harus terdiri dari 10 angka.',
            'password.required' => 'Masukkan password.',
        ]);

        $key = 'itflow-login:'.hash('sha256', strtolower($credentials['nip']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->withInput($request->only('nip'))
                ->withErrors(['nip' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik."]);
        }

        $identifier = $credentials['nip'];
        $user = strcasecmp($identifier, 'Developer') !== 0
            ? User::query()->where('nip', $identifier)->get()->first(fn ($candidate) => $candidate->nip === $identifier)
            : User::query()->where('role', 'developer')->whereRaw('LOWER(username) = ?', [strtolower($identifier)])->first();
        if (! $user || ! $user->is_active || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return back()->withInput($request->only('nip'))
                ->withErrors(['nip' => 'NIP atau password salah.']);
        }

        Auth::login($user);
        RateLimiter::clear($key);
        $request->session()->regenerate();

        $workspaces = $user->workspaces();
        $workspace = in_array($user->default_workspace, $workspaces, true)
            ? $user->default_workspace : ($workspaces[0] ?? null);
        if ($workspace === null) {
            Auth::logout();

            return back()->withErrors(['nip' => 'Akun belum memiliki workspace aktif.']);
        }

        return redirect($workspace === 'finance' ? route('finance.dashboard') : route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function switchWorkspace(Request $request): RedirectResponse
    {
        $data = $request->validate(['workspace' => ['required', Rule::in(['it', 'finance'])]]);
        abort_unless($request->user()->belongsToWorkspace($data['workspace']), 403);

        $request->user()->update(['default_workspace' => $data['workspace']]);

        return redirect($data['workspace'] === 'finance' ? route('finance.dashboard') : route('dashboard'));
    }
}
