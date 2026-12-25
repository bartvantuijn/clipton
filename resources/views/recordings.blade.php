<div id="library">
    <div class="library-bar">
        <h2>Recordings · {{ $streams->total() }}</h2>
        <a href="{{ $pendingOnly ? '/streams' : '/streams?pending=1' }}">{{ $pendingOnly ? 'Show all' : 'Needs review' }}</a>
    </div>
    @forelse($streams as $stream)
        @php($details = route('streams.show', ['stream' => $stream, 'from' => $streams->currentPage(), 'pending' => (int) $pendingOnly]))
        <article class="recording">
            @if($stream->preview_id)
                <a href="{{ $details }}" tabindex="-1" aria-hidden="true"><img loading="lazy" src="/clips/{{ $stream->preview_id }}/thumbnail" width="60" height="106" alt=""></a>
            @endif
            <div>
                <small>{{ $stream->broadcast_at ? 'Twitch' : ($stream->sort_time < $stream->created_at ? 'Estimated' : 'Imported') }} · {{ $stream->sort_time->timezone(auth()->user()->timezone ?? 'UTC')->format('j M Y · H:i') }}</small>
                <h3><a href="{{ $details }}">{{ $stream->name }}</a></h3>
                <p>{{ $stream->duration ? gmdate('H:i:s', $stream->duration).' · ' : '' }}{{ $stream->available_count }} {{ Str::plural('clip', $stream->available_count) }}
                @if($stream->status === 'failed') · <a href="{{ $details }}">Failed · Retry</a>
                @elseif($stream->status !== 'complete') · <span data-processing>{{ ucfirst($stream->status) }}…</span>
                @endif</p>
                <div class="recording-actions">
                    @if($stream->pending_count)<a href="/?stream={{ $stream->id }}&amp;from={{ $streams->currentPage() }}&amp;pending={{ (int) $pendingOnly }}">Review {{ $stream->pending_count }} →</a>@endif
                    <a href="{{ $details }}">Details</a>
                </div>
            </div>
        </article>
    @empty
        <p>{{ $pendingOnly ? 'No recordings need review.' : 'No recordings yet. New broadcasts will appear here.' }}</p>
    @endforelse
    @include('pages', ['pages' => $streams])
</div>
