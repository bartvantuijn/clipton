@extends('layouts.app')
@section('title', 'Settings')
@section('content')
@include('youtube')
<form class="panel" method="post" action="/settings/twitch">
    @csrf
    @method('PUT')
    <small>Automatic import</small>
    <h1>Twitch</h1>
    <p>@include('twitch-status')</p>
    <label>Your Twitch channel<input name="channel" autocomplete="off" autocapitalize="off" placeholder="Channel name" value="{{ old('channel', auth()->user()->channel) }}"></label>
    <p>Checks public broadcasts every 15 minutes. Existing archives are skipped. Clear the channel to stop new imports.</p>
    <div class="options">
        <label>Clip length (s)<input type="number" name="clip_length" min="5" max="180" required value="{{ old('clip_length', auth()->user()->clip_length) }}"></label>
        <label>Max clips<input type="number" name="clip_limit" min="1" max="40" required value="{{ old('clip_limit', auth()->user()->clip_limit) }}"></label>
        <label>Min spacing (s)<input type="number" name="clip_spacing" min="0" max="3600" required value="{{ old('clip_spacing', auth()->user()->clip_spacing) }}"></label>
    </div>
    <button>Save Twitch settings</button>
</form>
<form class="panel" method="post" action="/settings/ai">
    @csrf
    @method('PUT')
    <small>Optional · OpenAI</small>
    <h2>Highlight analysis</h2>
    <p>Send three reduced frames per candidate to OpenAI for titles and ranking. Frames may contain faces or chat. API charges apply. Full video and audio stay local.</p>
    <label><input type="checkbox" name="ai_enabled" value="1" @checked(auth()->user()->ai_enabled)> Analyze new recordings</label>
    <label>API key<input type="password" autocomplete="new-password" name="openai_key" placeholder="{{ auth()->user()->openai_key ? 'Saved · leave blank to keep' : 'Enter an OpenAI key' }}"></label>
    <label>Model<input name="ai_model" required value="{{ auth()->user()->ai_model }}"></label>
    <label>Title language<input name="ai_language" required value="{{ auth()->user()->ai_language }}"></label>
    <label>Game profile<select name="ai_profile">
        @foreach(['auto', ...array_keys(\App\Services\HighlightAnalysis::PROFILES)] as $profile)
            <option value="{{ $profile }}" @selected(auth()->user()->ai_profile === $profile)>{{ $profile === 'auto' ? 'Automatic per moment' : ucwords(str_replace('_', ' ', $profile)) }}</option>
        @endforeach
    </select></label>
    <label>Max requests per recording<input type="number" min="1" max="40" name="ai_limit" required value="{{ auth()->user()->ai_limit }}"></label>
    <p>Extra candidates compete for the available clip slots. If AI is unavailable, local detection continues.</p>
    <button>Save highlight settings</button>
    @if(auth()->user()->openai_key)<button name="remove" value="1" formnovalidate>Remove API key</button>@endif
</form>
<form class="panel" method="post" action="/settings/storage" id="storage">
    @csrf @method('PUT')
    <small>Storage</small>
    <h2>Keep recordings and clips</h2>
    <p>Hourly cleanup applies to existing files too. Approved clips awaiting upload are always kept.</p>
    @foreach(\App\Services\MediaRetention::CATEGORIES as $key => $label)
        <label>{{ $label }}<select name="retention[{{ $key }}]">
            @foreach([0, 7, 30, 90] as $days)
                <option value="{{ $days }}" @selected((auth()->user()->retention[$key] ?? 0) == $days)>{{ $days ? $days.' days' : 'Always' }}</option>
            @endforeach
        </select></label>
    @endforeach
    <button>Save storage settings</button>
</form>
<form class="panel" method="post" action="/settings">
    @csrf
    @method('PUT')
    <small>Owner account</small>
    <h1>Settings</h1>
    <p>{{ auth()->user()->email }}</p>
    @include('profile')
    <button>Save changes</button>
</form>
@endsection
