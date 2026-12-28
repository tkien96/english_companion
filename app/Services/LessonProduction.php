<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Turns a roadmap day into a draft lesson with audio. One background worker handles requests in order. */
class LessonProduction
{
    public function __construct(private RoadmapScripts $scripts, private ScriptDrafts $drafts, private LocalSpeech $speech, private Mp3Assets $assets) {}

    /** State of each day that has a request or can take one, keyed "week-day". */
    public function states(): Collection
    {
        $requests = $this->requests()->get()->keyBy('fingerprint');
        $revisions = DB::table('revisions')->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')
            ->whereIn('revisions.id', $requests->pluck('revision_id')->filter())->get(['revisions.id', 'published_at', 'archived_at'])->keyBy('id');
        $progress = DB::table('segments')->whereIn('revision_id', $revisions->keys())->groupBy('revision_id')
            ->selectRaw('revision_id, COUNT(*) as total, COUNT(path) as done')->get()->keyBy('revision_id');
        $taken = DB::table('lessons')->whereNull('archived_at')->get(['week_id', 'day'])->keyBy(fn ($lesson) => $lesson->week_id.'-'.$lesson->day);
        $states = collect();
        foreach (DB::table('roadmap_days')->get(['week_id', 'number']) as $day) {
            $key = $day->week_id.'-'.$day->number;
            $request = $requests->get($this->fingerprint($day->week_id, $day->number));
            $revision = $revisions->get($request?->revision_id);
            $draft = $revision && ! $revision->published_at && ! $revision->archived_at;
            $state = match (true) {
                $request && in_array($request->status, ['queued', 'running'], true) => $request->status,
                $request?->status === 'failed' && ($draft || ! $taken->has($key)) => 'failed',
                $request?->status === 'succeeded' && $draft => 'ready',
                ! $taken->has($key) && $this->scripts->has($day->week_id) => 'empty',
                // A cancelled retry leaves its draft behind.
                $request?->status === 'cancelled' && $draft => 'failed',
                default => null,
            };
            if ($state) {
                $counts = $progress->get($request?->revision_id);
                $states[$key] = (object) ['state' => $state, 'request' => $request?->id, 'revision' => $request?->revision_id,
                    'done' => $counts->done ?? 0, 'total' => $counts->total ?? 0];
            }
        }

        return $states;
    }

    /** Queue one day, or every open day of the week. Returns how many were queued. */
    public function request(int $user, int $week, ?int $day): int
    {
        $count = DB::transaction(function () use ($user, $week, $day) {
            DB::table('weeks')->where('id', $week)->lockForUpdate()->first();
            $states = $this->states();
            $count = 0;
            foreach ($day ? [$day] : range(1, 7) as $number) {
                $current = $states->get($week.'-'.$number);
                if (! in_array($current?->state, ['empty', 'failed'], true)) {
                    continue;
                }
                $fields = ['status' => 'queued', 'requested_at' => now(), 'finished_at' => null,
                    'revision_id' => $current->state === 'failed' ? $current->revision : null];
                if ($current->request) {
                    DB::table('generation_requests')->where('id', $current->request)->update($fields);
                } else {
                    DB::table('generation_requests')->insert($fields + ['user_id' => $user, 'kind' => 'lesson', 'provider' => LocalSpeech::class,
                        'fingerprint' => $this->fingerprint($week, $number), 'characters' => 0,
                        'payload' => json_encode(['week_id' => $week, 'day' => $number], JSON_THROW_ON_ERROR)]);
                }
                $count++;
            }

            return $count;
        });
        $this->startWorker();

        return $count;
    }

    /** Start the worker unless it is running. Also called while a page waits, so work resumes after a restart. */
    public function startWorker(): void
    {
        if (! $this->requests()->whereIn('status', ['queued', 'running'])->exists() || ! ($lock = $this->lock())) {
            return;
        }
        fclose($lock);
        if (Cache::add('lesson-worker-start', true, 10)) {
            $this->launch();
        }
    }

    public function work(): void
    {
        if (! $lock = $this->lock()) {
            return;
        }
        // Holding the lock means that any running request was interrupted, so it is picked up again first.
        while ($request = $this->requests()->whereIn('status', ['queued', 'running'])->orderByDesc('status')->orderBy('id')->first()) {
            if (! $this->requests()->where('id', $request->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'running'])) {
                continue;
            }
            try {
                $this->produce($request);
                $status = 'succeeded';
            } catch (Throwable $error) {
                report($error);
                $status = 'failed';
            }
            $this->requests()->where('id', $request->id)->update(['status' => $status, 'finished_at' => now()]);
        }
        fclose($lock);
    }

    protected function launch(): void
    {
        $php = escapeshellarg(PHP_BINARY);
        $artisan = escapeshellarg(base_path('artisan'));
        // The web server's own process must not wait for the worker.
        pclose(PHP_OS_FAMILY === 'Windows'
            ? popen("start \"\" /B {$php} {$artisan} lessons:produce > NUL 2>&1", 'r')
            : popen("{$php} {$artisan} lessons:produce > /dev/null 2>&1 &", 'r'));
    }

    private function produce(object $request): void
    {
        ['week_id' => $weekId, 'day' => $day] = json_decode($request->payload, true, flags: JSON_THROW_ON_ERROR);
        $revision = $request->revision_id;
        if (! $revision) {
            $week = DB::table('weeks')->find($weekId);
            $description = DB::table('roadmap_days')->where(['week_id' => $weekId, 'number' => $day])->value('description');
            $script = $this->scripts->build($week, $day, $description);
            $revision = DB::transaction(function () use ($script, $request) {
                $revision = $this->drafts->create($script);
                $this->requests()->where('id', $request->id)->update(['revision_id' => $revision]);

                return $revision;
            });
        }
        $missing = DB::table('segments')->where('revision_id', $revision)->whereNull('path')->orderBy('position')->get();
        [$pauses, $lines] = $missing->partition(fn ($segment) => $segment->type === 'silence');
        foreach ($pauses as $pause) {
            $this->attach($pause, $this->assets->silence($pause->silence_ms ?: 5000));
        }
        if ($lines->isNotEmpty()) {
            $lines = $lines->keyBy('id');
            $this->speech->speak($lines->map(fn ($line) => ['id' => $line->id, 'language' => $line->language, 'spoken' => $line->spoken])->values()->all(),
                fn (int $id, string $file) => $this->attach($lines[$id], $this->assets->store($file)));
        }
        if (DB::table('segments')->where('revision_id', $revision)->whereNull('path')->exists()) {
            throw new RuntimeException('Some lines of revision '.$revision.' have no audio.');
        }
    }

    /** Skip a line that an editor changed, or that was published, while its audio was being made. */
    private function attach(object $segment, array $asset): void
    {
        $updated = DB::table('segments')->where(['id' => $segment->id, 'spoken' => $segment->spoken, 'language' => $segment->language])->whereNull('path')
            ->whereIn('revision_id', DB::table('revisions')->whereNull('published_at')->select('id'))->update($asset);
        if (! $updated) {
            Storage::disk('local')->delete($asset['path']);
        }
    }

    private function requests()
    {
        return DB::table('generation_requests')->where('kind', 'lesson');
    }

    private function fingerprint(int $week, int $day): string
    {
        return hash('sha256', "lesson-{$week}-{$day}");
    }

    /** @return resource|null released by the system if the worker stops unexpectedly */
    private function lock()
    {
        $file = fopen(Storage::disk('local')->path('lesson-worker.lock'), 'c');

        return flock($file, LOCK_EX | LOCK_NB) ? $file : null;
    }
}
