<?php

namespace App\Http\Controllers;

use App\Services\Mp3Assets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudioController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->editor, 403);

        return view('learning', ['page' => 'studio', 'weeks' => DB::table('weeks')->orderBy('id')->get(),
            'revisions' => DB::table('revisions')->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')
                ->orderByDesc('revisions.id')->get(['revisions.*', 'lessons.title', 'lessons.archived_at',
                    'lessons.objective', 'lessons.week_id', 'lessons.day', 'lessons.category']),
            'segments' => DB::table('segments')->orderBy('position')->get()->groupBy('revision_id'),
            'generations' => DB::table('generation_requests')->where('user_id', $request->user()->id)
                ->orderByDesc('id')->limit(20)->get(['id', 'status', 'kind', 'revision_id', 'characters'])]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->editor, 403);
        $data = $request->validate([
            'week_id' => 'required|integer|exists:weeks,id', 'day' => 'required|integer|between:1,7',
            'title' => 'required|string|max:180', 'objective' => 'required|string|max:2000',
            'category' => 'required|in:it,office,life,conversation,review,recall',
        ]);
        DB::transaction(function () use ($data) {
            $lesson = DB::table('lessons')->insertGetId($data);
            DB::table('revisions')->insert(['lesson_id' => $lesson]);
        });

        return back()->with('notice', 'Đã tạo bản nháp.');
    }

    public function updateLesson(Request $request, int $lesson)
    {
        abort_unless($request->user()->editor, 403);
        $data = $request->validate([
            'week_id' => 'required|integer|exists:weeks,id', 'day' => 'required|integer|between:1,7',
            'title' => 'required|string|max:180', 'objective' => 'required|string|max:2000',
            'category' => 'required|in:it,office,life,conversation,review,recall',
        ]);
        abort_unless(DB::table('lessons')->where('id', $lesson)->exists(), 404);
        DB::table('lessons')->where('id', $lesson)->update($data);

        return back()->with('notice', 'Đã lưu thông tin bài.');
    }

    public function segment(Request $request, int $revision, Mp3Assets $mp3)
    {
        abort_unless($request->user()->editor, 403);
        $data = $request->validate([
            'id' => 'nullable|integer', 'position' => 'required|integer|between:1,1000',
            'type' => 'required|in:intro,sentence,explanation,dialogue,recall_question,silence,recall_answer',
            'language' => 'required|in:vi-VN,en-US,en-GB', 'spoken' => 'nullable|required_unless:type,silence|string|max:4000',
            'translation' => 'nullable|string|max:4000', 'pause' => 'required_if:type,silence|nullable|integer|between:1000,30000',
            'audio' => 'nullable|file|extensions:mp3|mimetypes:audio/mpeg,audio/mp3|max:20480',
        ]);
        DB::transaction(function () use ($request, $revision, $data, $mp3) {
            $this->draft($revision);
            $query = DB::table('segments')->where('revision_id', $revision);
            $existing = isset($data['id']) ? (clone $query)->where('id', $data['id'])->first() : null;
            abort_if(isset($data['id']) && ! $existing, 404);
            $asset = [];
            if ($data['type'] === 'silence') {
                $size = $data['pause'] * 16;
                $wav = 'RIFF'.pack('V', 36 + $size).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
                    .'data'.pack('V', $size).str_repeat("\0", $size);
                $path = 'audio/'.Str::uuid().'.wav';
                Storage::disk('local')->put($path, $wav);
                $asset = ['path' => $path, 'duration' => $data['pause'], 'silence_ms' => $data['pause']];
            } elseif ($file = $request->file('audio')) {
                $asset = $mp3->store($file->getPathname());
            } elseif ($existing && ($existing->spoken !== ($data['spoken'] ?? '') || $existing->type !== $data['type']
                || $existing->language !== $data['language'])) {
                $asset = ['path' => null, 'duration' => null];
            }
            $segment = [
                'revision_id' => $revision, 'position' => $data['position'], 'type' => $data['type'],
                'language' => $data['language'], 'spoken' => $data['spoken'] ?? '',
                'translation' => $data['translation'] ?? null,
            ] + $asset;
            if ($existing) {
                $query->where('id', $existing->id)->update($segment);
            } else {
                $query->insert($segment);
            }
            if (! $existing || $existing->spoken !== $segment['spoken'] || $existing->language !== $segment['language'] || $existing->type !== $segment['type'] || $existing->position !== (int) $segment['position'] || $existing->translation !== $segment['translation'] || array_key_exists('silence_ms', $asset) && $segment['type'] === 'silence') {
                DB::table('revisions')->where('id', $revision)->update(['reviewed_at' => null]);
            }
        });

        return back()->with('notice', 'Đã lưu phân đoạn.');
    }

    public function publish(Request $request, int $revision)
    {
        abort_unless($request->user()->editor, 403);
        DB::transaction(function () use ($revision) {
            $this->draft($revision);
            $segments = DB::table('segments')->where('revision_id', $revision)->get();
            if ($segments->isEmpty() || $segments->contains(fn ($item) => ! $item->duration || ! $item->path
                || ! Storage::disk('local')->exists($item->path))) {
                throw ValidationException::withMessages(['audio' => 'Mỗi phân đoạn cần audio trước khi xuất bản.']);
            }
            DB::table('revisions')->where('id', $revision)->update(['published_at' => now()]);
        });

        return back()->with('notice', 'Đã xuất bản.');
    }

    public function cloneDraft(Request $request, int $revision)
    {
        abort_unless($request->user()->editor, 403);
        DB::transaction(function () use ($revision) {
            $source = DB::table('revisions')->whereNotNull('published_at')->find($revision);
            abort_unless($source, 404);
            $target = DB::table('revisions')->insertGetId(['lesson_id' => $source->lesson_id]);
            foreach (DB::table('segments')->where('revision_id', $revision)->get() as $segment) {
                $fields = (array) $segment;
                unset($fields['id']);
                $fields['revision_id'] = $target;
                DB::table('segments')->insert($fields);
            }
        });

        return back()->with('notice', 'Đã tạo phiên bản nháp mới.');
    }

    public function archive(Request $request, int $lesson)
    {
        abort_unless($request->user()->editor, 403);
        abort_unless(DB::table('lessons')->where('id', $lesson)->exists(), 404);
        DB::table('lessons')->where('id', $lesson)->update([
            'archived_at' => $request->boolean('archive') ? now() : null,
        ]);

        return back()->with('notice', 'Đã cập nhật trạng thái bài.');
    }

    public function deleteSegment(Request $request, int $revision, int $segment)
    {
        abort_unless($request->user()->editor, 403);
        DB::transaction(function () use ($revision, $segment) {
            $this->draft($revision);
            abort_unless(DB::table('segments')->where(['id' => $segment, 'revision_id' => $revision])->delete(), 404);
            DB::table('revisions')->where('id', $revision)->update(['reviewed_at' => null]);
        });

        return back()->with('notice', 'Đã bỏ phân đoạn khỏi bản nháp.');
    }

    private function draft(int $revision): void
    {
        $record = DB::table('revisions')->where('id', $revision)->lockForUpdate()->first();
        abort_unless($record, 404);
        abort_if($record->published_at, 409, 'Bản đã xuất bản không thể sửa.');
    }
}
