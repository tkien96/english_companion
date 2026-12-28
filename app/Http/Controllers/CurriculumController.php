<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CurriculumController extends Controller
{
    public function roadmap(Request $request)
    {
        abort_unless($request->user()->editor, 403);

        return view('learning', ['page' => 'curriculum', 'weeks' => DB::table('weeks')->orderBy('id')->get(),
            'days' => DB::table('roadmap_days')->orderBy('number')->get()->groupBy('week_id'),
            'lessonCounts' => DB::table('lessons')->groupBy('week_id')->selectRaw('week_id, COUNT(*) as total')->pluck('total', 'week_id')]);
    }

    public function saveWeek(Request $request)
    {
        abort_unless($request->user()->editor, 403);
        $data = $request->validate([
            'id' => 'nullable|integer|exists:weeks,id', 'title' => 'required|string|max:180', 'objective' => 'required|string|max:255',
            'days' => 'required|array:1,2,3,4,5,6,7|size:7', 'days.*' => 'required|string|max:255',
        ]);
        DB::transaction(function () use ($data) {
            $week = ['title' => $data['title'], 'objective' => $data['objective']];
            if (isset($data['id'])) {
                $id = $data['id'];
                DB::table('weeks')->where('id', $id)->update($week);
            } else {
                // Week IDs double as week numbers.
                $id = (int) DB::table('weeks')->lockForUpdate()->max('id') + 1;
                DB::table('weeks')->insert($week + ['id' => $id]);
            }
            foreach ($data['days'] as $number => $description) {
                DB::table('roadmap_days')->updateOrInsert(['week_id' => $id, 'number' => $number], ['description' => $description]);
            }
        });

        return back()->with('notice', 'Đã lưu tuần học.');
    }

    public function deleteWeek(Request $request, int $week)
    {
        abort_unless($request->user()->editor, 403);
        DB::transaction(function () use ($week) {
            $last = (int) DB::table('weeks')->lockForUpdate()->max('id');
            abort_unless(DB::table('weeks')->where('id', $week)->exists(), 404);
            if ($week !== $last || $week === 1 || DB::table('lessons')->where('week_id', $week)->exists()) {
                throw ValidationException::withMessages(['week' => 'Chỉ xóa được tuần cuối cùng khi tuần đó chưa có bài học.']);
            }
            DB::table('roadmap_days')->where('week_id', $week)->delete();
            DB::table('weeks')->where('id', $week)->delete();
        });

        return back()->with('notice', 'Đã xóa tuần '.$week.'.');
    }

    public function vocabulary(Request $request)
    {
        abort_unless($request->user()->editor, 403);
        $filter = $request->validate(['q' => 'nullable|string|max:100', 'edit' => 'nullable|integer']);
        $cards = DB::table('knowledge')->join('segments', 'segments.id', '=', 'knowledge.segment_id')
            ->join('revisions', 'revisions.id', '=', 'segments.revision_id')->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')
            ->orderBy('knowledge.term');
        if (! empty($filter['q'])) {
            $term = '%'.$filter['q'].'%';
            $cards->where(fn ($query) => $query->where('term', 'like', $term)->orWhere('meaning', 'like', $term));
        }
        $editing = isset($filter['edit']) ? DB::table('knowledge')->find($filter['edit']) : null;
        abort_if(isset($filter['edit']) && ! $editing, 404);
        $latest = DB::table('revisions')->whereNotNull('published_at')->groupBy('lesson_id')->selectRaw('MAX(id)');
        $contexts = DB::table('segments')->join('revisions', 'revisions.id', '=', 'segments.revision_id')
            ->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')->where('language', 'like', 'en-%')
            ->where(fn ($query) => $query->whereIn('revision_id', $latest)->orWhere('segments.id', $editing?->segment_id))
            ->orderBy('week_id')->orderBy('lessons.id')->orderBy('position')
            ->get(['segments.id', 'spoken', 'title', 'lesson_id'])->groupBy('lesson_id');

        return view('learning', ['page' => 'vocabulary', 'editing' => $editing, 'contexts' => $contexts,
            'cards' => $cards->paginate(30, ['knowledge.*', 'lessons.title as lesson'])->withQueryString()]);
    }

    public function saveKnowledge(Request $request)
    {
        abort_unless($request->user()->editor, 403);
        $data = $request->validate([
            'id' => 'nullable|integer|exists:knowledge,id', 'kind' => 'required|in:vocabulary,pattern',
            'term' => ['required', 'string', 'max:180', Rule::unique('knowledge')->ignore($request->input('id'))],
            'meaning' => 'required|string|max:1000', 'example' => 'required|string|max:1000',
            'segment_id' => ['required', 'integer', Rule::exists('segments', 'id')->where(fn ($query) => $query
                ->whereIn('revision_id', DB::table('revisions')->whereNotNull('published_at')->select('id')))],
        ], ['term.unique' => 'Từ hoặc cấu trúc này đã có. Hãy sửa mục đang có hoặc hiện lại mục đã ẩn.']);
        $id = $data['id'] ?? null;
        unset($data['id']);
        if ($id) {
            DB::table('knowledge')->where('id', $id)->update($data);
        } else {
            DB::table('knowledge')->insert($data);
        }

        return redirect('/studio/vocabulary')->with('notice', 'Đã lưu từ vựng.');
    }

    public function removeKnowledge(Request $request, int $knowledge)
    {
        abort_unless($request->user()->editor, 403);
        $deleted = DB::transaction(function () use ($knowledge) {
            $query = DB::table('knowledge')->where('id', $knowledge);
            abort_unless((clone $query)->lockForUpdate()->first(), 404);
            // Learner review history refers to this row, so an item in use is hidden instead of deleted.
            if (DB::table('review_items')->where('knowledge_id', $knowledge)->exists()) {
                $query->update(['archived_at' => now()]);

                return false;
            }
            $query->delete();

            return true;
        });

        return back()->with('notice', $deleted ? 'Đã xóa mục.' : 'Mục đã có trong lịch ôn nên được ẩn đi. Lịch sử ôn vẫn giữ nguyên.');
    }

    public function restoreKnowledge(Request $request, int $knowledge)
    {
        abort_unless($request->user()->editor, 403);
        abort_unless(DB::table('knowledge')->where('id', $knowledge)->exists(), 404);
        DB::table('knowledge')->where('id', $knowledge)->update(['archived_at' => null]);

        return back()->with('notice', 'Đã hiện lại mục.');
    }
}
