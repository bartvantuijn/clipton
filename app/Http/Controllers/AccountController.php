<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function login(): View
    {
        return view('login', ['setup' => ! User::exists()]);
    }

    public function setup(Request $request): RedirectResponse
    {
        abort_if(User::exists(), 403);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email|max:255',
            'timezone' => 'required|timezone',
            'password' => 'required|string|min:12|max:72|confirmed',
        ]);

        // The unique owner column also protects simultaneous first visits.
        try {
            $user = User::create($data);
        } catch (UniqueConstraintViolationException) {
            abort(403);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('dashboard');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials)) {
            return back()->withErrors(['email' => 'Incorrect email or password.'])->onlyInput('email');
        }
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate([
            'name' => 'required|string|max:80',
            'timezone' => 'required|timezone',
        ]));

        return back()->with('status', 'Settings saved.');
    }

    public function storage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'retention' => 'required|array:source,pending,rejected,uploaded|size:4',
            'retention.*' => 'required|integer|in:0,7,30,90',
        ]);
        $request->user()->retention = array_map('intval', $data['retention']);
        $request->user()->save();

        return back()->with('status', 'Storage settings saved.');
    }

    public function twitch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel' => 'nullable|string|regex:/^[A-Za-z0-9_]{1,25}$/',
            'clip_length' => 'required|integer|between:5,180',
            'clip_limit' => 'required|integer|between:1,40',
            'clip_spacing' => 'required|integer|between:0,3600',
        ]);
        $user = $request->user();
        $channel = strtolower($data['channel'] ?? '') ?: null;
        if (strtolower($user->channel ?? '') !== ($channel ?? '')) {
            $user->archives = null;
            $user->seen_vods = null;
            $user->checked_at = null;
            $user->check_failed = false;
        }
        $user->channel = $channel;
        $user->clip_length = $data['clip_length'];
        $user->clip_limit = $data['clip_limit'];
        $user->clip_spacing = $data['clip_spacing'];
        $user->save();

        return back()->with('status', $channel ? 'Twitch settings saved.' : 'Automatic import disabled.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
