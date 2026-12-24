@extends('layouts.app')
@section('title', 'Published')
@section('content')
@php($owner = auth()->user())
<small>YouTube</small>
<h1>Published</h1>
<nav><a href="/queue">Approved</a><a href="/queue?rejected=1">Rejected</a><a href="/published" aria-current="page">Published</a></nav>
@if($owner->youtube)
    @php($stats = $owner->channel_stats['statistics'])
    <article>
        <h2>{{ $owner->channel_stats['title'] }}</h2>
        <div class="options">
            @foreach(['viewCount' => 'Channel views', 'subscriberCount' => 'Subscribers', 'videoCount' => 'Videos'] as $key => $label)
                <div>{{ $label }}<h2>{{ isset($stats[$key]) ? number_format($stats[$key]) : '—' }}</h2></div>
            @endforeach
        </div>
        @if($leaders->isNotEmpty())
            <h3>Top Shorts</h3>
            <p>Clipton uploads · {{ number_format($views) }} views · {{ number_format($likes) }} likes</p>
            <ol>
                @foreach($leaders as $leader)
                    <li><a href="https://youtu.be/{{ $leader->youtube_id }}">{{ $leader->title }}</a> · {{ number_format($leader->statistics['views'] ?? 0) }} views</li>
                @endforeach
            </ol>
        @endif
        <p>{{ $owner->synced_at ? 'Updated '.$owner->synced_at->diffForHumans() : 'Updates hourly' }}</p>
        @if($owner->sync_failed)<p role="alert">Last sync failed. Check your connection.</p>@endif
        <form action="/youtube/sync" method="post">@csrf<button>Refresh statistics</button></form>
    </article>
@else
    <p><a href="/settings#youtube">Connect YouTube</a></p>
@endif
@forelse($publications as $publication)
    <article>
        <small>{{ $publication->state === 'inspect' ? 'Check upload' : $publication->state }} · {{ $publication->statistics['privacy'] ?? $publication->visibility }}</small>
        <h2>{{ $publication->title }}</h2>
        <p>{{ ($publication->uploaded_at ?? $publication->created_at)->timezone($owner->timezone ?? 'UTC')->format('M j, Y H:i') }} · {{ $publication->slot ? 'Scheduled' : 'Manual' }}</p>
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
