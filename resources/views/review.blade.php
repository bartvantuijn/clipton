@extends('layouts.app')
@section('title', 'Review')
@section('body', $clips->isEmpty() ? '' : 'reviewing')
@section('content')
@if($clips->isEmpty())
    <small>Review</small>
    <h1>Welcome, {{ auth()->user()->name }}</h1>
    <section>
        <img src="/images/logo.svg" width="56" alt="">
        <h2>You're all caught up</h2>
        <p>@include('twitch-status')</p>
        @if(auth()->user()->channel)
            <a href="/streams">View streams →</a>
        @else
            <a href="/settings">Set up automatic Twitch import →</a>
        @endif
    </section>
    <p><a href="/streams#import">Import a recording</a></p>
    <script>
        setInterval(async () => {
            if (document.hidden) return;
            const response = await fetch('/');
            if (response.ok && (await response.text()).includes('id="feed"')) location.reload();
        }, 30000);
    </script>
@else
    @vite('resources/js/review.js')
    <div id="feed" data-token="{{ csrf_token() }}">
        @foreach($clips as $clip)
            <div class="moment" data-id="{{ $clip->id }}">
                <video playsinline muted loop preload="none" data-src="/clips/{{ $clip->id }}"></video>
                <span class="stamp"></span>
                <div class="caption">
                    <small>{{ $clip->score ? 'AI ' . $clip->score . '/5 · ' . str_replace('_', ' ', $clip->profile) : $clip->signal }} · {{ $clip->duration }}s</small>
                    <button class="edit" aria-label="Edit title"><span>{{ $clip->label() }}</span> ✎</button>
                    @if($clip->stream->twitch_id)
                        <a target="_blank" rel="noopener" href="https://www.twitch.tv/videos/{{ $clip->stream->twitch_id }}?t={{ gmdate('H\hi\ms\s', $clip->start) }}">Twitch ↗</a>
                    @endif
                    {{ gmdate('H:i:s', $clip->start) }} · <a href="/clips/{{ $clip->id }}/download">Download</a>
                    @if($clip->alternate)
                        · <a target="_blank" rel="noopener" href="/clips/{{ $clip->id }}?original=1">Shorts cut ↗</a>
                    @endif
                    <progress max="1" value="0" aria-label="Playback position"></progress>
                </div>
            </div>
        @endforeach
    </div>
    <div class="review-top">
        <a href="/streams">‹ Streams</a>
        <span id="counter"></span>
        <a href="/statistics">Stats</a>
        <a href="/queue">Queue</a>
    </div>
    <div class="review-bottom">
        <div id="notice" aria-live="polite">Swipe up to skip · Tap to pause</div>
        <div class="controls">
            <button id="reject">✕ Reject</button>
            <button id="undo" disabled>Undo</button>
            <button id="sound">Unmute</button>
            <button id="approve">✓ Approve</button>
        </div>
    </div>
    <div id="done" hidden>
        <h2>{{ $clips->hasMorePages() ? 'Batch complete' : "You're all caught up" }}</h2>
        <a href="{{ $clips->hasMorePages() && request()->integer('stream') ? '/?stream='.request()->integer('stream') : '/' }}">{{ $clips->hasMorePages() ? 'Review more clips →' : 'Back to dashboard' }}</a>
    </div>
    <dialog id="editor">
        <form>
            <label>Clip title<input name="title" required maxlength="100"></label>
            <button>Save title</button>
            <button type="button" class="quiet">Cancel</button>
        </form>
    </dialog>
@endif
@endsection
