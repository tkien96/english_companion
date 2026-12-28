<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KnowledgeSeeder extends Seeder
{
    public function run(): void
    {
        // Items can be renamed or removed in the studio, so an existing list is left alone.
        if (DB::table('knowledge')->exists()) {
            return;
        }
        $lesson = DB::table('lessons')->where('title', 'Introducing Yourself and Your Job')->orderBy('id')->first();
        if (! $lesson) {
            return;
        }
        $revision = DB::table('revisions')->where('lesson_id', $lesson->id)->orderBy('id')->first();
        foreach ([
            [3, 'vocabulary', 'work as', 'Làm việc với vai trò', 'I work as a tester.'],
            [5, 'vocabulary', 'work for', 'Làm việc cho một cá nhân hoặc tổ chức', 'I work for a software company.'],
            [13, 'vocabulary', 'work on', 'Đang xử lý một việc hoặc dự án', 'I’m working on fixing a database issue.'],
            [3, 'pattern', 'I work as + job title', 'Giới thiệu vai trò công việc', 'I work as a web developer.'],
            [7, 'pattern', 'My main responsibility is + V-ing', 'Mô tả trách nhiệm chính', 'My main responsibility is maintaining the CRM system.'],
            [9, 'pattern', 'I spend time + V-ing', 'Diễn tả dành thời gian làm gì', 'I spend most of my day writing code.'],
        ] as [$position, $kind, $term, $meaning, $example]) {
            $segment = DB::table('segments')->where('revision_id', $revision->id)->where('position', $position)->value('id');
            if ($segment) {
                DB::table('knowledge')->insertOrIgnore(compact('kind', 'term', 'meaning', 'example') + ['segment_id' => $segment]);
            }
        }
    }
}
