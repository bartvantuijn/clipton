<?php

namespace App\Http\Controllers;

use App\Services\HighlightAnalysis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'ai_limit' => 'required|integer|between:1,40',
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
}
