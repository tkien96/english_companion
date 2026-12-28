<?php

namespace App\Http\Controllers;

use App\Contracts\SpeechGenerationProvider;
use App\Contracts\TextGenerationProvider;
use App\Jobs\GenerateLessonMaterial;
use App\Services\LessonProduction;
use App\Services\LocalSpeech;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GenerationController extends Controller
{
    public function text(Request $request)
    {
        abort_unless($request->user()->editor, 403);
        abort_unless(app()->bound(TextGenerationProvider::class), 503, 'Chưa cấu hình dịch vụ tạo kịch bản.');
        $payload = $request->validate([
            'week_id' => 'required|exists:weeks,id', 'day' => 'required|integer|between:1,7',
            'category' => 'required|in:it,office,life,conversation,review,recall', 'topic' => 'required|string|max:300',
            'objective' => 'required|string|max:1000', 'level' => 'required|in:beginner,intermediate,advanced',
            'instructions' => 'nullable|string|max:1500',
        ]);
        $this->enqueue($request, 'text', app(TextGenerationProvider::class)::class, $payload,
            mb_strlen(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));

        return back()->with('notice', 'Đã ghi nhận yêu cầu tạo kịch bản.');
    }

    public function lessons(Request $request, int $week, LessonProduction $production, LocalSpeech $speech)
    {
        abort_unless($request->user()->editor, 403);
        abort_unless($speech->ready(), 503, 'Chưa cài giọng đọc trên máy này.');
        abort_unless(DB::table('weeks')->where('id', $week)->exists(), 404);
        $data = $request->validate(['day' => 'nullable|integer|between:1,7']);
        $count = $production->request($request->user()->id, $week, isset($data['day']) ? (int) $data['day'] : null);

        return redirect('/roadmap')->with('notice', $count ? 'Đang tạo '.$count.' bài. Bạn có thể nghe bài khác trong lúc chờ.' : 'Không có ngày nào cần tạo bài.');
    }

    public function approve(Request $request, int $revision)
    {
        abort_unless($request->user()->editor, 403);
        DB::transaction(function () use ($revision) {
            $draft = DB::table('revisions')->whereNull('published_at')->where('id', $revision)->lockForUpdate()->first();
            abort_unless($draft, 404);
            if (! DB::table('segments')->where('revision_id', $revision)->exists()) {
                throw ValidationException::withMessages(['script' => 'Bản nháp chưa có phân đoạn.']);
            }
            DB::table('revisions')->where('id', $revision)->update(['reviewed_at' => now()]);
        });

        return back()->with('notice', 'Đã duyệt kịch bản.');
    }

    public function speech(Request $request, int $segment)
    {
        abort_unless($request->user()->editor, 403);
        abort_unless(app()->bound(SpeechGenerationProvider::class), 503, 'Chưa cấu hình dịch vụ tạo giọng đọc.');
        $data = $request->validate(['voice' => 'required|string|max:100']);
        $source = DB::table('segments')->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->where('segments.id', $segment)->whereNull('published_at')
            ->first(['revision_id', 'type', 'spoken', 'language', 'path', 'reviewed_at']);
        abort_unless($source, 404);
        if (! $source->reviewed_at || $source->type === 'silence' || trim($source->spoken) === '') {
            throw ValidationException::withMessages(['script' => 'Cần duyệt kịch bản có lời đọc trước khi tạo audio.']);
        }
        $payload = [
            'type' => $source->type, 'spoken' => $source->spoken, 'language' => $source->language,
            'voice' => $data['voice'], 'reviewed_at' => $source->reviewed_at, 'previous_path' => $source->path,
        ];
        $this->enqueue($request, 'speech', app(SpeechGenerationProvider::class)::class, $payload,
            mb_strlen($source->spoken), $source->revision_id, $segment);

        return back()->with('notice', 'Đã ghi nhận yêu cầu tạo audio.');
    }

    public function cancel(Request $request, int $generation)
    {
        abort_unless($request->user()->editor, 403);
        $updated = DB::table('generation_requests')->where([
            'id' => $generation, 'user_id' => $request->user()->id, 'status' => 'queued',
        ])->update(['status' => 'cancelled', 'finished_at' => now()]);
        abort_unless($updated, 409, 'Yêu cầu không còn ở hàng đợi.');

        return back()->with('notice', 'Đã huỷ yêu cầu.');
    }

    private function enqueue(Request $request, string $kind, string $provider, array $payload, int $characters, ?int $revision = null, ?int $segment = null): void
    {
        $user = $request->user()->id;
        $fingerprint = hash('sha256', json_encode([$user, $kind, $provider, $segment, $payload], JSON_THROW_ON_ERROR));
        DB::transaction(function () use ($user, $kind, $provider, $payload, $characters, $revision, $segment, $fingerprint) {
            DB::table('users')->where('id', $user)->lockForUpdate()->first();
            $existing = DB::table('generation_requests')->where(['user_id' => $user, 'fingerprint' => $fingerprint])->first();
            if ($existing && ! in_array($existing->status, ['failed', 'cancelled'], true)) {
                return;
            }
            $used = DB::table('generation_requests')->where('user_id', $user)
                ->where('requested_at', '>=', today('UTC'))->sum('characters');
            if ($used + $characters > config('companion.daily_generation_characters')) {
                throw ValidationException::withMessages(['generation' => 'Đã vượt giới hạn ký tự trong ngày UTC.']);
            }
            if ($existing) {
                DB::table('generation_requests')->where('id', $existing->id)->update([
                    'status' => 'queued', 'finished_at' => null, 'requested_at' => now(),
                    'characters' => $characters + $existing->characters,
                ]);
                $id = $existing->id;
            } else {
                $id = DB::table('generation_requests')->insertGetId([
                    'user_id' => $user, 'revision_id' => $revision, 'segment_id' => $segment, 'kind' => $kind,
                    'provider' => $provider, 'status' => 'queued', 'fingerprint' => $fingerprint,
                    'requested_at' => now(), 'characters' => $characters,
                    'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                ]);
            }
            GenerateLessonMaterial::dispatch($id)->afterCommit();
        });
    }
}
