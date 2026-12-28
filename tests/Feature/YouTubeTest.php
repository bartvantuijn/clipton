<?php

namespace Tests\Feature;

use App\Jobs\UploadClip;
use App\Models\Clip;
use App\Models\Publication;
use App\Models\Stream;
use App\Models\User;
use App\Services\PublishingService;
use App\Services\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class YouTubeTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        Queue::fake();
        Storage::fake('local');
        Http::preventStrayRequests();
        $owner = User::factory()->create([
            'timezone' => 'Europe/Amsterdam',
            'youtube' => ['upload_access' => true, 'access_token' => 'access', 'expires' => time() + 3600, 'refresh_token' => 'refresh', 'client_id' => 'client', 'client_secret' => 'secret'],
            'channel_stats' => ['id' => 'channel', 'title' => 'Test channel', 'statistics' => []],
            'auto_publish' => true,
        ]);
        $this->actingAs($owner);

        return $owner->refresh();
    }

    private function clip(int $start = 0): Clip
    {
        $stream = Stream::firstOrCreate(['source' => 'test.mp4'], ['name' => 'Broadcast', 'duration' => 60, 'limit' => 2, 'length' => 20, 'spacing' => 30, 'status' => 'complete']);
        $clip = $stream->clips()->create(['title' => 'Final save', 'start' => $start, 'duration' => 20, 'signal' => 'Audio']);
        $clip->decision = 'approved';
        $clip->save();
        Storage::disk('local')->put($clip->path(), 'test-data');

        return $clip;
    }

    public function test_saved_client_can_start_read_only_oauth_without_exposing_the_secret(): void
    {
        $this->owner();
        config(['services.youtube.uploads' => false]);
        Storage::disk('local')->put('google-client.enc', encrypt(['client_id' => 'saved-client', 'client_secret' => 'never-display']));
        $this->get('/settings')->assertOk()->assertSee('Connect with saved Google client')->assertDontSee('never-display');
        $response = $this->post('/youtube/connect', ['saved_client' => 1]);
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);
        $this->assertSame('saved-client', $params['client_id']);
        $this->assertSame('https://www.googleapis.com/auth/youtube.readonly', $params['scope']);
        $this->assertStringNotContainsString('never-display', $response->headers->get('Location'));
    }

    public function test_read_only_server_blocks_every_upload_path(): void
    {
        $owner = $this->owner();
        $clip = $this->clip();
        $publisher = app(PublishingService::class);
        $publisher->reserve($clip->id);
        $publication = Publication::sole();
        config(['services.youtube.uploads' => false]);
        $this->travelTo('2026-12-24 11:00:00 UTC');
        $second = $this->clip(30);
        $publisher->schedule();
        $this->assertFalse($publisher->reserve($second->id));
        $this->post("/clips/{$second->id}/upload")->assertForbidden();
        $this->put('/settings/youtube', ['auto_publish' => 1, 'upload_times' => '12:00', 'visibility' => 'public', 'made_for_kids' => 0])->assertForbidden();
        (new UploadClip($publication->id))->handle(app(YouTubeService::class));
        $this->post("/publications/{$publication->id}/retry")->assertForbidden();
        $this->get('/settings')->assertSee('Read-only mode');
        $this->get('/queue')->assertDontSee('Upload now');
        $auth = $this->post('/youtube/connect', ['client_id' => 'client', 'client_secret' => 'secret']);
        $this->assertStringNotContainsString('youtube.upload', $auth->headers->get('Location'));
        Http::assertNothingSent();
        $this->expectException(\RuntimeException::class);
        app(YouTubeService::class)->upload($owner, $publication);
    }

    public function test_an_old_read_only_connection_requires_reauthorization(): void
    {
        $owner = $this->owner();
        $owner->youtube = ['access_token' => 'read-only'];
        $owner->save();
        $clip = $this->clip();
        $this->assertFalse(app(PublishingService::class)->reserve($clip->id));
        $this->get('/settings')->assertSee('Reconnect Google to grant upload access');
        Queue::assertNothingPushed();
    }

    public function test_an_uncertain_or_uploaded_cut_blocks_overlapping_approvals(): void
    {
        $this->owner();
        $earlier = $this->clip();
        $later = $this->clip(13);
        foreach (['held', 'uploaded'] as $decision) {
            $earlier->decision = $decision;
            $earlier->save();
            $this->assertFalse(app(PublishingService::class)->reserve($later->id));
        }
        $later->decision = 'pending';
        $later->alternate = true;
        $later->save();
        Storage::disk('local')->put($later->alternatePath(), 'original');
        $this->get('/?stream=' . $later->stream_id)->assertSee('Shorts cut');
        $this->get('/clips/' . $later->id . '?original=1')->assertOk();
        $this->patchJson('/clips/' . $later->id . '/decision', ['from' => 'pending', 'decision' => 'approved'])->assertConflict();
        Queue::assertNothingPushed();
    }

    public function test_review_coverage_follows_approval_and_undo(): void
    {
        $this->get('/coverage')->assertRedirect('/login');
        $this->owner();
        $this->travelTo('2026-12-24 10:00:00 UTC');
        $clip = $this->clip();
        $this->get('/')->assertSee('1 scheduled · through Thu 24 Dec, 12:00');
        $this->get('/coverage')->assertSee('1 scheduled · through Thu 24 Dec, 12:00');
        $this->patchJson("/clips/{$clip->id}/decision", ['from' => 'approved', 'decision' => 'pending'])->assertNoContent();
        $this->get('/coverage')->assertSee('No uploads scheduled');
        $this->assertDatabaseCount('publications', 0);
    }

    public function test_queue_forecast_includes_later_pages_and_skips_used_slots(): void
    {
        $owner = $this->owner();
        $owner->upload_times = '10:00,14:00,18:00,22:00';
        $owner->save();
        $this->travelTo('2026-12-24 21:04:00 UTC');
        foreach (range(0, 13) as $i) {
            $this->clip($i * 30);
        }
        $this->get('/queue')->assertOk()->assertSee('Thursday, 24 Dec · 22:00')->assertSee('14 clips scheduled through Monday, 28 Dec 2026 · 10:00');
        $this->assertDatabaseCount('publications', 0);
        app(PublishingService::class)->schedule();
        $this->get('/queue')->assertDontSee('Thursday, 24 Dec · 22:00')->assertSee('Friday, 25 Dec · 10:00');
        $this->get('/queue?page=2')->assertSee('Monday, 28 Dec · 10:00');
        $owner->auto_publish = false;
        $owner->save();
        $this->get('/queue')->assertSee('Automatic uploads off')->assertDontSee('Estimated upload');
    }

    public function test_schedule_uses_local_slots_and_claims_only_one_approved_clip(): void
    {
        $this->owner();
        $first = $this->clip();
        $this->clip(30);
        $publisher = app(PublishingService::class);
        $this->travelTo('2026-12-24 11:14:00 UTC');
        $publisher->schedule();
        $publisher->schedule();
        $this->assertSame('2026-12-24 12:00', Publication::sole()->slot);
        $this->assertFalse($publisher->reserve($first->id));
        $this->travelTo('2026-12-24 17:15:00 UTC');
        $publisher->schedule();
        Queue::assertPushed(UploadClip::class, 1);
        $this->assertDatabaseCount('publications', 1);
    }

    public function test_repeated_fall_hour_and_midnight_are_deduplicated(): void
    {
        $owner = $this->owner();
        $owner->upload_times = '02:30,23:55';
        $owner->save();
        $this->clip();
        $this->clip(30);
        $publisher = app(PublishingService::class);
        $this->travelTo('2026-10-25 00:31:00 UTC');
        $publisher->schedule();
        $this->travelTo('2026-10-25 01:31:00 UTC');
        $publisher->schedule();
        $this->assertDatabaseCount('publications', 1);
        $this->travelTo('2026-10-25 23:02:00 UTC');
        $publisher->schedule();
        $this->assertDatabaseHas('publications', ['slot' => '2026-10-25 23:55']);
        Queue::assertPushed(UploadClip::class, 2);
    }

    public function test_manual_upload_grants_no_approval_and_history_survives_deletion(): void
    {
        $owner = $this->owner();
        $clip = $this->clip();
        $clip->decision = 'pending';
        $clip->save();
        $this->post("/clips/{$clip->id}/upload")->assertSessionHasErrors('upload');
        $clip->decision = 'approved';
        $clip->save();
        $this->post("/clips/{$clip->id}/upload")->assertRedirect('/published');
        $this->delete("/streams/{$clip->stream_id}")->assertConflict();
        Http::fake([
            'www.googleapis.com/upload/*' => Http::response([], 200, ['Location' => 'https://www.googleapis.com/session']),
            'www.googleapis.com/session' => Http::response(['id' => 'abcdefghijk'], 201),
        ]);
        $job = new UploadClip(Publication::sole()->id);
        $job->handle(app(YouTubeService::class));
        $job->handle(app(YouTubeService::class));
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['status']['privacyStatus'] === 'private');
        $this->assertSame('uploaded', Publication::sole()->state);
        $this->get('/published')->assertOk()->assertSee('abcdefghijk');
        $this->delete("/streams/{$clip->stream_id}")->assertRedirect();
        $this->assertNull(Publication::sole()->clip_id);
        $this->assertFalse(app(PublishingService::class)->reserve($this->clip()->id));
        $this->assertStringNotContainsString('secret', $owner->getRawOriginal('youtube'));
    }

    public function test_interrupted_upload_is_checked_without_resending_media(): void
    {
        $this->owner();
        $clip = $this->clip();
        app(PublishingService::class)->reserve($clip->id);
        Http::fakeSequence()->push([], 200, ['Location' => 'https://www.googleapis.com/session'])->push([], 503)->push(['id' => 'abcdefghijk']);
        $id = Publication::sole()->id;
        (new UploadClip($id))->handle(app(YouTubeService::class));
        $this->assertSame('inspect', Publication::sole()->state);
        $this->post("/publications/{$id}/retry")->assertSessionHasErrors('confirmed');
        $this->post("/publications/{$id}/inspect")->assertRedirect();
        Http::assertSent(fn ($request) => $request->hasHeader('Content-Range', 'bytes */9'));
        $this->assertSame('uploaded', Publication::sole()->state);
    }

    public function test_expired_slot_requires_a_confirmed_manual_retry(): void
    {
        $this->owner();
        $this->clip();
        $this->travelTo('2026-07-14 10:14:00 UTC');
        app(PublishingService::class)->schedule();
        $this->travel(2)->minutes();
        $id = Publication::sole()->id;
        (new UploadClip($id))->handle(app(YouTubeService::class));
        $this->assertSame('inspect', Publication::sole()->state);
        $this->post("/publications/{$id}/retry", ['confirmed' => '1', 'title' => 'Updated title'])->assertRedirect();
        $this->assertNull(Publication::sole()->deadline);
        $this->assertSame('queued', Publication::sole()->state);
        $this->assertSame('Updated title', Publication::sole()->title);
        Queue::assertPushed(UploadClip::class, 2);
    }

    public function test_token_refresh_and_statistics(): void
    {
        $owner = $this->owner();
        $owner->youtube = [...$owner->youtube, 'expires' => 0];
        $owner->save();
        app(PublishingService::class)->reserve($this->clip()->id);
        Publication::sole()->complete('abcdefghijk');
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'new', 'expires_in' => 3600]),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['id' => 'channel', 'snippet' => ['title' => 'Gaming'], 'statistics' => ['subscriberCount' => '15']]]]),
            'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [['id' => 'abcdefghijk', 'statistics' => ['viewCount' => '701', 'likeCount' => '14'], 'status' => ['privacyStatus' => 'private']]]]),
        ]);
        $this->post('/youtube/sync')->assertRedirect();
        $this->assertSame('new', $owner->refresh()->youtube['access_token']);
        $this->get('/statistics')->assertSee('701 views')->assertSee('14 likes')->assertSee('Gaming');
    }

    public function test_oauth_state_is_single_use_and_reconnect_stops_scheduling(): void
    {
        $owner = $this->owner();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'refresh', 'expires_in' => 3600, 'scope' => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly']),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['id' => 'other', 'snippet' => ['title' => 'Other channel']]]]),
        ]);
        $response = $this->post('/youtube/connect', ['client_id' => 'client', 'client_secret' => 'secret']);
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);
        $url = '/youtube/callback?code=example&state=' . $params['state'];
        $this->get($url)->assertSessionHasNoErrors();
        $this->assertFalse($owner->refresh()->auto_publish);
        $this->get('/settings')->assertSee('Other channel')->assertDontSee('fresh');
        $this->get($url)->assertSessionHasErrors('youtube');
    }
}
