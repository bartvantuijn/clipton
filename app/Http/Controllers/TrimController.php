<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use App\Services\VideoProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TrimController extends Controller
{
    public function __invoke(Request $request, Clip $clip, VideoProcessor $processor): Response
    {
        $request->validate([
            'start' => ['required', 'integer', 'min:0'],
            'end' => ['required', 'integer', 'gt:start', 'max:' . $clip->duration],
        ]);
        abort_if($clip->removed_at || $clip->decision !== 'pending', 409);
        $disk = Storage::disk('local');
        $source = $clip->uncutPath();
        abort_unless($disk->exists($source), 404);
        $old = $clip->path();
        $clip->trim_start = $request->integer('start');
        $clip->trim_end = $clip->duration - $request->integer('end');
        $target = $clip->path();
        $temp = $source . '.' . Str::uuid() . '.mp4';

        // Render outside the transaction. An approval during rendering must win.
        try {
            if ($target !== $source && $target !== $old) {
                $processor->trim($disk->path($source), $disk->path($temp), $clip->trim_start, $clip->playLength());
            }
            DB::transaction(function () use ($clip, $old, $disk, $temp, $target, $source): void {
                $locked = Clip::whereKey($clip->id)->whereNull('removed_at')->where('decision', 'pending')->lockForUpdate()->first();
                abort_if(! $locked || $locked->path() !== $old, 409);
                if ($target === $old) {
                    return;
                }
                if ($target !== $source) {
                    abort_unless($disk->move($temp, $target), 500);
                }
                abort_unless($disk->delete($clip->thumbnailPath()), 500);
                $clip->save();
            });
            if ($old !== $source && $old !== $target) {
                DB::transaction(function () use ($clip, $old, $disk): void {
                    $current = Clip::whereKey($clip->id)->lockForUpdate()->first();
                    if ($current && $current->path() !== $old) {
                        $disk->delete($old);
                    }
                });
            }
        } finally {
            $disk->delete($temp);
        }

        return response()->noContent();
    }
}
