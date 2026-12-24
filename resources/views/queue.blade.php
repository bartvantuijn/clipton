@extends('layouts.app')
@section('title', 'Queue')
@section('content')
<small>Review history</small>
<h1>{{ ucfirst($decision) }} clips</h1>
<nav>
    <a href="/queue" @if($decision === 'approved') aria-current="page" @endif>Approved</a>
    <a href="/queue?rejected=1" @if($decision === 'rejected') aria-current="page" @endif>Rejected</a>
    <a href="/published">Published</a>
</nav>
@if($decision === 'approved')
    <p>{{ config('services.youtube.uploads') && auth()->user()->auto_publish ? 'Daily at '.auth()->user()->upload_times.' · '.auth()->user()->timezone : 'Automatic uploads off' }} · <a href="/settings#youtube">Publishing settings</a></p>
@endif
<div class="history">
    @forelse($clips as $clip)
        <article>
            <video controls playsinline preload="none" src="/clips/{{ $clip->id }}"></video>
            <form method="post" action="/clips/{{ $clip->id }}/title">
                @csrf @method('PATCH')
                <label>Title<input name="title" maxlength="100" required value="{{ $clip->label() }}"></label>
                <button>Save title</button>
            </form>
            @if($decision === 'approved' && auth()->user()->youtube && config('services.youtube.uploads'))
                <form method="post" action="/clips/{{ $clip->id }}/upload" onsubmit="return confirm('Upload the saved title and clip to YouTube now?')">
                    @csrf
                    <button>Upload now · {{ auth()->user()->visibility }}</button>
                </form>
            @endif
            <p><a href="/clips/{{ $clip->id }}/download">Download MP4</a></p>
            <form method="post" action="/clips/{{ $clip->id }}/decision">
                @csrf @method('PATCH')
                <input type="hidden" name="from" value="{{ $decision }}">
                <input type="hidden" name="decision" value="pending">
                <button class="quiet">Return to review</button>
            </form>
        </article>
    @empty
        <p>No {{ $decision }} clips yet.</p>
    @endforelse
</div>
@if($clips->previousPageUrl())<a href="{{ $clips->previousPageUrl() }}">Newer</a>@endif
@if($clips->nextPageUrl())<a href="{{ $clips->nextPageUrl() }}">Older</a>@endif
@endsection
