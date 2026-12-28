<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CurriculumTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_slices_count_once_by_local_day_and_group(): void
    {
        $this->seed();
        $segment = $this->withAudio('Introducing Yourself and Your Job')->first();
        $user = User::factory()->create();
        $this->travelTo(CarbonImmutable::parse('2026-03-01 17:00:10', 'UTC'));
        $now = now()->getTimestampMs();
        $slice = fn (int $ended, int $duration, array $extra = []) => $extra + ['event' => (string) Str::uuid(),
            'segment_id' => $segment->id, 'ended_at' => $ended, 'duration' => $duration, 'from' => 0, 'to' => $duration];

        // Two overlapping slices cover 20 seconds, five of them after local midnight. The device clock is an hour fast.
        $slices = [$slice($now + 3600000 - 15000, 10000), $slice($now + 3600000 - 5000, 15000)];
        $payload = ['sent_at' => $now + 3600000, 'slices' => $slices];
        $this->actingAs($user)->postJson('/listening', $payload)->assertNoContent();
        $this->postJson('/listening', $payload)->assertNoContent();
        $this->assertDatabaseHas('listening_days', ['user_id' => $user->id, 'day' => '2026-03-01', 'played' => 15000]);
        $this->assertDatabaseHas('listening_days', ['user_id' => $user->id, 'day' => '2026-03-02', 'played' => 5000]);
        $this->assertDatabaseHas('listening_groups', ['user_id' => $user->id, 'day' => '2026-03-01', 'category' => 'it', 'played' => 15000]);

        // An online event whose reply was lost is resent through the ledger under the same ID.
        $token = $this->postJson('/playback')->json('token');
        $event = (string) Str::uuid();
        $this->postJson('/progress', ['token' => $token, 'sequence' => 1, 'event' => $event, 'segment_id' => $segment->id,
            'offset' => 3000, 'duration' => 3000, 'from' => 0, 'to' => 3000])->assertNoContent();
        $this->postJson('/listening', ['sent_at' => $now, 'slices' => [$slice($now, 3000, ['event' => $event])]])->assertNoContent();
        $this->assertSame(23000, (int) DB::table('listening_days')->sum('played'));
        $this->assertSame(23000, (int) DB::table('listening_groups')->sum('played'));
        $this->getJson('/progress')->assertJsonPath('offset', 3000);

        // Unknown segments and very old slices are accepted but never counted.
        $this->postJson('/listening', ['sent_at' => $now, 'slices' => [
            $slice($now, 1000, ['segment_id' => 999999]), $slice($now - 31 * 86400000, 1000),
        ]])->assertNoContent();
        $this->assertSame(23000, (int) DB::table('listening_days')->sum('played'));
        $this->postJson('/listening', ['sent_at' => $now, 'slices' => [$slice($now, 15001)]])->assertUnprocessable();

        DB::table('listening_days')->where('day', '2026-03-01')->increment('played', 60000);
        $this->get('/analytics')->assertOk()->assertSee('Theo nhóm nội dung')->assertSee('Chưa phân nhóm');
        $csv = $this->get('/analytics/export')->streamedContent();
        $this->assertStringContainsString("local_date,playback_ms,it_ms,office_ms,life_ms,conversation_ms,review_ms,recall_ms\n2026-03-01,75000,15000,0", $csv);
    }

    public function test_recap_plays_due_items_from_the_newest_revision_with_audio(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['work as', 'I work as + job title', 'work for'] as $term) {
            $this->post('/knowledge/'.DB::table('knowledge')->where('term', $term)->value('id').'/review')->assertRedirect();
        }
        $this->getJson('/manifest/recap')->assertUnprocessable();
        $this->get('/review')->assertOk()->assertSee('chưa có audio');

        $segments = $this->withAudio('Introducing Yourself and Your Job', newRevision: true);
        $revision = $segments->first()->revision_id;
        $this->getJson('/manifest/recap')->assertOk()->assertJsonCount(4, 'segments')
            ->assertJsonPath('segments.0.spoken', 'I work as a web developer.')->assertJsonPath('segments.0.revision', $revision)
            ->assertJsonPath('segments.1.type', 'explanation');
        $this->get('/review')->assertOk()->assertSee('data-play-recap', false);

        // A translation read aloud as its own segment joins the recap and is shown once in the transcript.
        $sentence = $segments->firstWhere('spoken', 'I work as a web developer.');
        DB::table('segments')->where('revision_id', $revision)->where('position', '>', $sentence->position)->increment('position', 100);
        DB::table('segments')->insert(['revision_id' => $revision, 'position' => $sentence->position + 1, 'type' => 'explanation',
            'language' => 'vi-VN', 'spoken' => 'Nghĩa là: '.$sentence->translation, 'path' => 'audio/fixture.mp3', 'duration' => 2000]);
        $this->getJson('/manifest/recap')->assertOk()->assertJsonCount(5, 'segments')
            ->assertJsonPath('segments.1.spoken', 'Nghĩa là: '.$sentence->translation);
        $lesson = DB::table('revisions')->where('id', $revision)->value('lesson_id');
        $this->assertSame(1, substr_count($this->get('/lessons/'.$lesson)->assertOk()->getContent(), $sentence->translation));
        $this->actingAs(User::factory()->create())->getJson('/manifest/recap')->assertUnprocessable();
    }

    public function test_editor_manages_weeks_vocabulary_and_lesson_details(): void
    {
        $this->seed();
        $learner = User::factory()->create();
        $editor = User::factory()->create(['editor' => true]);
        $this->actingAs($learner)->get('/studio/curriculum')->assertForbidden();
        $this->get('/studio/vocabulary')->assertForbidden();
        $knowledge = DB::table('knowledge')->where('term', 'work as')->first();
        $this->post('/studio/vocabulary/'.$knowledge->id.'/remove')->assertForbidden();
        $this->post('/knowledge/'.$knowledge->id.'/review')->assertRedirect();

        $this->actingAs($editor)->get('/studio/curriculum')->assertOk()->assertSee('Thêm tuần 13');
        $week = ['title' => 'Interviews', 'objective' => 'Phỏng vấn', 'days' => array_fill(1, 7, 'Luyện nghe')];
        $this->post('/studio/curriculum', $week)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('weeks', ['id' => 13, 'title' => 'Interviews']);
        $this->post('/studio/curriculum', ['id' => 13, 'title' => 'Job interviews'] + $week)->assertSessionHasNoErrors();
        $this->get('/roadmap')->assertOk()->assertSee('Lộ trình 13 tuần')->assertSee('Job interviews');
        $this->post('/studio/curriculum/12/delete')->assertSessionHasErrors('week');
        $this->post('/studio/curriculum/13/delete')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('roadmap_days', 84);

        $item = ['kind' => 'vocabulary', 'term' => 'stand-up', 'meaning' => 'Họp nhanh', 'example' => 'After the stand-up.',
            'segment_id' => $knowledge->segment_id];
        $this->post('/studio/vocabulary', ['term' => 'work as'] + $item)->assertSessionHasErrors('term');
        $this->post('/studio/vocabulary', $item)->assertSessionHasNoErrors();
        $added = DB::table('knowledge')->where('term', 'stand-up')->value('id');
        $this->post('/studio/vocabulary', ['id' => $added, 'meaning' => 'Buổi họp nhanh'] + $item)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('knowledge', ['id' => $added, 'meaning' => 'Buổi họp nhanh']);
        $this->get('/studio/vocabulary?edit='.$added)->assertOk()->assertSee('Sửa mục');
        $this->post('/studio/vocabulary/'.$added.'/remove')->assertRedirect();
        $this->assertDatabaseMissing('knowledge', ['id' => $added]);

        $this->post('/studio/vocabulary/'.$knowledge->id.'/remove')->assertRedirect();
        $this->actingAs($learner)->get('/review')->assertOk()->assertSee('0 mục đến hạn');
        $this->assertDatabaseCount('review_items', 1);
        $this->actingAs($editor)->post('/studio/vocabulary/'.$knowledge->id.'/restore')->assertRedirect();
        $this->actingAs($learner)->get('/review')->assertOk()->assertSee('1 mục đến hạn');

        $lesson = DB::table('lessons')->first();
        $details = ['week_id' => 2, 'day' => 3, 'title' => 'Renamed lesson', 'objective' => 'Mới', 'category' => 'life'];
        $this->post('/studio/lessons/'.$lesson->id, $details)->assertForbidden();
        $this->actingAs($editor)->post('/studio/lessons/'.$lesson->id, $details)->assertSessionHasNoErrors();
        $this->get('/studio')->assertOk()->assertSee('Renamed lesson');
        $this->seed();
        $this->assertDatabaseCount('lessons', 3);
        $this->assertDatabaseCount('knowledge', 6);
    }

    private function withAudio(string $title, bool $newRevision = false)
    {
        $revision = DB::table('revisions')->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')->where('title', $title)->first(['revisions.*']);
        $target = $revision->id;
        if ($newRevision) {
            $target = DB::table('revisions')->insertGetId(['lesson_id' => $revision->lesson_id, 'published_at' => now()]);
            foreach (DB::table('segments')->where('revision_id', $revision->id)->get() as $segment) {
                DB::table('segments')->insert(['revision_id' => $target] + array_diff_key((array) $segment, ['id' => 0]));
            }
        }
        DB::table('segments')->where('revision_id', $target)->update(['path' => 'audio/fixture.mp3', 'duration' => 60000]);

        return DB::table('segments')->where('revision_id', $target)->orderBy('position')->get();
    }
}
