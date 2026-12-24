@extends('layouts.app')
@section('title', 'Statistics')
@section('content')
@php($owner = auth()->user())
<small>YouTube</small>
<h1>Statistics</h1>
<a href="/published">Publication history →</a>
@if($owner->youtube)
    @php($stats = $owner->channel_stats['statistics'])
    <article>
        <h2>{{ $owner->channel_stats['title'] }}</h2>
        <div class="metrics">
            @foreach(['viewCount' => 'Channel views', 'subscriberCount' => 'Subscribers', 'videoCount' => 'Videos'] as $key => $label)
                <div>{{ $label }}<strong>{{ isset($stats[$key]) ? number_format($stats[$key]) : '—' }}</strong></div>
            @endforeach
        </div>
        @if($leaders->isNotEmpty())
            <h3>Tracked Shorts</h3>
            <div class="metrics">
                @foreach(['Views' => $views, 'Likes' => $likes, 'Comments' => $comments] as $label => $value)
                    <div>{{ $label }}<strong>{{ number_format($value) }}</strong></div>
                @endforeach
            </div>
            <h3>Top Shorts</h3>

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

<h2>Tracked videos · {{ $total }}</h2>
@foreach($videos as $video)
    <article>
        <small>{{ $video->uploaded_at?->format('M j, Y') }} · {{ $video->legacy_sources ? 'Shorts' : 'Clipton' }}</small>
        <h3><a href="https://youtu.be/{{ $video->youtube_id }}">{{ $video->title }} ↗</a></h3>
        @if($video->statistics['unavailable'] ?? false)
            <p>Video unavailable</p>
        @else
            <p>{{ $video->statistics['views'] ?? '—' }} views · {{ $video->statistics['likes'] ?? '—' }} likes · {{ $video->statistics['comments'] ?? '—' }} comments</p>
        @endif
    </article>
@endforeach
@if($videos->previousPageUrl())<a href="{{ $videos->previousPageUrl() }}">Newer</a>@endif
@if($videos->nextPageUrl())<a href="{{ $videos->nextPageUrl() }}">Older</a>@endif
@endsection
