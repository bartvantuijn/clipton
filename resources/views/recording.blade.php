@extends('layouts.app')
@section('title', 'Recording')
@section('content')
<a href="{{ route('streams', ['page' => max(1, request()->integer('from')), 'pending' => (int) request()->boolean('pending')]) }}">← Streams</a>
<div id="library">
    <article>
        <strong>{{ $stream->name }}</strong>
        <p>{{ $stream->duration ? gmdate('H:i:s', $stream->duration).' · ' : '' }}{{ $clips->total() }} clips</p>
        @if($pending)
            <p><a href="/?stream={{ $stream->id }}&amp;details={{ $clips->currentPage() }}&amp;from={{ max(1, request()->integer('from')) }}&amp;pending={{ (int) request()->boolean('pending') }}">Review {{ $pending }} clips →</a></p>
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
            @foreach($clips as $clip)
                <div>
                    <video controls playsinline preload="none" data-poster="/clips/{{ $clip->id }}/thumbnail" src="/clips/{{ $clip->id }}"></video>
                    <p>{{ gmdate('H:i:s', $clip->start + $clip->trim_start) }} · {{ $clip->signal }}</p>
                    <p>{{ $clip->decision === 'held' ? 'Upload unconfirmed · excluded' : ucfirst($clip->decision) }} · {{ $clip->label() }}</p>
                    @if($clip->alternate)<a target="_blank" rel="noopener" href="/clips/{{ $clip->id }}?original=1">Watch original Shorts cut ↗</a>@endif
                    @if($clip->score)<p>{{ $clip->score }}/5 · {{ $clip->reason }}</p>@endif
                </div>
            @endforeach
        </div>
        @include('pages', ['pages' => $clips])
        @if(in_array($stream->status, ['complete', 'failed']))
            <form action="/streams/{{ $stream->id }}" method="post" onsubmit="return confirm('Delete this recording and all its clips?')">
                @csrf @method('DELETE')
                <button class="quiet">Delete recording and clips</button>
            </form>
        @endif
    </article>
</div>
@include('thumbnails')
@include('processing')
@endsection
