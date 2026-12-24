<?php

namespace Tests\Feature;

use App\Jobs\ProcessStream;
use App\Models\Stream;
use App\Models\User;
use App\Services\TwitchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_continues_after_decisions_without_skipping_clips(): void
    {
        $this->actingAs(User::factory()->create());
        $stream = Stream::create(['source' => 'demo.mp4', 'name' => 'Session', 'length' => 20, 'limit' => 40, 'spacing' => 90]);
        foreach (range(1, 32) as $i) {
            $clips[$i] = $stream->clips()->create(['start' => $i * 90, 'duration' => 20, 'signal' => 'Audio rise']);
        }
        $url = '/?stream=' . $stream->id;
        $this->get($url)->assertSee('1 / 32')->assertSee('data-next="' . $clips[30]->id . '"', false)
            ->assertDontSee('data-id="' . $clips[31]->id . '"', false);
        $this->patchJson('/clips/' . $clips[1]->id . '/decision', ['from' => 'pending', 'decision' => 'rejected'])->assertNoContent();
        $this->get($url . '&after=' . $clips[30]->id)->assertSee('data-next=""', false)
            ->assertViewHas('clips', fn ($clips) => $clips->count() === 2);
        $this->get($url)->assertSee('1 / 31');
    }

    public function test_review_title_decisions_and_recovery(): void
    {
        $disk = Storage::fake('local');
        $stream = Stream::create(['source' => 'demo.mp4', 'name' => 'Session', 'length' => 20, 'limit' => 5, 'spacing' => 90]);
        $clip = $stream->clips()->create(['start' => 70, 'duration' => 20, 'signal' => 'Audio rise']);
        $disk->put($clip->path(), 'test');
        $url = "/clips/{$clip->id}";
        $this->get($url . '/download')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/')->assertSee('Session · 00:01:10');
        $this->patchJson($url . '/title', ['title' => 'My moment'])->assertNoContent();
        $this->get($url . '/download')->assertDownload();
        $approval = ['from' => 'pending', 'decision' => 'approved'];
        $this->patchJson($url . '/decision', $approval)->assertNoContent();
        $this->patchJson($url . '/decision', $approval)->assertConflict();
        $this->get('/')->assertDontSee('My moment');
        $this->get('/queue')->assertSee('My moment');
        $this->patchJson($url . '/decision', ['from' => 'approved', 'decision' => 'pending'])->assertNoContent();
        $this->patchJson($url . '/decision', ['from' => 'pending', 'decision' => 'rejected'])->assertNoContent();
        $this->get('/queue?rejected=1')->assertSee('My moment');
        $this->patch($url . '/decision', ['from' => 'rejected', 'decision' => 'pending'])->assertRedirect();
        $this->get('/')->assertSee('My moment');
    }

    public function test_twitch_skips_backlog_and_processing_vods_then_imports_once(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $this->actingAs($owner)->put('/settings/twitch', [
            'channel' => 'Streamer', 'clip_length' => 18, 'clip_limit' => 4, 'clip_spacing' => 60,
        ])->assertRedirect();
        $this->assertSame('streamer', $owner->fresh()->channel);
        $entries = [['id' => 'v12', 'thumbnail' => '/404_processing_320.png'], ['id' => 'v11']];
        Process::fake(fn () => Process::result(json_encode(['entries' => $entries])));
        $service = new TwitchService;
        $service->check($owner);
        Queue::assertNothingPushed();
        $this->assertSame(['11'], $owner->fresh()->seen_vods);
        Process::fake(fn () => Process::result('{"entries":[{"id":"v12","title":"New stream"},{"id":"v11"}]}'));
        $service->check($owner);
        $service->check($owner);
        Queue::assertPushed(ProcessStream::class, 1);
        $this->assertDatabaseHas('streams', ['name' => 'New stream', 'twitch_id' => '12', 'length' => 18, 'limit' => 4]);
    }
}
