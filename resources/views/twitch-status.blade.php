@if(!auth()->user()->channel)
    Automatic import is off
@elseif(auth()->user()->check_failed)
    Twitch check failed for {{ auth()->user()->channel }}. Retrying automatically.
@elseif(!auth()->user()->checked_at)
    Waiting for the first check of {{ auth()->user()->channel }}
@else
    Watching {{ auth()->user()->channel }} · Checked {{ auth()->user()->checked_at->diffForHumans() }}
@endif
