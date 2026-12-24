@php($owner = auth()->user())
<div class="panel" id="youtube">
    <small>Publishing</small>
    <h2>YouTube</h2>
    @unless(config('services.youtube.uploads'))
        <p role="status">Read-only mode · YouTube uploads are disabled on this server.</p>
    @endunless
    @if(config('services.youtube.uploads') && $owner->youtube && !$owner->canUpload())
        <p role="status">Reconnect Google to grant upload access. Scheduling stays off until you enable it.</p>
    @endif
    @if($owner->youtube)
        <p>Connected to <a href="https://www.youtube.com/channel/{{ $owner->channel_stats['id'] }}">{{ $owner->channel_stats['title'] }}</a></p>
        <form action="/youtube/disconnect" method="post">
            @csrf
            <button class="quiet">Disconnect and stop scheduling</button>
        </form>
    @endif
    <details @if(!$owner->canUpload()) open @endif>
        <summary>{{ $owner->youtube ? 'Reconnect' : 'Connect a channel' }}</summary>
        @if(Storage::disk('local')->exists('google-client.enc'))
            <form method="post" action="/youtube/connect">
                @csrf
                <input type="hidden" name="saved_client" value="1">
                <label>Register this callback on the saved Google client<input readonly value="{{ config('app.url') }}/youtube/callback"></label>
                <button>Connect with saved Google client</button>
            </form>
            <details>
                <summary>Use a different Google client</summary>
        @endif
        <form method="post" action="/youtube/connect">
            @csrf
            <p>Enable YouTube Data API v3 and register this callback for a Google web application.</p>
            <label>Callback URL<input readonly value="{{ config('app.url') }}/youtube/callback"></label>
            <label>Client ID<input name="client_id" required></label>
            <label>Client secret<input name="client_secret" type="password" autocomplete="new-password" required></label>
            <button>Connect with Google</button>
        </form>
        @if(Storage::disk('local')->exists('google-client.enc'))
            </details>
        @endif
    </details>
    <form method="post" action="/settings/youtube">
        @csrf @method('PUT')
        <label>Daily times · {{ $owner->timezone }}<input required name="upload_times" value="{{ old('upload_times', $owner->upload_times) }}"></label>
        <p>Separate times with commas. One approved clip per slot, oldest first. Missed slots stay open for 15 minutes.</p>
        <label>Visibility<select name="visibility">
            @foreach(['private', 'unlisted', 'public'] as $value)
                <option value="{{ $value }}" @selected($owner->visibility === $value)>{{ ucfirst($value) }}</option>
            @endforeach
        </select></label>
        <label>Audience<select name="made_for_kids">
            <option value="0" @selected(!$owner->made_for_kids)>Not made for kids</option>
            <option value="1" @selected($owner->made_for_kids)>Made for kids</option>
        </select></label>
        <label>Default description<textarea name="description" rows="4" maxlength="5000">{{ $owner->description }}</textarea></label>
        <label><input type="checkbox" name="auto_publish" value="1" @checked($owner->auto_publish) @disabled(!$owner->canUpload())> Automatically upload approved clips</label>
        <button>Save publishing settings</button>
    </form>
</div>
