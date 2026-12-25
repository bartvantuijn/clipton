@extends('layouts.app')
@section('title', 'Streams')
@section('content')
<small>Sources</small>
<h1>Streams</h1>
<p>@include('twitch-status') · <a href="/settings">Settings</a></p>
@if($archives->isNotEmpty())
<details>
    <summary>Import an earlier Twitch broadcast ({{ $archives->count() }})</summary>
    @foreach($archives as $id => $title)
        <form class="archive-row" method="post" action="/archives/{{ $id }}">
            @csrf
            <a href="https://www.twitch.tv/videos/{{ $id }}" target="_blank" rel="noopener">{{ $title }} · {{ $id }} ↗</a>
            <button>Import</button>
        </form>
    @endforeach
</details>
@endif
<details id="import" @if($errors->any()) open @endif>
<summary>Import a local recording</summary>
<form class="import" method="post" enctype="multipart/form-data" action="/streams">
    @csrf
    <h2>Import recording</h2>
    <label>MP4, MOV, MKV or WebM · Up to 16 GB and 24 hours
        <input type="file" name="recording" accept=".mp4,.mov,.mkv,.webm" required>
    </label>
    <div class="options">
        <label>Clip length (s)<input type="number" name="length" min="5" max="180" value="{{ old('length', 20) }}" required></label>
        <label>Max clips<input type="number" name="limit" min="1" max="20" value="{{ old('limit', 10) }}" required></label>
        <label>Min spacing (s)<input type="number" name="spacing" min="0" max="3600" value="{{ old('spacing', 90) }}" required></label>
    </div>
    <p>Recordings and clips follow your <a href="/settings#storage">storage settings</a>.</p>
    <button>Find highlights</button>
</form>
</details>
@include('recordings')
<script>
    if (location.hash === '#import') document.querySelector('#import').open = true;
</script>
@include('processing')
@endsection
