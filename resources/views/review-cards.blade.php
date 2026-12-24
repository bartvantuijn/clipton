<div id="feed" data-total="{{ $total }}" data-next="{{ $clips->hasMorePages() ? $clips->last()->id : '' }}" data-token="{{ csrf_token() }}">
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
