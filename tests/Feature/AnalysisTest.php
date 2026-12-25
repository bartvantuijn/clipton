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

    public function test_backfill_only_scores_missing_clips_and_respects_the_new_limit(): void
    {
        $owner = $this->configure();
        $settings = $owner->only(['ai_model', 'ai_language', 'ai_profile']) + ['ai_enabled' => 1];
        $this->put('/settings/ai', $settings + ['ai_limit' => 41])->assertSessionHasErrors('ai_limit');
        $this->put('/settings/ai', $settings + ['ai_limit' => 40])->assertSessionHasNoErrors();
        $stream = $this->recording();
        $stream->ai_requests = 38;
        $stream->analysis = [['start' => 0], ['start' => 30], ['start' => 60]];
        $stream->update(['status' => 'complete']);
        Storage::fake('local')->put($stream->source, 'source');
        foreach ([0, 30, 60] as $start) {
            $stream->clips()->create(['start' => $start, 'duration' => 20, 'signal' => 'Audio', 'score' => $start === 0 ? 2 : null, 'title' => $start === 60 ? null : 'Manual']);
        }
        $this->mock(VideoProcessor::class)->shouldReceive('frames')->twice()->andReturn(['a', 'b', 'c']);
        Http::fakeSequence()->push($this->response(4))->push($this->response(5));
        $this->travel(1)->hours();
        $this->artisan('clipton:assess-missing', ['stream' => $stream->id])->assertSuccessful();
        $this->artisan('clipton:assess-missing', ['stream' => $stream->id])->assertSuccessful();
        $this->assertSame(40, $stream->refresh()->ai_requests);
        $this->assertSame(5, $stream->analysis[2]['score']);
        $clips = $stream->clips()->orderBy('start')->get();
        $this->assertSame([2, 4, 5], $clips->pluck('score')->all());
        $this->assertSame(['Manual', 'Manual', 'Redding op de doellijn'], $clips->pluck('title')->all());
        $this->assertTrue($clips->every(fn ($clip) => $clip->decision === 'pending' && $clip->created_at->eq($clip->updated_at)));
        Http::assertSentCount(2);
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
        $this->get("/streams/{$stream->id}")->assertSee('Bal gekeerd');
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
}
