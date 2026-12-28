<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ScriptDrafts
{
    public function create(array $script): int
    {
        $data = Validator::make($script, [
            'week_id' => 'required|integer|exists:weeks,id', 'day' => 'required|integer|between:1,7',
            'title' => 'required|string|max:180', 'objective' => 'required|string|max:2000',
            'category' => 'required|in:it,office,life,conversation,review,recall',
            'segments' => 'required|array|list|min:1|max:200',
            'segments.*' => 'required|array:type,language,spoken,translation,pause',
            'segments.*.type' => 'required|in:intro,sentence,explanation,dialogue,recall_question,silence,recall_answer',
            'segments.*.language' => 'required|in:vi-VN,en-US,en-GB',
            'segments.*.spoken' => 'nullable|required_unless:segments.*.type,silence|string|max:4000',
            'segments.*.translation' => 'nullable|string|max:4000',
            'segments.*.pause' => 'nullable|required_if:segments.*.type,silence|integer|between:1000,30000',
        ])->validate();

        return DB::transaction(function () use ($data) {
            $segments = $data['segments'];
            unset($data['segments']);
            $lesson = DB::table('lessons')->insertGetId($data);
            $revision = DB::table('revisions')->insertGetId(['lesson_id' => $lesson]);
            foreach ($segments as $index => $segment) {
                $pause = $segment['pause'] ?? null;
                unset($segment['pause']);
                $segment['spoken'] ??= '';
                $segment['silence_ms'] = $segment['type'] === 'silence' ? $pause : null;
                DB::table('segments')->insert($segment + ['position' => $index + 1, 'revision_id' => $revision]);
            }

            return $revision;
        });
    }
}
