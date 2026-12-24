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
            const response = await fetch(location.href);
            if (response.ok && (await response.text()).includes('id="feed"')) location.reload();
        }, 30000);
    </script>
@else
    @vite('resources/js/review.js')
    @include('review-cards')
    <div class="review-top">
        <a href="/streams">‹ Streams</a>
        <span id="counter">1 / {{ $total }}</span>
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
        <h2>You're all caught up</h2>
        <a href="/">Back to dashboard</a>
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
