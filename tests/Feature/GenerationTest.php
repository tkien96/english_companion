<?php

namespace Tests\Feature;

use App\Contracts\SpeechGenerationProvider;
use App\Contracts\TextGenerationProvider;
use App\Jobs\GenerateLessonMaterial;
use App\Models\User;
use App\Services\Mp3Assets;
use App\Services\ScriptDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class GenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_generation_steps_use_adapters_and_draft_approval(): void
    {
        $this->seed();
        Queue::fake();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['editor' => true]));
        $spec = ['week_id' => 1, 'day' => 1, 'objective' => 'Fixture objective',
            'topic' => 'Fixture topic', 'category' => 'it', 'level' => 'beginner'];
        $this->post('/studio/generate/text', $spec)->assertServiceUnavailable();
        $this->app->instance(TextGenerationProvider::class, new class implements TextGenerationProvider
        {
            public function generate(array $specification, string $idempotencyKey): array
            {
                return [
                    'title' => 'Fixture draft', 'objective' => $specification['objective'],
                    'segments' => [['type' => 'sentence', 'language' => 'en-US', 'spoken' => 'Hello']],
                ];
            }
        });
        $this->post('/studio/generate/text', $spec)->assertRedirect();
        $this->post('/studio/generate/text', $spec)->assertRedirect();
        $this->assertDatabaseCount('generation_requests', 1);
        $text = new GenerateLessonMaterial(DB::table('generation_requests')->value('id'));
        $text->handle(app(ScriptDrafts::class), app(Mp3Assets::class));
        $text->handle(app(ScriptDrafts::class), app(Mp3Assets::class));
        $this->assertDatabaseCount('lessons', 4);
        $draft = DB::table('revisions')->whereNull('published_at')->first();
        $segment = DB::table('segments')->where('revision_id', $draft->id)->first();
        $adapter = new class implements SpeechGenerationProvider
        {
            public int $calls = 0;

            public function synthesize(string $text, string $language, string $voice, string $destination, string $idempotencyKey): void
            {
                if (++$this->calls === 1) {
                    throw new RuntimeException('fake transient failure');
                }
                copy(base_path('tests/fixtures/silence.mp3'), $destination);
            }
        };
        $this->app->instance(SpeechGenerationProvider::class, $adapter);
        $endpoint = '/studio/generate/speech/'.$segment->id;
        $this->postJson($endpoint, ['voice' => 'test'])->assertUnprocessable();
        $this->post('/studio/'.$draft->id.'/approve')->assertRedirect();
        $this->post($endpoint, ['voice' => 'test'])->assertRedirect();
        $id = DB::table('generation_requests')->where('kind', 'speech')->value('id');
        $job = new GenerateLessonMaterial($id);
        try {
            $job->handle(app(ScriptDrafts::class), app(Mp3Assets::class));
            $this->fail('Expected a transient provider exception.');
        } catch (RuntimeException $error) {
            $this->assertSame('Generation request '.$id.' failed.', $error->getMessage());
        }
        $job->handle(app(ScriptDrafts::class), app(Mp3Assets::class));
        $job->handle(app(ScriptDrafts::class), app(Mp3Assets::class));
        $this->assertSame(2, $adapter->calls);
        $this->assertDatabaseHas('generation_requests', ['id' => $id, 'status' => 'succeeded']);
        $path = DB::table('segments')->where('id', $segment->id)->value('path');
        Storage::disk('local')->assertExists($path);
        $this->get('/audio/'.$segment->id)->assertNotFound();
        $this->post('/studio/'.$draft->id.'/publish')->assertSessionHasNoErrors();
        $this->get('/audio/'.$segment->id)->assertOk();
    }
}
