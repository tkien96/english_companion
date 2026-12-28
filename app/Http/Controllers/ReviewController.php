<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    private const INTERVALS = [1, 3, 7, 14, 30, 60, 120, 240];

    public function knowledge(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'kind' => 'nullable|in:vocabulary,pattern']);
        $query = DB::table('knowledge')->join('segments', 'segments.id', '=', 'knowledge.segment_id')
            ->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->leftJoin('review_items', function ($join) use ($request) {
                $join->on('review_items.knowledge_id', '=', 'knowledge.id')->where('review_items.user_id', $request->user()->id);
            })
            ->whereNotNull('published_at')->whereNull('knowledge.archived_at')->orderBy('knowledge.id');
        if (! empty($data['kind'])) {
            $query->where('kind', $data['kind']);
        }
        if (! empty($data['q'])) {
            $term = '%'.$data['q'].'%';
            $query->where(fn ($filter) => $filter->where('term', 'like', $term)->orWhere('meaning', 'like', $term));
        }

        return view('learning', ['page' => 'knowledge',
            'cards' => $query->paginate(20, ['knowledge.*', 'lesson_id', 'review_items.id as review_id'])->withQueryString()]);
    }

    public function due(Request $request)
    {
        $id = $request->user()->id;
        $items = DB::table('review_items')->join('knowledge', 'knowledge.id', '=', 'review_items.knowledge_id')
            ->whereNull('knowledge.archived_at')->where('user_id', $id)->where('due', '<=', $this->day($request)->toDateString())
            ->orderBy('due')->get(['review_items.*', 'knowledge.term', 'knowledge.meaning', 'knowledge.example']);
        $history = DB::table('review_attempts')->join('review_items', 'review_items.id', '=', 'review_attempts.review_item_id')
            ->join('knowledge', 'knowledge.id', '=', 'review_items.knowledge_id')
            ->where('user_id', $id)->orderByDesc('review_attempts.id')->limit(20)
            ->get(['term', 'rating', 'reviewed_at', 'next_due']);

        return view('learning', ['page' => 'review', 'cards' => $items, 'attempts' => $history,
            'recap' => $this->recapSegments($request)]);
    }

    public function recap(Request $request)
    {
        $segments = $this->recapSegments($request);
        abort_if($segments->isEmpty(), 422, 'Các mục đến hạn chưa có audio.');

        return ['lesson' => null, 'revision' => null, 'title' => 'Ôn tập các mục đến hạn',
            'segments' => $segments->map(fn ($segment) => [
                'id' => $segment->id, 'duration' => $segment->duration, 'type' => $segment->type, 'language' => $segment->language,
                'spoken' => $segment->spoken, 'translation' => $segment->translation, 'src' => url('/audio/'.$segment->id),
                'lesson' => $segment->lesson_id, 'revision' => $segment->revision_id,
            ])];
    }

    /** The source sentence of each due item, followed by the translation and explanation the lesson reads after it. */
    private function recapSegments(Request $request)
    {
        $sources = DB::table('review_items')->join('knowledge', 'knowledge.id', '=', 'review_items.knowledge_id')
            ->join('segments', 'segments.id', '=', 'knowledge.segment_id')->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->whereNull('knowledge.archived_at')->where('user_id', $request->user()->id)
            ->where('due', '<=', $this->day($request)->toDateString())->orderBy('due')->orderBy('review_items.id')->limit(50)
            ->get(['segments.id', 'segments.spoken', 'segments.language', 'revisions.lesson_id', 'segments.revision_id']);
        $latest = DB::table('revisions')->whereNotNull('published_at')->whereIn('lesson_id', $sources->pluck('lesson_id'))
            ->groupBy('lesson_id')->selectRaw('lesson_id, MAX(id) as id')->pluck('id', 'lesson_id');
        $scripts = DB::table('segments')->join('revisions', 'revisions.id', '=', 'segments.revision_id')->whereNotNull('published_at')
            ->whereIn('revision_id', $latest->merge($sources->pluck('revision_id'))->unique())
            ->orderBy('position')->orderBy('segments.id')->get(['segments.*', 'lesson_id'])->groupBy('revision_id');
        $playable = fn ($segment) => $segment && $segment->path && $segment->duration > 0;

        return $sources->flatMap(function ($source) use ($latest, $scripts, $playable) {
            // Items keep pointing at the revision they were made from. Audio is often added in a later one.
            foreach ([$latest[$source->lesson_id], $source->revision_id] as $revision) {
                $script = $scripts->get($revision, collect())->values();
                $at = $script->search(fn ($segment) => $segment->spoken === $source->spoken && $segment->language === $source->language);
                if ($at !== false && $playable($script[$at])) {
                    $notes = $script->slice($at + 1)->takeWhile(fn ($segment) => $segment->type === 'explanation' && $playable($segment));

                    return [$script[$at], ...$notes];
                }
            }

            return [];
        })->unique('id')->values();
    }

    public function add(Request $request, int $knowledge)
    {
        abort_unless(DB::table('knowledge')->join('segments', 'segments.id', '=', 'knowledge.segment_id')
            ->join('revisions', 'revisions.id', '=', 'segments.revision_id')->whereNotNull('published_at')
            ->where('knowledge.id', $knowledge)->exists(), 404);
        DB::table('review_items')->insertOrIgnore(['user_id' => $request->user()->id, 'knowledge_id' => $knowledge,
            'due' => $this->day($request)->toDateString()]);

        return back()->with('notice', 'Đã lưu vào danh sách ôn.');
    }

    public function rate(Request $request, int $item)
    {
        $data = $request->validate(['rating' => 'required|in:again,hard,good,easy', 'event' => 'required|uuid']);
        DB::transaction(function () use ($request, $item, $data) {
            $query = DB::table('review_items')->where('user_id', $request->user()->id)->where('id', $item);
            $record = $query->lockForUpdate()->first();
            abort_unless($record, 404);
            $key = ['review_item_id' => $item, 'event' => $data['event']];
            if (DB::table('review_attempts')->where($key)->exists()) {
                return;
            }
            $today = $this->day($request);
            abort_if($record->due > $today->toDateString(), 409, 'Mục này chưa đến hạn.');
            $stage = match ($data['rating']) {
                'again' => -1,
                'hard' => max(0, $record->stage),
                'good' => $record->stage + 1,
                'easy' => $record->stage + 2,
            };
            $profile = json_decode($request->user()->preferences ?? '{}', true);
            $intervals = $profile['review_intervals'] ?? self::INTERVALS;
            $stage = min($stage, count($intervals) - 1);
            $next = $today->addDays($data['rating'] === 'again' ? 1 : $intervals[max(0, $stage)])->toDateString();
            DB::table('review_attempts')->insert($key + ['rating' => $data['rating'], 'reviewed_at' => now(), 'next_due' => $next]);
            $query->update(['stage' => $stage, 'due' => $next]);
        });

        return back()->with('notice', 'Đã lưu kết quả ôn.');
    }

    public function plan(Request $request)
    {
        $user = $request->user()->id;
        $day = $this->day($request)->toDateString();
        $profile = json_decode($request->user()->preferences ?? '{}', true);
        DB::transaction(function () use ($user, $day, $profile) {
            DB::table('users')->where('id', $user)->lockForUpdate()->first();
            $dueLessons = DB::table('review_items')->join('knowledge', 'knowledge.id', '=', 'review_items.knowledge_id')
                ->join('segments', 'segments.id', '=', 'knowledge.segment_id')
                ->join('revisions', 'revisions.id', '=', 'segments.revision_id')
                ->whereNull('knowledge.archived_at')->where('user_id', $user)->where('due', '<=', $day)->pluck('lesson_id')->all();
            $published = DB::table('revisions')->whereNotNull('published_at')->groupBy('lesson_id')
                ->selectRaw('lesson_id, MAX(id) as revision_id');
            $ready = DB::table('lessons')->joinSub($published, 'latest', 'latest.lesson_id', '=', 'lessons.id')
                ->whereNull('lessons.archived_at')
                ->join('segments', 'segments.revision_id', '=', 'latest.revision_id')
                ->groupBy('lessons.id', 'lessons.category')->havingRaw('COUNT(segments.duration) = COUNT(*)')
                ->selectRaw('lessons.id, lessons.category, SUM(segments.duration) as duration')
                ->orderBy('lessons.id')->limit(100)->get()
                ->sortBy(fn ($lesson) => in_array($lesson->id, $dueLessons) ? 0 : 1)->values();
            $seen = DB::table('coverage')->join('segments', 'segments.id', '=', 'coverage.segment_id')
                ->join('revisions', 'revisions.id', '=', 'segments.revision_id')
                ->where('user_id', $user)->distinct()->pluck('lesson_id')->flip();
            $scale = ($profile['target'] ?? 120) / 120 * 60000;
            $limits = [
                'it' => 45 * $scale * ($profile['mix_it'] ?? 50) / 100,
                'office' => 45 * $scale * ($profile['mix_office'] ?? 30) / 100,
                'life' => 45 * $scale * ($profile['mix_life'] ?? 20) / 100,
                'conversation' => 30 * $scale, 'review' => 25 * $scale, 'recall' => 20 * $scale,
            ];
            $labels = [
                'it' => 'Bài mới · IT', 'office' => 'Bài mới · Văn phòng', 'life' => 'Bài mới · Đời sống',
                'conversation' => 'Hội thoại', 'review' => 'Ôn tập', 'recall' => 'Luyện phản xạ',
            ];
            DB::table('daily_plans')->where(['user_id' => $user, 'day' => $day])->delete();
            $position = 0;
            foreach ($ready as $lesson) {
                $group = in_array($lesson->id, $dueLessons) ? 'review' : $lesson->category;
                if ($seen->has($lesson->id) && in_array($group, ['it', 'office', 'life'], true)) {
                    $group = 'review';
                }
                if (($limits[$group] ?? 0) <= 0) {
                    continue;
                }
                $limits[$group] -= $lesson->duration;
                DB::table('daily_plans')->insert(['user_id' => $user, 'day' => $day, 'lesson_id' => $lesson->id,
                    'position' => $position++, 'activity' => $labels[$group], 'duration' => $lesson->duration]);
            }
        });

        return back()->with('notice', 'Đã cập nhật kế hoạch nghe hôm nay.');
    }

    private function day(Request $request): CarbonImmutable
    {
        $profile = json_decode($request->user()->preferences ?? '{}', true);

        return CarbonImmutable::today($profile['timezone'] ?? 'Asia/Ho_Chi_Minh');
    }
}
