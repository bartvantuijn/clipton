@extends('layouts.app')
@section('title', 'Published')
@section('content')
@php($owner = auth()->user())
<small>YouTube</small>
<h1>Published</h1>
<nav><a href="/queue">Approved</a><a href="/queue?rejected=1">Rejected</a><a href="/published" aria-current="page">Published</a></nav>
<p><a href="/statistics">View channel statistics →</a></p>
@forelse($publications as $publication)
    <article>
        <small>{{ $publication->state === 'inspect' ? 'Check upload' : $publication->state }} · {{ $publication->statistics['privacy'] ?? $publication->visibility }}</small>
        <h2>{{ $publication->title }}</h2>
        <p>{{ ($publication->uploaded_at ?? $publication->created_at)->timezone($owner->timezone ?? 'UTC')->format('M j, Y H:i') }} · {{ $publication->legacy_sources ? 'Imported from Shorts' : ($publication->slot ? 'Scheduled' : 'Manual') }}
        @foreach($publication->legacy_sources ?? [] as $source)
            @if(str_starts_with($source, 'twitch-'))
                @php([$vod, $start] = explode(':', substr($source, 7)))
                · <a href="https://www.twitch.tv/videos/{{ $vod }}?t={{ (int) $start }}s">VOD {{ $vod }} at {{ $start }}s</a>
            @endif
        @endforeach</p>
        @if($publication->youtube_id)
            <a href="https://youtu.be/{{ $publication->youtube_id }}">Watch on YouTube ↗</a>
            @if($publication->statistics['unavailable'] ?? false)
                <p>Video unavailable</p>
            @elseif($publication->statistics)
                <p>{{ $publication->statistics['views'] ?? '—' }} views · {{ $publication->statistics['likes'] ?? '—' }} likes · {{ $publication->statistics['comments'] ?? '—' }} comments · {{ $publication->statistics['status'] ?? '' }}</p>
            @endif
        @elseif($publication->state === 'inspect')
            <p>Check YouTube Studio first. Scheduled uploads for this channel pause until all uncertain uploads are resolved.</p>
            @if(($owner->channel_stats['id'] ?? null) === $publication->channel)
                <form action="/publications/{{ $publication->id }}/inspect" method="post">
                    @csrf
                    <label>Existing YouTube video ID (optional)<input name="video_id" placeholder="Leave blank to check upload session"></label>
                    <button>Check or link upload</button>
                </form>
                @if(config('services.youtube.uploads'))
                <form action="/publications/{{ $publication->id }}/retry" method="post">
                    @csrf
                    <label>Retry title<input name="title" value="{{ $publication->title }}" maxlength="100" required></label>
                    <p>Retry uses your current description, audience and {{ $owner->visibility }} visibility.</p>
                    <label><input type="checkbox" name="confirmed" required> I checked that this video is absent from YouTube.</label>
                    <button>Retry upload</button>
                </form>
                @endif
            @else
                <a href="/settings#youtube">Reconnect the original channel</a>
            @endif
        @else
            <p>Upload in progress · <a href="/published">Refresh</a></p>
        @endif
    </article>
@empty
    <p>No uploads yet.</p>
@endforelse
@if($publications->previousPageUrl())<a href="{{ $publications->previousPageUrl() }}">Newer</a>@endif
@if($publications->nextPageUrl())<a href="{{ $publications->nextPageUrl() }}">Older</a>@endif
@endsection
