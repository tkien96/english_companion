<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoadmapDaysSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DB::table('weeks')->orderBy('id')->get(['id']) as $week) {
            $days = $week->id === 1 ? [
                'Giới thiệu bản thân và nghề nghiệp', 'Mô tả thói quen hằng ngày',
                'Công cụ và trách nhiệm', 'Đồng nghiệp và phòng ban', 'Giới thiệu công ty và cách phối hợp',
                'Nghe hội thoại tổng hợp', 'Ôn lại tự do',
            ] : [
                'Làm quen với chủ đề', 'Nghe mẫu câu và cách dùng', 'Đặt mẫu câu vào tình huống',
                'Nghe hội thoại theo vai', 'Luyện nhớ lại mẫu câu', 'Nghe tổng hợp', 'Ôn lại tự do',
            ];
            foreach ($days as $index => $description) {
                DB::table('roadmap_days')->insertOrIgnore([
                    'week_id' => $week->id, 'number' => $index + 1, 'description' => $description,
                ]);
            }
        }
    }
}
