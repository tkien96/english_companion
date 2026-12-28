<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_mp3_and_isolated_learner_state(): void
    {
        Storage::fake('local');
        $this->seed();
        $editor = User::factory()->create(['editor' => true]);
        $other = User::factory()->create();
        $this->get('/')->assertRedirect('/login');
        $this->actingAs($editor)->get('/')->assertOk()->assertSee('120');
        $this->get('/lessons')->assertOk()->assertSee('Introducing Yourself and Your Job');
        $this->get('/roadmap')->assertOk()->assertSee('Real-world simulations');
        $this->get('/settings')->assertOk();
        $this->post('/studio', [
            'week_id' => 1, 'day' => 1, 'title' => 'Audio fixture', 'objective' => 'Kiểm thử', 'category' => 'it',
        ])->assertRedirect();
        $revision = DB::table('revisions')->whereNull('published_at')->first();
        $this->post('/studio/'.$revision->id.'/publish')->assertSessionHasErrors('audio');
        $this->post('/studio/'.$revision->id.'/segments', [
            'position' => 1, 'type' => 'sentence', 'language' => 'en-US', 'spoken' => 'Audio fixture',
            'audio' => new UploadedFile(base_path('tests/fixtures/silence.mp3'), 'silence.mp3', 'audio/mpeg', null, true),
        ])->assertSessionHasNoErrors();
        $segment = DB::table('segments')->where('revision_id', $revision->id)->first();
        $this->assertNotNull($segment);
        $this->get('/audio/'.$segment->id)->assertNotFound();
        $this->get('/studio/preview/'.$segment->id)->assertOk();
        $this->actingAs(User::factory()->create())->get('/studio/preview/'.$segment->id)->assertForbidden();
        $this->actingAs($editor);
        $this->post('/studio/'.$revision->id.'/publish')->assertSessionHasNoErrors();
        $this->post('/studio/'.$revision->id.'/segments', [
            'position' => 1, 'type' => 'sentence', 'language' => 'en-US', 'spoken' => 'New audio',
        ])->assertConflict();
        $this->get('/manifest/'.$revision->lesson_id)->assertOk()->assertJsonPath('segments.0.id', $segment->id);
        $this->withHeader('Range', 'bytes=0-127')->get('/audio/'.$segment->id)
            ->assertStatus(206)->assertHeader('content-type', 'audio/mpeg');
        $this->get('/studio')->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-03-01 17:00:01', 'UTC'));
        $token = $this->postJson('/playback')->json('token');
        $event = ['token' => $token, 'sequence' => 1, 'segment_id' => $segment->id, 'offset' => 5000,
            'duration' => 2000, 'from' => 1000, 'to' => 5000];
        $this->postJson('/progress', $event)->assertNoContent();
        $this->postJson('/progress', $event)->assertNoContent();
        $this->assertSame(2000, (int) DB::table('listening_days')->sum('played'));
        $this->assertDatabaseHas('listening_days', ['user_id' => $editor->id, 'day' => '2026-03-01', 'played' => 1000]);
        $this->assertDatabaseHas('listening_days', ['user_id' => $editor->id, 'day' => '2026-03-02', 'played' => 1000]);
        $this->post('/plan')->assertRedirect();
        $this->post('/plan')->assertRedirect();
        $this->assertDatabaseCount('daily_plans', 1);
        $this->assertSame(2000, (int) DB::table('listening_days')->sum('played'));
        $this->get('/analytics')->assertOk();
        $this->get('/analytics/export')->assertOk()->assertDownload('listening-history.csv');
        $this->putJson('/queue', ['lessons' => [$revision->lesson_id]])->assertOk()
            ->assertJsonPath('0.duration', $segment->duration);
        $this->postJson('/progress', array_replace($event, [
            'sequence' => 2, 'offset' => 1000, 'duration' => 0,
        ]))->assertNoContent();
        $this->getJson('/progress')->assertJsonPath('offset', 1000);
        $this->assertSame([[1000, 5000]], json_decode(DB::table('coverage')->value('ranges'), true));
        $this->postJson('/playback')->assertOk();
        $this->postJson('/progress', array_replace($event, ['sequence' => 3]))->assertConflict();
        $this->actingAs($other)->get('/studio')->assertForbidden();
        $this->getJson('/queue')->assertExactJson([]);
        $this->getJson('/progress')->assertContent('{}');
        $this->postJson('/progress', $event)->assertConflict();
    }
}
