<?php

namespace Tests\Feature;

use App\Console\Commands\ImportPublications;
use App\Jobs\ProcessStream;
use App\Models\Publication;
use App\Models\Stream;
use App\Models\User;
use App\Services\HighlightDetector;
use App\Services\MediaRetention;
use App\Services\PublishingService;
use App\Services\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_deduplicates_views_and_protects_both_sources(): void
    {
        $this->actingAs(User::factory()->create([
            'youtube' => ['upload_access' => true, 'access_token' => 'fake', 'expires' => time() + 3600],
            'channel_stats' => ['id' => 'channel', 'title' => 'Stream', 'statistics' => []],
        ]));
        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['id' => 'channel', 'snippet' => ['title' => 'Stream']]]]),
            'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [[
                'id' => 'abcdefghijk',
                'snippet' => ['channelId' => 'channel', 'publishedAt' => '2025-01-01T04:05:06Z', 'title' => 'Close finish'],
                'status' => ['privacyStatus' => 'public'],
                'statistics' => ['viewCount' => '112'],
            ]]]),
        ]);
        $import = app(ImportPublications::class);
        $register = ['/folder/twitch-12.mp4:6.5' => 'abcdefghijk', '/folder/twitch-13.mp4:15.0' => 'abcdefghijk'];
        $rows = $import->prepare($register, app(YouTubeService::class));
        $this->assertCount(1, $rows);
        $this->assertDatabaseCount('publications', 0);
        Publication::create($rows[0]);
        $this->assertSame([], $import->prepare($register, app(YouTubeService::class)));
        $this->assertSame([6.5], Publication::historicalStarts('twitch-12'));
        $this->assertDatabaseCount('clips', 0);
        $this->get('/statistics')->assertOk()->assertSee('112 views');
        $this->get('/published')->assertOk()->assertSee('VOD 13 at 15.0s');
        $stream = Stream::create(['source' => 'vod.mp4', 'twitch_id' => '13', 'name' => 'Test', 'length' => 20, 'limit' => 2, 'spacing' => 30]);
        $clip = $stream->clips()->create(['start' => 15, 'duration' => 20, 'signal' => 'Audio']);
        $clip->decision = 'approved';
        $clip->save();
        $this->assertFalse(app(PublishingService::class)->reserve($clip->id));
    }

    public function test_archive_selection_and_generation_leave_decisions_intact(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create(['channel' => 'streamer', 'archives' => ['123' => 'Last broadcast']])->refresh());
        $this->get('/streams')->assertSee('Last broadcast');
        $this->post('/archives/456')->assertNotFound();
        $this->post('/archives/123')->assertRedirect('/streams');
        $this->post('/archives/123')->assertConflict();
        $stream = Stream::sole();
        $stream->analysis = [['start' => 10]];
        $stream->update(['status' => 'complete']);
        $clip = $stream->clips()->create(['start' => 10, 'duration' => 20, 'signal' => 'Audio']);
        $clip->decision = 'rejected';
        $clip->save();
        $input = ['length' => 10, 'limit' => 2, 'spacing' => 30];
        $this->post("/streams/{$stream->id}/generate", $input)->assertRedirect('/streams');
        $this->post("/streams/{$stream->id}/generate", $input)->assertConflict();
        $this->assertNull($stream->refresh()->analysis);
        $this->assertSame('rejected', $clip->refresh()->decision);
        Queue::assertPushed(ProcessStream::class, 2);
        $motion = array_fill(0, 100, 0);
        $motion[20] = $motion[60] = 15;
        $result = app(HighlightDetector::class)->select([], $motion, 100, 10, 2, 30, [$clip->toArray()]);
        $this->assertSame([55], array_column($result, 'start'));
    }

    public function test_retention_is_opt_in_and_never_removes_approved_files(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $stream = Stream::create(['source' => 'test.mp4', 'name' => 'Test', 'length' => 20, 'limit' => 2, 'spacing' => 30, 'status' => 'complete']);
        $disk->put('test.mp4', 'source');
        foreach (['pending', 'rejected', 'uploaded', 'approved'] as $i => $decision) {
            $clip = $stream->clips()->create(['start' => $i * 20, 'duration' => 20, 'signal' => 'Audio']);
            $clip->decision = $decision;
            $clip->save();
            $disk->put($clip->path(), 'clip');
            $disk->put($clip->thumbnailPath(), 'preview');
            if ($decision === 'rejected') {
                $rejected = $clip;
            }
        }
        $this->travel(32)->days();
        app(MediaRetention::class)->clean();
        $this->assertCount(9, $disk->allFiles());
        $this->put('/settings/storage', ['retention' => ['source' => 0, 'pending' => 90, 'rejected' => 7, 'uploaded' => 30]])->assertSessionHasNoErrors();
        app(MediaRetention::class)->clean();
        $this->assertCount(5, $disk->allFiles());
        $disk->assertExists($clip->thumbnailPath());
        $disk->assertMissing($rejected->thumbnailPath());
        $this->get("/clips/{$rejected->id}/thumbnail")->assertNotFound();
        $this->get('/queue')->assertSee("/clips/{$clip->id}/thumbnail");
        $disk->assertExists(['test.mp4', $clip->path()]);
        $this->get('/queue?rejected=1')->assertDontSee('<video', false);
        $this->assertDatabaseCount('clips', 4);
    }
}
