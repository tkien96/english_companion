<?php

namespace App\Jobs;

use App\Contracts\SpeechGenerationProvider;
use App\Contracts\TextGenerationProvider;
use App\Services\Mp3Assets;
use App\Services\ScriptDrafts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class GenerateLessonMaterial implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    public function __construct(public int $requestId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('generation-'.$this->requestId))->dontRelease()->expireAfter(60)];
    }

    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(ScriptDrafts $drafts, Mp3Assets $mp3): void
    {
        $query = DB::table('generation_requests')->where('id', $this->requestId);
        $request = $query->first();
        if (! $request || in_array($request->status, ['succeeded', 'failed', 'cancelled', 'stale'], true)) {
            return;
        }
        if (! $query->whereIn('status', ['queued', 'running'])->update(['status' => 'running']) && $request->status !== 'running') {
            return;
        }
        $query = DB::table('generation_requests')->where('id', $this->requestId);
        $payload = json_decode($request->payload, true, flags: JSON_THROW_ON_ERROR);
        try {
            if ($request->kind === 'text') {
                $provider = app(TextGenerationProvider::class);
                if ($provider::class !== $request->provider) {
                    $this->finish('stale');

                    return;
                }
                $script = $provider->generate($payload, $request->fingerprint);
                foreach (['week_id', 'day', 'category'] as $key) {
                    $script[$key] = $payload[$key];
                }
                DB::transaction(function () use ($drafts, $script, $query) {
                    $revision = $drafts->create($script);
                    $query->update(['revision_id' => $revision]);
                    $this->finish('succeeded');
                });
            } else {
                $this->speech($request, $payload, $mp3);
            }
        } catch (ValidationException) {
            $this->finish('failed');
        } catch (Throwable) {
            // Queue logs contain only the internal request ID and a generic error.
            throw new RuntimeException('Generation request '.$this->requestId.' failed.');
        }
    }

    private function speech(object $request, array $payload, Mp3Assets $mp3): void
    {
        $provider = app(SpeechGenerationProvider::class);
        if ($provider::class !== $request->provider || ! $this->isCurrent($request, $payload)) {
            $this->finish('stale');

            return;
        }
        $staging = tempnam(sys_get_temp_dir(), 'companion-mp3-');
        if ($staging === false) {
            throw new RuntimeException('Could not create staging file.');
        }
        $stored = null;
        try {
            $provider->synthesize($payload['spoken'], $payload['language'], $payload['voice'], $staging, $request->fingerprint);
            $stored = $mp3->store($staging);
            $saved = DB::transaction(function () use ($request, $payload, $stored) {
                DB::table('revisions')->where('id', $request->revision_id)->lockForUpdate()->first();
                if (! $this->isCurrent($request, $payload)) {
                    $this->finish('stale');

                    return false;
                }
                DB::table('segments')->where('id', $request->segment_id)->update($stored);
                $this->finish('succeeded');

                return true;
            });
            if (! $saved) {
                Storage::disk('local')->delete($stored['path']);
            }
        } finally {
            unlink($staging);
        }
    }

    private function isCurrent(object $request, array $payload): bool
    {
        return DB::table('segments')->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->where('segments.id', $request->segment_id)->whereNull('published_at')
            ->where('reviewed_at', $payload['reviewed_at'])->where('spoken', $payload['spoken'])
            ->where('language', $payload['language'])->where('type', $payload['type'])
            ->where(function ($query) use ($payload) {
                $query->where('path', $payload['previous_path']);
            })->exists();
    }

    private function finish(string $status): void
    {
        DB::table('generation_requests')->where('id', $this->requestId)
            ->update(['status' => $status, 'finished_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed');
    }
}
