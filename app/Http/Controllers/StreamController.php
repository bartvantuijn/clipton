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
    public function index(): View
    {
        return view('dashboard', [
            'streams' => Stream::with(['clips' => fn ($query) => $query->whereNull('removed_at')])->latest('id')->paginate(10),
            'archives' => collect(auth()->user()->archives)->except(Stream::whereNotNull('twitch_id')->pluck('twitch_id')->all()),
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
                Clip::whereKey($clip->id)->whereNull('removed_at')->lockForUpdate()->firstOrFail();
                if ($disk->exists($path)) {
                    return;
                }

                $frame = $processor->thumbnail($disk->path($clip->path()), $clip->duration);
                abort_unless($disk->put($path . '.tmp', $frame) && $disk->move($path . '.tmp', $path), 500);
            });
        }

        return response()->file($disk->path($path), ['Cache-Control' => 'no-cache', 'Content-Type' => 'image/jpeg'])->setPrivate();
    }

    public function video(Clip $clip, Request $request): BinaryFileResponse
    {
        $original = $request->boolean('original');
        abort_if($original && ! $clip->alternate, 404);
        $path = Storage::disk('local')->path($original ? $clip->alternatePath() : $clip->path());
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
