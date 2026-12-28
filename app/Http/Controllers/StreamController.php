<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessStream;
use App\Models\Clip;
use App\Models\Publication;
use App\Models\Stream;
use App\Models\User;
use App\Services\TwitchService;
use App\Services\VideoProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StreamController extends Controller
{
    public function index(Request $request): View
    {
        $pendingOnly = $request->boolean('pending');
        $pending = fn ($query) => $query->whereNull('removed_at')->where('decision', 'pending');
        // Migrated clips can predate the bulk import by several weeks.
        $streams = Stream::query()->select(['id', 'name', 'status', 'created_at', 'duration', 'broadcast_at'])
            ->withCount(['clips as available_count' => fn ($query) => $query->whereNull('removed_at'), 'clips as pending_count' => $pending])
            ->addSelect(['preview_id' => Clip::select('id')->whereColumn('stream_id', 'streams.id')->whereNull('removed_at')->orderBy('start')->limit(1)])
            ->selectRaw('COALESCE(broadcast_at, (SELECT MIN(created_at) FROM clips WHERE stream_id = streams.id AND clips.created_at < streams.created_at), streams.created_at) AS sort_time')
            ->withCasts(['sort_time' => 'datetime'])
            ->when($pendingOnly, fn ($query) => $query->whereHas('clips', $pending))
            ->orderByDesc('sort_time')->orderByDesc('id')->paginate(10)->withQueryString();

        $archives = collect($request->user()->archives);
        $archives = $archives->except(Stream::whereIn('twitch_id', $archives->keys())->pluck('twitch_id')->all())->reverse();

        return view('dashboard', compact('streams', 'archives', 'pendingOnly'));
    }

    public function show(Stream $stream): View
    {
        $available = $stream->clips()->whereNull('removed_at');

        return view('recording', [
            'stream' => $stream,
            'pending' => (clone $available)->where('decision', 'pending')->count(),
            'clips' => $available->with('stream')->orderBy('start')->paginate(12)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recording' => 'required|file|extensions:mp4,mov,mkv,webm|max:16777216',
            'length' => 'required|integer|between:5,180',
            'limit' => 'required|integer|between:1,20',
            'spacing' => 'required|integer|between:0,3600',
        ]);

        $file = $request->file('recording');
        $source = $file->store('streams', 'local');
        abort_unless($source, 507);
        unset($data['recording']);
        $data['source'] = $source;
        $data['fingerprint'] = hash_file('sha256', $file->getRealPath());
        $data['name'] = mb_substr($file->getClientOriginalName(), 0, 255);

        DB::transaction(function () use ($data): void {
            $stream = Stream::create($data);
            ProcessStream::dispatch($stream->id);
        });

        return to_route('streams');
    }

    public function archive(Request $request, string $vod, TwitchService $twitch): RedirectResponse
    {
        DB::transaction(function () use ($request, $vod, $twitch): void {
            $owner = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($owner->channel && isset($owner->archives[$vod]), 404);
            abort_if(Stream::where('twitch_id', $vod)->exists(), 409);
            $twitch->enqueue($owner, $vod, $owner->archives[$vod]);
        });

        return to_route('streams')->with('status', 'Twitch recording queued.');
    }

    public function generate(Request $request, Stream $stream): RedirectResponse
    {
        $data = $request->validate([
            'length' => 'required|integer|between:5,180',
            'limit' => 'required|integer|between:1,40',
            'spacing' => 'required|integer|between:0,3600',
        ]);
        DB::transaction(function () use ($stream, $data): void {
            $recording = Stream::lockForUpdate()->findOrFail($stream->id);
            abort_unless($recording->status === 'complete' && ($recording->twitch_id || Storage::disk('local')->exists($recording->source)), 409);
            $recording->analysis = null;
            $recording->ai_failed = false;
            $recording->update([...$data, 'status' => 'queued']);
            ProcessStream::dispatch($recording->id);
        });

        return to_route('streams')->with('status', 'New analysis queued. Existing clips and decisions stay unchanged.');
    }

    public function retry(Stream $stream): RedirectResponse
    {
        DB::transaction(function () use ($stream): void {
            abort_unless(Stream::whereKey($stream->id)->where('status', 'failed')->update(['status' => 'queued']), 409);
            ProcessStream::dispatch($stream->id);
        });

        return back();
    }

    public function thumbnail(Clip $clip, VideoProcessor $processor): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_if($clip->removed_at || ! $disk->exists($clip->path()), 404);
        $path = $clip->thumbnailPath();

        if (! $disk->exists($path)) {
            // Serialize first access with retention so deleted clips cannot leave previews behind.
            DB::transaction(function () use ($clip, $disk, $path, $processor): void {
                $clip = Clip::whereKey($clip->id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
                if ($disk->exists($path)) {
                    return;
                }

                $frame = $processor->thumbnail($disk->path($clip->path()), $clip->playLength());
                abort_unless($disk->put($path . '.tmp', $frame) && $disk->move($path . '.tmp', $path), 500);
            });
        }

        return response()->file($disk->path($path), ['Cache-Control' => 'no-cache', 'Content-Type' => 'image/jpeg'])->setPrivate();
    }

    public function video(Clip $clip, Request $request): BinaryFileResponse
    {
        $original = $request->boolean('original');
        abort_if($original && ! $clip->alternate, 404);
        $path = Storage::disk('local')->path($original ? $clip->alternatePath() : ($request->boolean('uncut') ? $clip->uncutPath() : $clip->path()));
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'no-store', 'Content-Type' => 'video/mp4'])->setPrivate();
    }

    public function destroy(Stream $stream): RedirectResponse
    {
        abort_unless(in_array($stream->status, ['failed', 'complete']), 409);
        abort_if($stream->clips()->whereIn('id', Publication::where('state', '!=', 'uploaded')->select('clip_id'))->exists(), 409);
        $disk = Storage::disk('local');
        abort_unless($disk->delete($stream->source) && $disk->deleteDirectory("clips/{$stream->id}"), 500);
        $stream->delete();

        return to_route('streams');
    }
}
