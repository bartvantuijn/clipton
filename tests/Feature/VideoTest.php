<?php

namespace Tests\Feature;

use App\Jobs\ProcessStream;
use App\Models\Stream;
use App\Models\User;
use App\Services\HighlightDetector;
use App\Services\VideoProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class VideoTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_peaks_outrank_single_signals_and_windows_do_not_overlap(): void
    {
        $audio = array_fill(0, 100, -40);
        $motion = array_fill(0, 100, 3);
        $audio[5] = $audio[50] = $audio[51] = -12;
        $motion[50] = $motion[97] = 24;
        $detector = new HighlightDetector;
        $clips = $detector->select($audio, $motion, 100, 20, 3, 0);
        $this->assertSame([40, 0, 80], array_column($clips, 'start'));
        $this->assertSame(['Sound and motion', 'Audio rise', 'Visual change'], array_column($clips, 'signal'));
        $this->assertCount(1, $detector->select($audio, $motion, 100, 20, 3, 90));
        $this->assertSame([], $detector->select([], array_fill(0, 30, 0), 30, 20, 3, 0));
    }

    public function test_a_late_reaction_prioritizes_the_visible_event(): void
    {
        $audio = array_fill(0, 60, -50);
        $motion = array_fill(0, 60, 4);
        $motion[30] = 17;
        $audio[32] = -12;
        $clips = (new HighlightDetector)->select($audio, $motion, 60, 20, 1, 0);
        $this->assertSame(30, $clips[0]['peak']);
        $this->assertSame('Sound and motion', $clips[0]['signal']);
    }

    public function test_private_upload_retry_and_deletion(): void
    {
        Queue::fake();
        $disk = Storage::fake('local');
        $this->get('/clips/1')->assertRedirect('/login');
        $this->get('/clips/1/thumbnail')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->post('/streams', ['recording' => UploadedFile::fake()->create('bad.txt')])->assertSessionHasErrors('recording');
        $this->post('/streams', [
            'recording' => UploadedFile::fake()->create('recording.mp4'),
            'length' => 20, 'limit' => 2, 'spacing' => 90,
        ])->assertRedirect('/streams');
        $stream = Stream::firstOrFail();
        $disk->assertExists($stream->source);
        $this->delete("/streams/{$stream->id}")->assertStatus(409);
        (new ProcessStream($stream->id))->failed();
        $this->post("/streams/{$stream->id}/retry")->assertRedirect();
        $this->post("/streams/{$stream->id}/retry")->assertStatus(409);
        Queue::assertPushed(ProcessStream::class, 2);
        $stream->update(['status' => 'complete']);
        $this->delete("/streams/{$stream->id}")->assertRedirect('/streams');
        $disk->assertMissing($stream->source);
    }

    public function test_trim_preserves_audio_and_original_and_only_changes_pending_clips(): void
    {
        $disk = Storage::fake('local');
        $stream = Stream::create(['source' => 'demo.mp4', 'name' => 'Demo', 'length' => 6, 'limit' => 2, 'spacing' => 20]);
        $clip = $stream->clips()->create(['start' => 50, 'duration' => 6, 'signal' => 'Audio']);
        $url = "/clips/{$clip->id}";
        $disk->makeDirectory("clips/{$stream->id}");
        $disk->put($clip->thumbnailPath(), 'old');
        (new Process(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'testsrc2=s=180x320:d=6',
            '-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=stereo', '-t', '6', '-c:v', 'libx264', '-c:a', 'aac', $disk->path($clip->path())]))->mustRun();
        $original = $disk->get($clip->path());
        $cut = ['start' => 1, 'end' => 4];
        $this->patchJson($url . '/trim', $cut)->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        foreach ([[-1, 3], [2, 2], [0, 7], [2, 1]] as [$start, $end]) {
            $this->patchJson($url . '/trim', compact('start', 'end'))->assertUnprocessable();
        }
        $this->patchJson($url . '/trim', $cut)->assertNoContent();
        $clip->refresh();
        $path = $clip->path();
        $this->assertSame(50, $clip->start);
        $this->assertSame(3, $clip->playLength());
        $this->assertSame([3, true], (new VideoProcessor)->inspect($disk->path($path)));
        $disk->assertMissing($clip->thumbnailPath());
        $this->assertSame($original, $disk->get($clip->uncutPath()));
        $this->assertSame($disk->path($path), $this->get($url . '/download')->baseResponse->getFile()->getPathname());
        $this->assertSame($disk->path($clip->uncutPath()), $this->get($url . '?uncut=1')->baseResponse->getFile()->getPathname());
        $this->get('/')->assertSee('Trimmed')->assertSee('3s');
        $this->patchJson($url . '/trim', ['start' => 0, 'end' => 6])->assertNoContent();
        $disk->assertMissing($path);
        $this->assertSame($original, $disk->get($clip->refresh()->path()));
        $clip->decision = 'approved';
        $clip->save();
        $this->patchJson($url . '/trim', $cut)->assertConflict();
    }

    public function test_silent_video_is_rendered_and_playable(): void
    {
        if ((new Process(['ffmpeg', '-version']))->run() !== 0) {
            $this->markTestSkipped('FFmpeg is required.');
        }

        $disk = Storage::fake('local');
        $source = $disk->path('video.mp4');
        (new Process(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=black:s=320x180:d=3',
            '-f', 'lavfi', '-i', 'testsrc2=s=320x180:d=3', '-filter_complex', '[0][1]concat=n=2:v=1:a=0', $source]))->mustRun();

        foreach (['rocket_league', 'general', 'auto'] as $profile) {
            $frames = (new VideoProcessor)->frames($source, ['start' => 0, 'duration' => 6, 'peak' => 3], $profile);
            $this->assertCount(3, $frames);
            $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($frames[1])[2]);
        }

        $this->actingAs(User::factory()->create())->post('/streams', [
            'recording' => new UploadedFile($source, 'source.mp4', test: true),
            'length' => 20, 'limit' => 2, 'spacing' => 90,
        ])->assertRedirect('/streams');
        $stream = Stream::firstOrFail();
        $this->assertSame('complete', $stream->status);
        $clip = $stream->clips()->sole();
        $this->assertSame([6, false], (new VideoProcessor)->inspect($disk->path($clip->path())));
        $url = "/clips/{$clip->id}/thumbnail";
        $this->get('/streams')->assertSee($url)->assertDontSee('<video', false);
        $this->get("/streams/{$stream->id}")->assertSee('Visual change')->assertSee($url);
        $disk->assertMissing($clip->thumbnailPath());
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-cache, private');
        $this->assertSame([360, 640, IMAGETYPE_JPEG], array_slice(getimagesize($disk->path($clip->thumbnailPath())), 0, 3));
        $this->mock(VideoProcessor::class)->shouldNotReceive('thumbnail');
        $this->get($url)->assertOk();
        $this->get("/clips/{$clip->id}", ['Range' => 'bytes=0-99'])->assertStatus(206)->assertHeader('Cache-Control', 'no-store, private');
        $this->get("/clips/{$clip->id}/download")->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNull($stream->expires_at);
        $this->put('/settings/storage', ['retention' => ['source' => 7, 'pending' => 0, 'uploaded' => 0, 'rejected' => 0]])->assertSessionHasNoErrors();
        $this->travelTo(now()->addDays(8)->startOfHour());
        $this->artisan('schedule:run')->assertSuccessful();
        $disk->assertMissing($stream->source);
        $disk->assertExists($clip->path());
    }
}
