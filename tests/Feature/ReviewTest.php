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

    public function test_stream_library_orders_broadcasts_and_limits_players(): void
    {
        $this->actingAs(User::factory()->create(['timezone' => 'Europe/Amsterdam']));
        $this->travelTo('2026-12-24 20:00 UTC');
        $create = fn ($name) => Stream::create(['source' => $name . '.mp4', 'name' => $name, 'length' => 20, 'limit' => 40, 'spacing' => 90, 'status' => 'complete']);
        $recent = $create('Recent broadcast');
        $recent->broadcast_at = now()->subHour();
        $recent->save();
        foreach (range(0, 39) as $i) {
            $recent->clips()->create(['start' => $i * 90, 'duration' => 20, 'signal' => 'Audio']);
        }
        $old = $create('Late import');
        $old->broadcast_at = now()->subDays(7);
        $old->save();
        $legacy = $create('Migrated stream');
        $clip = $legacy->clips()->create(['start' => 10, 'duration' => 20, 'signal' => 'Audio']);
        $clip->created_at = now()->subDays(3);
        $clip->save();

        $this->get('/streams')->assertOk()->assertSeeInOrder(['Recent broadcast', 'Migrated stream', 'Late import'])
            ->assertSee('24 Dec 2026 · 20:00')->assertSee('Estimated')->assertDontSee('<video', false)->assertSee('Review 40');
        $this->get('/streams?pending=1')->assertOk()->assertDontSee('Late import');
        $this->get("/streams/{$recent->id}")->assertOk()->assertViewHas('clips', fn ($clips) => $clips->count() === 12 && $clips->total() === 40);
        $this->get("/streams/{$recent->id}?page=4")->assertViewHas('clips', fn ($clips) => $clips->count() === 4);
        foreach (range(1, 98) as $i) {
            $create("Local $i");
        }
        $this->get('/streams')->assertOk()->assertViewHas('streams', fn ($streams) => $streams->count() === 10 && $streams->lastPage() === 11 && ! $streams->first()->relationLoaded('clips'));
        $this->get('/streams?page=11')->assertSee('Late import');
    }

    public function test_ai_first_uses_score_and_id_across_batches_and_keeps_unrated_clips(): void
    {
        $this->actingAs(User::factory()->create());
        $stream = Stream::create(['source' => 'test.mp4', 'name' => 'Demo', 'length' => 20, 'limit' => 40, 'spacing' => 90]);
        $ids = [];
        foreach ([null, 1, ...array_fill(0, 31, 4), 5] as $i => $score) {
            $ids[] = $stream->clips()->create(['signal' => 'Motion', 'start' => 20 * $i, 'duration' => 20, 'score' => $score, 'profile' => 'general'])->id;
        }
        $this->get('/')->assertViewHas('clips', fn ($clips) => $clips->first()->id === $ids[0]);
        $this->get('/?order=ai')->assertSee('1 / 34')->assertViewHas('clips', fn ($clips) => $clips->first()->id === $ids[33] && $clips->last()->id === $ids[30]);
        $this->patchJson("/clips/{$ids[30]}/decision", ['from' => 'pending', 'decision' => 'rejected'])->assertNoContent();
        $this->get("/?order=ai&score=4&after={$ids[30]}&stream={$stream->id}")
            ->assertViewHas('clips', fn ($clips) => $clips->pluck('id')->all() === [$ids[31], $ids[32], $ids[1], $ids[0]]);
    }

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
