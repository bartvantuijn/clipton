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
<div id="library">
    <h2>Recordings</h2>
    @forelse($streams as $stream)
        <article>
            <strong>{{ $stream->name }}</strong>
            <p>{{ $stream->duration ? gmdate('H:i:s', $stream->duration).' · ' : '' }}{{ $stream->clips->count() }} clips</p>
            @if($pending = $stream->clips->where('decision', 'pending')->count())
                <p><a href="/?stream={{ $stream->id }}">Review {{ $pending }} clips →</a></p>
            @endif
            @if($stream->ai_requests)<p>{{ $stream->ai_requests }} AI requests</p>@endif
            @if($stream->ai_failed)<p>AI analysis stopped. Remaining moments use local detection. Check your model, API access and usage limits.</p>@endif
            @if($stream->status === 'failed')
                <p role="alert">Processing failed. Check the file format and available disk space.</p>
                <form method="post" action="/streams/{{ $stream->id }}/retry">@csrf<button>Retry processing</button></form>
            @elseif($stream->status === 'complete')
                <small>Complete</small>
                @php($hasSource = Storage::disk('local')->exists($stream->source))
                <p>{{ $hasSource ? 'Original saved' : 'Original removed' }}</p>
                @if($stream->twitch_id || $hasSource)
                    <details>
                        <summary>Reanalyze and generate more clips</summary>
                        <form method="post" action="/streams/{{ $stream->id }}/generate">
                            @csrf
                            <p>Only new, non-overlapping moments will be added. Existing clips keep their decisions. The original AI request limit still applies.</p>
                            @unless($hasSource)<p>Clipton will download the Twitch recording again if available.</p>@endunless
                            <div class="options">
                                <label>Clip length (s)<input type="number" name="length" min="5" max="180" required value="{{ $stream->length }}"></label>
                                <label>Max extra clips<input type="number" name="limit" min="1" max="40" required value="5"></label>
                                <label>Min spacing (s)<input type="number" name="spacing" min="0" max="3600" required value="{{ $stream->spacing }}"></label>
                            </div>
                            <button>Generate extra clips</button>
                        </form>
                    </details>
                @endif
                @if($stream->analysis === [])<p>No new distinct moments detected.</p>@endif
            @else
                <small data-processing>{{ ucfirst($stream->status) }}…</small>
            @endif
            <div class="clips">
                @foreach($stream->clips as $clip)
                    <div>
                        <video controls playsinline preload="none" data-poster="/clips/{{ $clip->id }}/thumbnail" src="/clips/{{ $clip->id }}"></video>
                        <p>{{ gmdate('H:i:s', $clip->start) }} · {{ $clip->signal }}</p>
                        <p>{{ $clip->decision === 'held' ? 'Upload unconfirmed · excluded' : ucfirst($clip->decision) }} · {{ $clip->label() }}</p>
                        @if($clip->alternate)<a target="_blank" rel="noopener" href="/clips/{{ $clip->id }}?original=1">Watch original Shorts cut ↗</a>@endif
                        @if($clip->score)<p>{{ $clip->score }}/5 · {{ $clip->reason }}</p>@endif
                    </div>
                @endforeach
            </div>
            @if(in_array($stream->status, ['complete', 'failed']))
                <form action="/streams/{{ $stream->id }}" method="post" onsubmit="return confirm('Delete this recording and all its clips?')">
                    @csrf @method('DELETE')
                    <button class="quiet">Delete recording and clips</button>
                </form>
            @endif
        </article>
    @empty
        <p>No recordings yet. New broadcasts will appear here.</p>
    @endforelse
    @if($streams->previousPageUrl())<a href="{{ $streams->previousPageUrl() }}">Newer</a>@endif
    @if($streams->nextPageUrl())<a href="{{ $streams->nextPageUrl() }}">Older</a>@endif
</div>
<script>
    if (location.hash === '#import') document.querySelector('#import').open = true;
    const library = document.querySelector('#library');
    async function refresh() {
        if (!library.querySelector('[data-processing]')) return;
        try {
            if (![...library.querySelectorAll('video')].some(video => !video.paused)) {
                const response = await fetch(location.href);
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const updated = page.querySelector('#library');
                if (updated && library.innerHTML !== updated.innerHTML) {
                    library.innerHTML = updated.innerHTML;
                    observePreviews();
                }
            }
        } finally {
            setTimeout(refresh, 5000);
        }
    }
    setTimeout(refresh, 5000);
</script>
@include('thumbnails')
@endsection
