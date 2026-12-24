<?php

namespace Tests\Feature;

use App\Jobs\ProcessStream;
use App\Models\Stream;
use App\Models\User;
use App\Services\HighlightAnalysis;
use App\Services\VideoProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnalysisTest extends TestCase
{
    use RefreshDatabase;

    private function configure(string $profile = 'auto'): User
    {
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $this->actingAs($owner)->put('/settings/ai', [
            'openai_key' => 'example-secret',
            'ai_enabled' => 1,
            'ai_language' => 'Dutch',
            'ai_model' => 'gpt-4o-mini',
            'ai_limit' => 2,
            'ai_profile' => $profile,
        ])->assertSessionHasNoErrors();

        return $owner->refresh();
    }

    private function recording(): Stream
    {
        return Stream::create(['source' => 'recording.mp4', 'name' => 'Test', 'length' => 20, 'limit' => 1, 'spacing' => 30])->refresh();
    }

    private function response(int $score): array
    {
        return ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [[
            'type' => 'output_text',
            'text' => json_encode(['title' => 'Redding op de doellijn', 'score' => $score, 'reason' => 'Bal gekeerd', 'profile' => 'rocket_league']),
        ]]]]];
    }

    public function test_private_key_can_be_removed_and_is_never_displayed(): void
    {
        $owner = $this->configure();
        $this->assertNotSame('example-secret', $owner->getRawOriginal('openai_key'));
        $this->assertArrayNotHasKey('openai_key', $owner->toArray());
        $this->get('/settings')->assertOk()->assertDontSee('example-secret');
        $this->put('/settings/ai', ['remove' => 1]);
        $this->assertNull($owner->refresh()->openai_key);
        $this->assertFalse($owner->ai_enabled);
    }

    public function test_visual_ranking_is_bounded_and_cached_across_retries(): void
    {
        $this->configure('rocket_league');
        $stream = $this->recording();
        $this->mock(VideoProcessor::class)->shouldReceive('frames')->twice()->andReturn(['a', 'b', 'c']);
        Http::fakeSequence()->push($this->response(1))->push($this->response(5));
        $service = app(HighlightAnalysis::class);
        $selected = $service->rank($stream, 'private', [['start' => 0], ['start' => 30], ['start' => 60]]);
        $this->assertSame(30, $selected[0]['start']);
        $this->assertSame('Redding op de doellijn', $selected[0]['title']);
        $this->assertSame(2, $stream->refresh()->ai_requests);
        $this->assertEquals($selected, $service->rank($stream, 'private', []));
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses'
            && $request['store'] === false && count($request['input'][0]['content']) === 4
            && str_contains($request['input'][0]['content'][0]['text'], 'Dutch')
            && $request['text']['format']['schema']['properties']['profile']['enum'] === ['rocket_league']);
    }

    public function test_processing_saves_the_assessment_and_preserves_a_manual_edit(): void
    {
        $this->configure();
        $stream = $this->recording();
        Storage::fake('local');
        Http::fakeSequence()->push($this->response(5));
        $video = $this->mock(VideoProcessor::class);
        $video->shouldReceive('inspect')->andReturn([60, false]);
        $motion = array_fill(0, 60, 0);
        $motion[30] = 50;
        $video->shouldReceive('samples')->andReturn($motion);
        $video->shouldReceive('frames')->once()->andReturn(['a', 'b', 'c']);
        $video->shouldReceive('render')->once();
        ProcessStream::dispatchSync($stream->id);
        $clip = $stream->clips()->sole();
        $this->assertSame(5, $clip->score);
        $this->get('/')->assertSee('Redding op de doellijn')->assertSee('AI 5/5');
        $this->get('/streams')->assertSee('Bal gekeerd');
        $this->patchJson("/clips/{$clip->id}/title", ['title' => 'Manual title'])->assertNoContent();
        $stream->update(['status' => 'queued']);
        ProcessStream::dispatchSync($stream->id);
        $this->assertSame('Manual title', $clip->refresh()->title);
        Http::assertSentCount(1);
    }

    public function test_provider_failure_preserves_local_candidates(): void
    {
        $this->configure();
        $stream = $this->recording();
        $this->mock(VideoProcessor::class)->shouldReceive('frames')->once()->andReturn(['a', 'b', 'c']);
        Http::fake(['*' => Http::response([], 429)]);
        $result = app(HighlightAnalysis::class)->rank($stream, 'private', [['start' => 12], ['start' => 50]]);
        $this->assertSame([['start' => 12]], $result);
        $this->assertTrue((bool) $stream->refresh()->ai_failed);
        Http::assertSentCount(1);
    }

    public function test_twitch_identity_is_verified_once_and_token_is_revoked(): void
    {
        $user = User::factory()->create();
        Http::fake([
            'id.twitch.tv/oauth2/token' => Http::response(['access_token' => 'temporary']),
            'id.twitch.tv/oauth2/validate' => Http::response(['client_id' => 'client', 'login' => 'streamer']),
            'id.twitch.tv/oauth2/revoke' => Http::response(),
        ]);
        $this->actingAs($user)->post('/twitch/connect', ['client_id' => 'client', 'client_secret' => 'secret'])->assertRedirect();
        $url = '/twitch/callback?code=example&state=' . session('twitch_verification.state');
        $this->get($url)->assertRedirect('/settings')->assertSessionHasNoErrors();
        $this->assertSame('streamer', $user->refresh()->verified_channel);
        $this->get($url)->assertSessionHasErrors('twitch');
        Http::assertSentCount(3);
    }
}
