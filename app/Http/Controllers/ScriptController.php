<?php

namespace App\Http\Controllers;

use App\Services\ScriptDrafts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;

class ScriptController extends Controller
{
    public function import(Request $request, ScriptDrafts $drafts)
    {
        abort_unless($request->user()->editor, 403);
        $input = $request->validate(['script' => 'required|string|max:250000']);
        try {
            $script = json_decode($input['script'], true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['script' => 'JSON không hợp lệ.']);
        }
        if (! is_array($script) || array_is_list($script)) {
            throw ValidationException::withMessages(['script' => 'Kịch bản phải là một đối tượng JSON.']);
        }
        $drafts->create($script);

        return back()->with('notice', 'Đã nhập kịch bản vào bản nháp. Bổ sung audio trước khi xuất bản.');
    }

    public function export(Request $request, int $revision)
    {
        abort_unless($request->user()->editor, 403);
        $script = DB::table('revisions')->join('lessons', 'lessons.id', '=', 'revisions.lesson_id')
            ->where('revisions.id', $revision)->first(['week_id', 'day', 'title', 'objective', 'category']);
        abort_unless($script, 404);
        $script->segments = DB::table('segments')->where('revision_id', $revision)
            ->orderBy('position')->orderBy('id')->get(['type', 'language', 'spoken', 'translation', 'silence_ms'])
            ->map(function ($segment) {
                if ($segment->type === 'silence') {
                    $segment->pause = $segment->silence_ms ?? 5000;
                }
                unset($segment->silence_ms);

                return $segment;
            });

        return response()->json($script, 200, [
            'Content-Disposition' => 'attachment; filename="revision-'.$revision.'.json"',
            'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
