<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessStream;
use App\Models\Clip;
use App\Models\Publication;
use App\Models\Stream;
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
        return view('dashboard', ['streams' => Stream::with('clips')->latest('id')->paginate(10)]);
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

    public function retry(Stream $stream): RedirectResponse
    {
        DB::transaction(function () use ($stream): void {
            abort_unless(Stream::whereKey($stream->id)->where('status', 'failed')->update(['status' => 'queued']), 409);
            ProcessStream::dispatch($stream->id);
        });

        return back();
    }

    public function video(Clip $clip): BinaryFileResponse
    {
        $path = Storage::disk('local')->path($clip->path());
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'private, no-store', 'Content-Type' => 'video/mp4']);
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
