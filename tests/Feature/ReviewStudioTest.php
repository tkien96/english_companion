<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReviewStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_uses_local_day_and_is_idempotent(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-03-01 18:00:00', 'UTC'));
        $knowledge = DB::table('knowledge')->where('term', 'work as')->value('id');
        $this->actingAs($user)->post('/knowledge/'.$knowledge.'/review')->assertRedirect();
        $item = DB::table('review_items')->first();
        $this->assertSame('2026-03-02', $item->due);
        $this->get('/review')->assertOk()->assertSee('work as');
        $request = ['rating' => 'again', 'event' => (string) Str::uuid()];
        $this->post('/review/'.$item->id.'/rate', $request)->assertRedirect();
        $this->post('/review/'.$item->id.'/rate', $request)->assertRedirect();
        $this->assertDatabaseCount('review_attempts', 1);
        $this->assertDatabaseHas('review_items', ['id' => $item->id, 'stage' => -1, 'due' => '2026-03-03']);
        $this->actingAs(User::factory()->create())->post('/review/'.$item->id.'/rate', $request)->assertNotFound();
    }

    public function test_editor_can_import_and_export_a_draft_without_assets(): void
    {
        $this->seed();
        $script = ['week_id' => 1, 'day' => 1, 'title' => 'Imported', 'objective' => 'Test import',
            'category' => 'it', 'segments' => [
                ['type' => 'sentence', 'language' => 'en-US', 'spoken' => 'Hello!'],
                ['type' => 'silence', 'language' => 'vi-VN', 'pause' => 6500],
            ]];
        $payload = ['script' => json_encode($script)];
        $this->actingAs(User::factory()->create())->postJson('/studio/import', $payload)->assertForbidden();
        $this->actingAs(User::factory()->create(['editor' => true]))->postJson('/studio/import', ['script' => '{'])->assertUnprocessable();
        $this->post('/studio/import', $payload)->assertSessionHasNoErrors();
        $id = DB::table('revisions')->whereNull('published_at')->value('id');
        $this->assertNotNull($id);
        $this->get('/studio/'.$id.'/export')->assertOk()->assertJsonPath('segments.1.pause', 6500)
            ->assertJsonMissingPath('segments.0.path');
        $this->post('/studio/'.$id.'/publish')->assertSessionHasErrors('audio');
    }
}
