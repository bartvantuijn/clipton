<?php

namespace App\Http\Controllers;

use App\Jobs\UploadClip;
use App\Models\Clip;
use App\Models\Publication;
use App\Services\PublishingService;
use App\Services\YouTubeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class YouTubeController extends Controller
{
    private function scope(): string
    {
        $read = 'https://www.googleapis.com/auth/youtube.readonly';

        return config('services.youtube.uploads') ? $read . ' https://www.googleapis.com/auth/youtube.upload' : $read;
    }

    public function connect(Request $request): RedirectResponse
    {
        if ($request->boolean('saved_client')) {
            $encrypted = Storage::disk('local')->get('google-client.enc');
            abort_unless($encrypted, 404);
            $input = Crypt::decrypt($encrypted);
        } else {
            $input = $request->validate(['client_id' => 'required|string|max:255', 'client_secret' => 'required|string|max:512']);
        }

        $state = Str::random(48);
        $verifier = Str::random(64);
        $request->session()->put('youtube_oauth', Crypt::encrypt([...$input, 'state' => $state, 'verifier' => $verifier, 'expires' => time() + 600]));

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $input['client_id'],
            'redirect_uri' => config('app.url') . '/youtube/callback',
            'response_type' => 'code',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'scope' => $this->scope(),
            'state' => $state,
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]));
    }

    public function callback(Request $request, YouTubeService $youtube): RedirectResponse
    {
        $failed = fn () => to_route('settings')->withErrors(['youtube' => 'Could not connect YouTube. Check the client, callback URL and channel permissions.']);
        $session = $request->session()->pull('youtube_oauth');
        if (! $session) {
            return $failed();
        }
        $data = Crypt::decrypt($session);
        if ($data['expires'] <= time() || ! hash_equals($data['state'], (string) $request->string('state')) || ! $request->filled('code')) {
            return $failed();
        }

        try {
            $credentials = ['client_id' => $data['client_id'], 'client_secret' => $data['client_secret']];
            $token = Http::asForm()->withoutRedirecting()->timeout(15)->post(YouTubeService::TOKEN, [
                ...$credentials,
                'code' => (string) $request->string('code'),
                'code_verifier' => $data['verifier'],
                'redirect_uri' => config('app.url') . '/youtube/callback',
                'grant_type' => 'authorization_code',
            ])->throw()->json();
            if (empty($token['refresh_token']) || array_diff(explode(' ', $this->scope()), explode(' ', $token['scope'] ?? ''))) {
                return $failed();
            }
            $owner = $request->user();
            $owner->youtube = [
                ...$credentials,
                'upload_access' => config('services.youtube.uploads'),
                'refresh_token' => $token['refresh_token'],
                'access_token' => $token['access_token'],
                'expires' => time() + $token['expires_in'],
            ];
            $owner->channel_stats = $youtube->channel($owner);
            $owner->auto_publish = false;
            $owner->synced_at = null;
            $owner->sync_failed = false;
            $owner->save();
        } catch (Throwable) {
            return $failed();
        }

        return to_route('settings')->with('status', 'YouTube connected. Check the channel before enabling scheduled uploads.');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $owner = $request->user();
        $token = $owner->youtube['refresh_token'] ?? null;
        $owner->youtube = null;
        $owner->auto_publish = false;
        $owner->channel_stats = null;
        $owner->synced_at = null;
        $owner->save();
        $request->session()->forget('youtube_oauth');
        if ($token && config('services.youtube.uploads')) {
            try {
                Http::asForm()->withoutRedirecting()->timeout(8)->post('https://oauth2.googleapis.com/revoke', ['token' => $token])->throw();
            } catch (Throwable) {
                return back()->with('status', 'Disconnected locally. Revoke access in your Google account.');
            }
        }

        return back()->with('status', 'YouTube disconnected.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'upload_times' => ['required', 'string', 'max:143', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d(?:,\s*(?:[01]\d|2[0-3]):[0-5]\d)*$/'],
            'visibility' => 'required|in:private,unlisted,public',
            'description' => ['nullable', 'string', 'max:5000', 'not_regex:/[<>]/'],
            'made_for_kids' => 'required|boolean',
            'auto_publish' => 'sometimes|boolean',
        ]);
        $owner = $request->user();
        abort_if($request->boolean('auto_publish') && ! config('services.youtube.uploads'), 403);
        if ($request->boolean('auto_publish') && ! $owner->canUpload()) {
            return back()->withErrors(['youtube' => 'Connect a YouTube channel first.']);
        }
        $owner->upload_times = collect(explode(',', $data['upload_times']))->map(fn ($time) => trim($time))->unique()->sort()->implode(',');
        $owner->visibility = $data['visibility'];
        $owner->description = $data['description'] ?? null;
        $owner->made_for_kids = $request->boolean('made_for_kids');
        $owner->auto_publish = $request->boolean('auto_publish');
        $owner->save();

        return back()->with('status', 'Publishing settings saved.');
    }

    public function upload(Clip $clip, PublishingService $publisher): RedirectResponse
    {
        abort_unless(config('services.youtube.uploads'), 403);
        if (! $publisher->reserve($clip->id)) {
            return back()->withErrors(['upload' => 'Check the connection and approval. Previously uploaded moments cannot be sent again.']);
        }

        return to_route('published')->with('status', 'Upload queued.');
    }

    public function index(): View
    {
        return view('published', ['publications' => Publication::latest('uploaded_at')->orderByDesc('id')->paginate(20)]);
    }

    public function statistics(): View
    {
        $clips = Publication::where('channel', auth()->user()->channel_stats['id'] ?? '')
            ->whereNotNull('statistics')->get(['title', 'youtube_id', 'statistics'])
            ->reject(fn ($item) => $item->statistics['unavailable'] ?? false);

        return view('statistics', [
            'total' => $clips->count(),
            'comments' => $clips->sum('statistics.comments'),
            'videos' => Publication::where('channel', auth()->user()->channel_stats['id'] ?? '')->where('state', 'uploaded')->latest('uploaded_at')->paginate(20),
            'views' => $clips->sum('statistics.views'),
            'likes' => $clips->sum('statistics.likes'),
            'leaders' => $clips->sortByDesc('statistics.views')->take(5),
        ]);
    }

    public function sync(Request $request, YouTubeService $youtube): RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner->youtube, 409);
        $youtube->sync($owner);

        return back()->with('status', $owner->sync_failed ? 'Sync failed. Check YouTube access.' : 'Statistics updated.');
    }

    public function inspect(Request $request, Publication $publication, YouTubeService $youtube): RedirectResponse
    {
        $owner = $request->user();
        abort_unless($owner->youtube && $owner->channel_stats['id'] === $publication->channel && $publication->state === 'inspect', 409);
        $data = $request->validate(['video_id' => ['nullable', 'regex:/^[a-zA-Z0-9_-]{11}$/']]);

        try {
            if ($youtube->reconcile($owner, $publication, $data['video_id'] ?? null)) {
                return back()->with('status', 'Upload confirmed.');
            }
        } catch (Throwable) {
            // Keep the reservation until the owner confirms the outcome.
        }

        return back()->withErrors(['upload' => 'Unable to confirm. Check YouTube Studio before retrying.']);
    }

    public function retry(Request $request, Publication $publication): RedirectResponse
    {
        abort_unless($request->user()->canUpload(), 403);
        $data = $request->validate(['confirmed' => 'accepted', 'title' => ['required', 'string', 'max:100', 'not_regex:/[<>]/']]);
        abort_unless($request->user()->youtube && $request->user()->channel_stats['id'] === $publication->channel, 409);
        abort_unless(Publication::whereKey($publication->id)->where('state', 'inspect')->update([
            'state' => 'queued',
            'upload_url' => null,
            'deadline' => null,
            'title' => $data['title'],
            'description' => $request->user()->description,
            'visibility' => $request->user()->visibility,
            'made_for_kids' => $request->user()->made_for_kids,
        ]), 409);
        UploadClip::dispatch($publication->id);

        return back()->with('status', 'Retry queued.');
    }
}
