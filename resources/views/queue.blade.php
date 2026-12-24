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
    <p>{{ auth()->user()->canUpload() && auth()->user()->auto_publish ? 'Daily at '.auth()->user()->upload_times.' · '.auth()->user()->timezone : 'Automatic uploads off' }} · <a href="/settings#youtube">Publishing settings</a></p>
    @if($schedule)
        <p><strong>{{ count($schedule) }} {{ Str::plural('clip', count($schedule)) }} scheduled through {{ last($schedule)->format('l, j M Y · H:i') }}</strong></p>
    @elseif($clips->total() && auth()->user()->canUpload() && auth()->user()->auto_publish)
        <p>Publishing paused. <a href="/published">Check uploads</a></p>
    @endif
@endif
<div class="history">
    @forelse($clips as $clip)
        <article>
            @if(isset($schedule[$clip->id]))
                <p>Estimated upload<br><strong><time datetime="{{ $schedule[$clip->id]->toIso8601String() }}">{{ $schedule[$clip->id]->format('l, j M · H:i') }}</time></strong></p>
            @elseif($decision === 'approved')
                <p>Not scheduled</p>
            @endif
            <video controls playsinline preload="none" data-poster="/clips/{{ $clip->id }}/thumbnail" src="/clips/{{ $clip->id }}"></video>
            <form method="post" action="/clips/{{ $clip->id }}/title">
                @csrf @method('PATCH')
                <label>Title<input name="title" maxlength="100" required value="{{ $clip->label() }}"></label>
                <button>Save title</button>
            </form>
            @if($decision === 'approved' && auth()->user()->canUpload())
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
@if($clips->previousPageUrl())<a href="{{ $clips->previousPageUrl() }}">Previous</a>@endif
@if($clips->nextPageUrl())<a href="{{ $clips->nextPageUrl() }}">Next</a>@endif
@include('thumbnails')
@endsection
