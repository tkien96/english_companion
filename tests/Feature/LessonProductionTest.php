<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LessonProduction;
use App\Services\LocalSpeech;
use App\Services\Mp3Assets;
use App\Services\RoadmapScripts;
use App\Services\ScriptDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class LessonProductionTest extends TestCase
{
    use RefreshDatabase;

    private object $speech;

    private LessonProduction $production;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->speech = new class extends LocalSpeech
        {
            public ?int $failAfter = null;

            public int $spoken = 0;

            public function ready(): bool
            {
                return true;
            }

            public function speak(array $lines, callable $done): void
            {
                foreach ($lines as $line) {
                    if ($this->failAfter !== null && $this->failAfter-- === 0) {
                        $this->failAfter = null;
                        throw new RuntimeException('fake speech failure');
                    }
                    $this->spoken++;
                    $done($line['id'], base_path('tests/fixtures/silence.mp3'));
                }
            }
        };
        $this->production = new class(app(RoadmapScripts::class), app(ScriptDrafts::class), $this->speech, app(Mp3Assets::class)) extends LessonProduction
        {
            public int $launched = 0;

            protected function launch(): void
            {
                $this->launched++;
            }
        };
        $this->app->instance(LocalSpeech::class, $this->speech);
        $this->app->instance(LessonProduction::class, $this->production);
    }

    public function test_every_roadmap_day_has_a_valid_script(): void
    {
        $drafts = app(ScriptDrafts::class);
        $days = DB::table('roadmap_days')->get();
        $this->assertCount(84, $days);
        foreach ($days as $day) {
            $script = app(RoadmapScripts::class)->build(DB::table('weeks')->find($day->week_id), $day->number, $day->description);
            $segments = DB::table('segments')->where('revision_id', $drafts->create($script))->orderBy('position')->get();
            $this->assertGreaterThan(8, $segments->count());
            foreach ($segments as $at => $segment) {
                $label = "week {$day->week_id} day {$day->number}: {$segment->spoken}";
                // Translations are read aloud right after the English line.
                if ($segment->translation) {
                    $this->assertMatchesRegularExpression('/^(Nghĩa là|Nội dung hội thoại): '.preg_quote($segment->translation, '/').'$/u', $segments[$at + 1]->spoken, $label);
                }
                $vietnamese = (bool) preg_match('/[à-ỹđ]/u', mb_strtolower(str_replace('Kiên', '', $segment->spoken)));
                if ($segment->type !== 'silence') {
                    $this->assertSame($segment->language === 'vi-VN', $vietnamese, $label);
                }
            }
        }
    }

    public function test_editor_creates_a_week_with_one_request_and_publishes_a_day(): void
    {
        $this->actingAs(User::factory()->create(['editor' => true]));
        $this->get('/roadmap')->assertOk()->assertSee('Tạo kịch bản và MP3 cho 6 ngày còn trống')->assertDontSee('data-producing', false);
        $this->post('/roadmap/1/lessons')->assertRedirect('/roadmap');
        $this->post('/roadmap/1/lessons')->assertRedirect('/roadmap');
        // Day 1 already has the sample lessons.
        $this->assertSame(6, DB::table('generation_requests')->where('status', 'queued')->count());
        $this->assertSame(1, $this->production->launched);
        $this->get('/roadmap')->assertSee('data-producing', false);

        $this->production->work();
        $this->assertSame(6, DB::table('generation_requests')->where('status', 'succeeded')->count());
        $this->assertFalse(DB::table('segments')->join('revisions', 'revisions.id', '=', 'revision_id')
            ->whereNull('published_at')->whereNull('path')->exists());
        $this->get('/roadmap')->assertSee('Đã có kịch bản và MP3')->assertDontSee('data-producing', false);
        $revision = DB::table('revisions')->whereNull('published_at')->first();
        $this->post('/studio/'.$revision->id.'/publish')->assertSessionHasNoErrors();
        $this->getJson('/manifest/'.$revision->lesson_id)->assertOk();
        $this->assertCount(5, $this->production->states()->where('state', 'ready'));
        $this->get('/studio')->assertOk()->assertSee('Bài theo lộ trình');
    }

    public function test_failed_or_interrupted_work_continues_from_the_missing_lines(): void
    {
        $this->actingAs(User::factory()->create(['editor' => true]));
        $this->speech->failAfter = 3;
        $this->post('/roadmap/2/lessons', ['day' => 1])->assertRedirect('/roadmap');
        $this->production->work();
        $this->assertSame('failed', $this->production->states()['2-1']->state);
        $this->get('/roadmap')->assertSee('Thử lại');
        $this->post('/roadmap/2/lessons', ['day' => 1]);
        // A worker that stopped mid-way leaves the request marked as running.
        DB::table('generation_requests')->update(['status' => 'running']);
        $this->production->work();
        $state = $this->production->states()['2-1'];
        $this->assertSame('ready', $state->state);
        $this->assertSame(1, DB::table('lessons')->where('week_id', 2)->count());
        $this->assertSame(DB::table('segments')->where('revision_id', $state->revision)->where('type', '!=', 'silence')->count(), $this->speech->spoken);

        $this->post('/roadmap/2/lessons', ['day' => 2]);
        $this->post('/studio/generate/'.$this->production->states()['2-2']->request.'/cancel')->assertRedirect();
        $this->production->work();
        $this->assertSame('empty', $this->production->states()['2-2']->state);
    }

    public function test_learner_cannot_create_lessons(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post('/roadmap/1/lessons')->assertForbidden();
        $this->get('/roadmap')->assertOk()->assertDontSee('data-production', false);
    }
}
