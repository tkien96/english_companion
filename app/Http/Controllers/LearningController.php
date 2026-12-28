<?php

namespace App\Http\Controllers;

use App\Services\LessonProduction;
use App\Services\LocalSpeech;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LearningController extends Controller
{
    private function preferencesFor(Request $request): array
    {
        return (json_decode($request->user()->preferences ?? '{}', true) ?? []) + [
            'timezone' => 'Asia/Ho_Chi_Minh', 'target' => 120, 'speed' => 1, 'auto_next' => true,
            'occupation' => 'Website Developer', 'industry' => 'Phân phối linh kiện điện tử',
            'level' => 'beginner', 'voice' => 'en-US', 'recall_pause' => 5000, 'review_intervals' => [1, 3, 7, 14, 30, 60, 120, 240],
            'mix_it' => 50, 'mix_office' => 30, 'mix_life' => 20,
        ];
    }

    public function dashboard(Request $request)
    {
        $settings = $this->preferencesFor($request);
        $stats = DB::table('listening_days')->where('user_id', $request->user()->id);
        $today = today($settings['timezone'])->toDateString();
        $plan = DB::table('daily_plans')->join('lessons', 'lessons.id', '=', 'daily_plans.lesson_id')
            ->where('user_id', $request->user()->id)->where('daily_plans.day', $today)->orderBy('position')
            ->get(['lesson_id', 'title', 'activity', 'duration']);
        $due = DB::table('review_items')->join('knowledge', 'knowledge.id', '=', 'review_items.knowledge_id')
            ->whereNull('knowledge.archived_at')->where('user_id', $request->user()->id)->where('due', '<=', $today)->count();
        $days = (clone $stats)->where('played', '>=', $settings['target'] * 60000)->pluck('day')->flip();
        $date = today($settings['timezone']);
        if (! $days->has($today)) {
            $date->subDay();
        }
        $streak = 0;
        while ($days->has($date->toDateString())) {
            $streak++;
            $date->subDay();
        }

        return view('learning', ['page' => 'dashboard', 'settings' => $settings, 'plan' => $plan, 'due' => $due, 'streak' => $streak,
            'played' => (clone $stats)->where('day', today($settings['timezone'])->toDateString())->value('played') ?? 0,
            'history' => $stats->orderByDesc('day')->limit(30)->get(),
            'roadmapDone' => $this->roadmapCoverage($request->user()->id)->filter(fn ($coverage) => $coverage >= 95)->count(),
            'roadmapTotal' => $this->releasedLessons()->count()]);
    }

    public function settings(Request $request)
    {
        return view('learning', ['page' => 'settings', 'settings' => $this->preferencesFor($request)]);
    }

    public function preferences(Request $request)
    {
        $profile = $request->validate([
            'mix_it' => 'required|integer|between:0,100', 'mix_office' => 'required|integer|between:0,100',
            'mix_life' => 'required|integer|between:0,100',
            'review_intervals' => 'nullable|regex:/^\d{1,3}(,\s*\d{1,3}){0,11}$/', 'name' => 'required|string|max:100', 'target' => 'required|integer|min:1|max:1440',
            'timezone' => 'required|timezone', 'speed' => 'required|in:0.75,1,1.25,1.5,2',
            'occupation' => 'nullable|string|max:100', 'industry' => 'nullable|string|max:100',
            'level' => 'required|in:beginner,intermediate,advanced',
            'voice' => 'required|in:en-US,en-GB,en-AU', 'recall_pause' => 'required|integer|min:1000|max:30000',
        ]);
        if ($profile['mix_it'] + $profile['mix_office'] + $profile['mix_life'] != 100) {
            throw ValidationException::withMessages(['mix' => 'Tổng tỷ lệ IT, văn phòng và đời sống phải bằng 100%.']);
        }
        if (! empty($profile['review_intervals'])) {
            $intervals = array_map('intval', explode(',', $profile['review_intervals']));
            $ordered = $intervals;
            sort($ordered);
            if (min($intervals) < 1 || $ordered !== $intervals || count(array_unique($intervals)) !== count($intervals)) {
                throw ValidationException::withMessages(['review_intervals' => 'Khoảng ôn phải gồm các ngày dương, tăng dần.']);
            }
            $profile['review_intervals'] = $intervals;
        } else {
            unset($profile['review_intervals']);
        }
        $name = $profile['name'];
        unset($profile['name']);
        $profile['auto_next'] = $request->boolean('auto_next');
        $request->user()->forceFill(['name' => $name, 'preferences' => json_encode($profile)])->save();

        return back()->with('notice', 'Đã lưu cài đặt.');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|string|min:12|max:72|confirmed',
        ]);
        Auth::logoutOtherDevices($data['current_password']);
        $request->user()->forceFill([
            'password' => Hash::make($data['password']),
        ])->save();
        $request->session()->regenerate();

        return back()->with('notice', 'Đã đổi mật khẩu.');
    }

    public function library(Request $request)
    {
        $search = $request->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|in:it,office,life,conversation,review,recall', 'saved' => 'nullable|boolean', 'audio' => 'nullable|in:ready,missing']);
        $lessons = $this->releasedLessons()->leftJoinSub($this->audioDurations(), 'available', 'available.lesson_id', '=', 'lessons.id')
            ->select('lessons.*', 'available.duration')->orderBy('week_id')->orderBy('day')->orderBy('lessons.id');
        if (! empty($search['q'])) {
            $lessons->where(function ($query) use ($search) {
                $term = '%'.$search['q'].'%';
                $query->where('title', 'like', $term)->orWhere('objective', 'like', $term)
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('segments')
                        ->join('revisions', 'revisions.id', '=', 'segments.revision_id')
                        ->whereColumn('revisions.lesson_id', 'lessons.id')
                        ->whereNotNull('published_at')->where('spoken', 'like', $term));
            });
        }
        if (! empty($search['category'])) {
            $lessons->where('category', $search['category']);
        }
        if (! empty($search['saved'])) {
            $lessons->whereExists(fn ($query) => $query->selectRaw('1')->from('favorites')
                ->whereColumn('favorites.lesson_id', 'lessons.id')->where('user_id', $request->user()->id));
        }

        if (($search['audio'] ?? null) === 'ready') {
            $lessons->whereNotNull('available.duration');
        } elseif (($search['audio'] ?? null) === 'missing') {
            $lessons->whereNull('available.duration');
        }

        return view('learning', ['page' => 'library', 'lessons' => $lessons->paginate(20)->withQueryString()]);
    }

    public function roadmap(Request $request, LessonProduction $production, LocalSpeech $speech)
    {
        $editor = $request->user()->editor;
        if ($editor) {
            $production->startWorker();
        }
        $roadmapCoverage = $this->roadmapCoverage($request->user()->id);

        return view('learning', ['page' => 'roadmap', 'production' => $editor ? $production->states() : collect(), 'canProduce' => $editor && $speech->ready(),
            'roadmapCoverage' => $roadmapCoverage, 'weeks' => DB::table('weeks')->orderBy('id')->get(),
            'days' => DB::table('roadmap_days')->orderBy('number')->get()->groupBy('week_id'),
            'lessons' => $this->releasedLessons()->orderBy('day')->get()->groupBy('week_id')]);
    }

    public function lesson(Request $request, int $lesson)
    {
        $record = DB::table('lessons')->find($lesson);
        abort_unless($record, 404);
        $revision = $this->published($lesson);
        abort_unless($revision, 404);
        $segments = $this->segments($revision->id)->get();
        $played = DB::table('coverage')->where('user_id', $request->user()->id)
            ->whereIn('segment_id', $segments->pluck('id'))->pluck('ranges')
            ->sum(fn ($ranges) => array_sum(array_map(fn ($range) => $range[1] - $range[0], json_decode($ranges, true))));
        $duration = $segments->sum('duration');
        $coverage = $duration ? min(100, (int) floor(100 * $played / $duration)) : 0;

        return view('learning', ['page' => 'lesson', 'lesson' => $record, 'segments' => $segments, 'coverage' => $coverage,
            'favorite' => DB::table('favorites')->where(['lesson_id' => $lesson, 'user_id' => $request->user()->id])->exists(),
            'ready' => $segments->isNotEmpty() && $segments->every(fn ($segment) => $segment->duration > 0)]);
    }

    public function manifest(int $lesson)
    {
        $revision = $this->published($lesson);
        abort_unless($revision, 404, 'Chưa có audio');
        $segments = $this->segments($revision->id)->get();
        abort_unless($segments->isNotEmpty() && $segments->every(fn ($segment) => $segment->duration > 0), 422, 'Chưa có audio');

        return ['lesson' => $lesson, 'revision' => $revision->id,
            'title' => DB::table('lessons')->find($lesson)->title,
            'segments' => $segments->map(fn ($segment) => [
                'id' => $segment->id, 'duration' => $segment->duration, 'type' => $segment->type, 'language' => $segment->language,
                'spoken' => $segment->spoken, 'translation' => $segment->translation,
                'src' => url('/audio/'.$segment->id),
            ])];
    }

    public function audio(int $segment)
    {
        $asset = DB::table('segments')->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->where('segments.id', $segment)->whereNotNull('published_at')->first(['path', 'type']);

        return $this->audioResponse($asset);
    }

    public function previewAudio(Request $request, int $segment)
    {
        abort_unless($request->user()->editor, 403);

        return $this->audioResponse(DB::table('segments')->where('id', $segment)->first(['path', 'type']));
    }

    private function audioResponse(?object $asset)
    {
        abort_unless($asset && $asset->path && Storage::disk('local')->exists($asset->path), 404);

        return response()->file(Storage::disk('local')->path($asset->path), [
            'Content-Type' => $asset->type === 'silence' ? 'audio/wav' : 'audio/mpeg',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function queue(Request $request)
    {
        return DB::table('queue_items')->join('lessons', 'lessons.id', '=', 'queue_items.lesson_id')
            ->leftJoinSub($this->audioDurations(), 'available', 'available.lesson_id', '=', 'queue_items.lesson_id')
            ->where('user_id', $request->user()->id)->orderBy('position')->get(['queue_items.lesson_id', 'title', 'available.duration'])
            ->map(fn ($item) => ['lesson_id' => (int) $item->lesson_id, 'title' => $item->title,
                'duration' => $item->duration === null ? null : (int) $item->duration]);
    }

    public function saveQueue(Request $request)
    {
        $data = $request->validate(['lessons' => 'present|array|max:100', 'lessons.*' => 'integer|distinct|exists:lessons,id']);
        DB::transaction(function () use ($data, $request) {
            $id = $request->user()->id;
            DB::table('users')->where('id', $id)->lockForUpdate()->first();
            DB::table('queue_items')->where('user_id', $id)->delete();
            foreach ($data['lessons'] as $position => $lesson) {
                DB::table('queue_items')->insert(['user_id' => $id, 'lesson_id' => $lesson, 'position' => $position]);
            }
        });

        return $this->queue($request);
    }

    public function favorite(Request $request, int $lesson)
    {
        abort_unless($this->releasedLessons()->where('id', $lesson)->exists(), 404);
        $key = ['user_id' => $request->user()->id, 'lesson_id' => $lesson];
        if ($request->boolean('save')) {
            DB::table('favorites')->insertOrIgnore($key);
        } else {
            DB::table('favorites')->where($key)->delete();
        }

        return back();
    }

    private function roadmapCoverage(int $user)
    {
        $latest = DB::table('revisions')->whereNotNull('published_at')->groupBy('lesson_id')
            ->selectRaw('lesson_id, MAX(id) as revision_id');
        $totals = $this->audioDurations()->pluck('duration', 'lesson_id');
        $played = DB::table('coverage')->join('segments', 'segments.id', '=', 'coverage.segment_id')
            ->joinSub($latest, 'latest', 'latest.revision_id', '=', 'segments.revision_id')
            ->join('lessons', 'lessons.id', '=', 'latest.lesson_id')->whereNull('lessons.archived_at')
            ->where('coverage.user_id', $user)->get(['latest.lesson_id', 'coverage.ranges']);

        return $played->groupBy('lesson_id')->map(function ($rows, $lesson) use ($totals) {
            $duration = $totals->get($lesson);
            $heard = $rows->sum(fn ($row) => array_sum(array_map(fn ($range) => $range[1] - $range[0], json_decode($row->ranges, true))));

            return $duration ? min(100, (int) floor($heard / $duration * 100)) : 0;
        });
    }

    private function audioDurations()
    {
        $latest = DB::table('revisions')->whereNotNull('published_at')->groupBy('lesson_id')
            ->selectRaw('lesson_id, MAX(id) as revision_id');

        return DB::query()->fromSub($latest, 'latest')
            ->join('segments', 'segments.revision_id', '=', 'latest.revision_id')
            ->groupBy('latest.lesson_id')->selectRaw('latest.lesson_id, SUM(segments.duration) as duration')
            ->havingRaw('COUNT(segments.duration) = COUNT(*) AND COUNT(segments.path) = COUNT(*)');
    }

    private function releasedLessons()
    {
        return DB::table('lessons')->whereNull('archived_at')->whereExists(fn ($query) => $query->selectRaw('1')->from('revisions')
            ->whereColumn('revisions.lesson_id', 'lessons.id')->whereNotNull('published_at'));
    }

    private function published(int $lesson): ?object
    {
        return DB::table('revisions')->where('lesson_id', $lesson)->whereNotNull('published_at')->orderByDesc('id')->first();
    }

    private function segments(int $revision)
    {
        return DB::table('segments')->where('revision_id', $revision)->orderBy('position')->orderBy('id');
    }
}
