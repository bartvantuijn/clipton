<?php

namespace App\Http\Controllers;

use App\Services\HighlightAnalysis;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class IntegrationController extends Controller
{
    public function ai(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($request->boolean('remove')) {
            $user->openai_key = null;
            $user->ai_enabled = false;
            $user->save();

            return back()->with('status', 'OpenAI key removed.');
        }

        $data = $request->validate([
            'openai_key' => ['nullable', 'string', 'max:512', 'regex:/^\S+$/'],
            'ai_model' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._:-]+$/'],
            'ai_language' => ['required', 'string', 'max:40', 'regex:/^[\pL -]+$/u'],
            'ai_profile' => ['required', Rule::in(['auto', ...array_keys(HighlightAnalysis::PROFILES)])],
            'ai_limit' => 'required|integer|between:1,20',
            'ai_enabled' => 'sometimes|boolean',
        ]);
        $user->openai_key = $data['openai_key'] ?? $user->openai_key;
        $user->ai_enabled = $request->boolean('ai_enabled');
        if ($user->ai_enabled && ! $user->openai_key) {
            return back()->withErrors(['openai_key' => 'Add an OpenAI key before enabling analysis.']);
        }

        $user->ai_model = $data['ai_model'];
        $user->ai_language = $data['ai_language'];
        $user->ai_profile = $data['ai_profile'];
        $user->ai_limit = $data['ai_limit'];
        $user->save();

        return back()->with('status', 'Highlight settings saved.');
    }

    public function connect(Request $request): RedirectResponse
    {
        $data = $request->validate(['client_id' => 'required|alpha_num:ascii|max:100', 'client_secret' => 'required|string|max:255']);
        $state = Str::random(48);
        $request->session()->put('twitch_verification', [
            'state' => $state,
            'expires' => time() + 600,
            'client_id' => $data['client_id'],
            'secret' => Crypt::encryptString($data['client_secret']),
        ]);

        return redirect()->away('https://id.twitch.tv/oauth2/authorize?' . http_build_query([
            'client_id' => $data['client_id'],
            'redirect_uri' => config('app.url') . '/twitch/callback',
            'response_type' => 'code',
            'scope' => '',
            'state' => $state,
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $session = $request->session()->pull('twitch_verification');
        $failed = fn () => to_route('settings')->withErrors(['twitch' => 'Could not verify Twitch. Check your credentials and callback URL.']);
        if (! $session || time() >= $session['expires'] || ! hash_equals($session['state'], (string) $request->string('state')) || ! $request->filled('code')) {
            return $failed();
        }

        try {
            $token = Http::asForm()->withoutRedirecting()->timeout(12)->post('https://id.twitch.tv/oauth2/token', [
                'client_id' => $session['client_id'],
                'client_secret' => Crypt::decryptString($session['secret']),
                'code' => (string) $request->string('code'),
                'grant_type' => 'authorization_code',
                'redirect_uri' => config('app.url') . '/twitch/callback',
            ])->json('access_token');
            if (! is_string($token) || $token === '') {
                return $failed();
            }
            $identity = Http::withToken($token)->withoutRedirecting()->timeout(12)->get('https://id.twitch.tv/oauth2/validate');
            $login = $identity->json('login');
            if (! $identity->successful() || $identity->json('client_id') !== $session['client_id'] || ! is_string($login) || ! preg_match('/^[a-z0-9_]{1,25}$/', $login)) {
                return $failed();
            }
        } catch (ConnectionException) {
            return $failed();
        } finally {
            // Public archive discovery needs no ongoing access to the Twitch account.
            if (isset($token) && is_string($token) && $token !== '') {
                try {
                    Http::asForm()->withoutRedirecting()->timeout(5)->post('https://id.twitch.tv/oauth2/revoke', [
                        'client_id' => $session['client_id'], 'token' => $token,
                    ]);
                } catch (ConnectionException) {
                    // Discard the temporary token even if revocation is unavailable.
                }
            }
        }

        $user = $request->user();
        if ($user->channel !== $login) {
            $user->seen_vods = null;
            $user->checked_at = null;
            $user->check_failed = false;
        }
        $user->channel = $login;
        $user->verified_channel = $login;
        $user->save();

        return to_route('settings')->with('status', 'Twitch channel verified.');
    }
}
