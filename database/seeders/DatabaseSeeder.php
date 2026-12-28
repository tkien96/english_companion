<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // Weeks and lessons can be renamed or removed in the studio, so an existing roadmap is left alone.
            if (DB::table('weeks')->exists()) {
                return;
            }
            $weeks = [
                ['Introducing yourself and your job', 'Giới thiệu bản thân, nghề nghiệp và trách nhiệm.'],
                ['Daily developer routine', 'Mô tả thói quen, công cụ và kế hoạch làm việc.'],
                ['Asking and clarifying', 'Đặt câu hỏi, xác nhận và yêu cầu nhắc lại.'],
                ['Workplace communication', 'Nhờ hỗ trợ và phản hồi với đồng nghiệp.'],
                ['Requirements and CRM workflows', 'Mô tả quy trình và xác nhận phạm vi.'],
                ['Debugging and problem solving', 'Mô tả lỗi, nguyên nhân và cách xử lý.'],
                ['Status updates and deadlines', 'Báo cáo tiến độ, trở ngại và thời hạn.'],
                ['CRM and electronics distribution', 'Trao đổi về báo giá, đơn hàng và tồn kho.'],
                ['Meetings and presentations', 'Nêu ý kiến, tóm tắt và xác nhận nhiệm vụ.'],
                ['Technical discussions', 'Trao đổi về API, kiểm thử và triển khai.'],
                ['Negotiation and disagreements', 'Làm rõ ưu tiên và thương lượng thời hạn.'],
                ['Real-world simulations', 'Mô phỏng tình huống và tổng ôn.'],
            ];
            foreach ($weeks as $index => [$title, $objective]) {
                DB::table('weeks')->insertOrIgnore(['id' => $index + 1, 'title' => $title, 'objective' => $objective]);
            }
            $this->lesson('Introducing Yourself and Your Job', 'Giới thiệu bản thân và trách nhiệm trong nhóm CRM.', 'it', [
                ["Hi, I'm Kiên. Nice to meet you.", 'Chào bạn, mình là Kiên. Rất vui được gặp bạn.', 'Dùng Hi, I’m rồi nói tên. Ví dụ: Hi, I’m Alex.'],
                ['I work as a web developer.', 'Tôi làm lập trình viên web.', 'Work as đi với chức danh. Ví dụ: I work as a tester.'],
                ['I work for an electronics distribution company.', 'Tôi làm cho một công ty phân phối linh kiện điện tử.', 'Work for đi với tổ chức. Ví dụ: I work for a software company.'],
                ['My main responsibility is developing and maintaining our CRM system.', 'Trách nhiệm chính của tôi là phát triển và bảo trì hệ thống CRM.', 'Sau My main responsibility is, dùng động từ đuôi ing để nêu công việc.'],
                ['I spend most of my day working on a computer.', 'Tôi dành phần lớn thời gian trong ngày làm việc trên máy tính.', 'Spend time doing something diễn tả dành thời gian làm gì.'],
                ['I usually write code, fix bugs, and develop new features.', 'Tôi thường viết mã, sửa lỗi và phát triển tính năng mới.', 'Usually đứng trước động từ chính để nói thói quen.'],
                ["I'm currently working on a new feature.", 'Tôi đang phát triển một tính năng mới.', 'Work on nghĩa là xử lý một việc. Ví dụ: I’m working on fixing a database issue.'],
                ['I want to improve my English so I can communicate better at work.', 'Tôi muốn cải thiện tiếng Anh để giao tiếp tốt hơn ở chỗ làm.', 'So I can nêu mục đích. Ví dụ: I take notes so I can remember the details.'],
                ['Alex: What do you do? Kiên: I work as a web developer.', 'Alex hỏi Kiên làm nghề gì. Kiên trả lời mình làm lập trình viên web.', 'What do you do? là cách hỏi nghề nghiệp tự nhiên.'],
            ], 'Hãy nói: Tôi đang xử lý một vấn đề về cơ sở dữ liệu.', "I'm working on fixing a database issue.");
            $this->lesson('My Daily Work Routine', 'Mô tả thói quen và công việc trong ngày.', 'office', [
                ['I start my day by checking my messages.', 'Tôi bắt đầu ngày làm việc bằng cách kiểm tra tin nhắn.', 'Start by + động từ đuôi ing. Ví dụ: I start by reviewing yesterday’s notes.'],
                ['I review the new requests before our stand-up.', 'Tôi xem yêu cầu mới trước buổi họp nhanh.', 'Stand-up là buổi họp cập nhật ngắn. Ví dụ: Let’s discuss it after the stand-up.'],
                ['I usually fix bugs in the morning.', 'Tôi thường sửa lỗi vào buổi sáng.', 'Dùng hiện tại đơn cho thói quen. Ví dụ: I usually test my changes in the afternoon.'],
                ["Mai: What's on your list today? Kiên: I'll review the CRM update.", 'Mai hỏi hôm nay Kiên có việc gì. Kiên sẽ xem lại bản cập nhật CRM.', 'What’s on your list today? hỏi về kế hoạch trong ngày.'],
            ], 'Hãy nói: Tôi bắt đầu bằng việc xem lại yêu cầu.', 'I start by reviewing the requests.');
            $this->lesson('Workplace Conversation', 'Ôn work as, work for và work on qua hội thoại.', 'conversation', [
                ['Mai: What do you do? Kiên: I work as a web developer.', 'Mai hỏi về nghề nghiệp. Kiên trả lời mình là lập trình viên web.', 'Work as dùng để giới thiệu vai trò. Ví dụ: I work as an analyst.'],
                ['Mai: Who do you work for? Kiên: I work for a distributor.', 'Mai hỏi Kiên làm việc cho ai. Kiên làm cho một nhà phân phối.', 'Work for đi với người hoặc tổ chức. Distributor nghĩa là nhà phân phối.'],
                ["Mai: What are you working on? Kiên: I'm working on a sales report.", 'Mai hỏi Kiên đang làm gì. Kiên đang làm báo cáo bán hàng.', 'Work on đi với việc hoặc dự án. Ví dụ: I’m working on the inventory screen.'],
            ], 'Hãy nói: Tôi làm cho một nhà phân phối và đang làm báo cáo bán hàng.', "I work for a distributor, and I'm working on a sales report.");
        });
        $this->call([KnowledgeSeeder::class, RoadmapDaysSeeder::class]);
    }

    private function lesson(string $title, string $objective, string $category, array $pairs, string $question, string $answer): void
    {
        if (DB::table('lessons')->where('title', $title)->where('week_id', 1)->exists()) {
            return;
        }
        $lesson = DB::table('lessons')->insertGetId(compact('title', 'objective', 'category') + ['week_id' => 1, 'day' => 1]);
        $revision = DB::table('revisions')->insertGetId(['lesson_id' => $lesson, 'published_at' => now()]);
        $segments = [];
        foreach ($pairs as [$english, $vietnamese, $explanation]) {
            $segments[] = [$category === 'conversation' ? 'dialogue' : 'sentence', 'en-US', $english, $vietnamese];
            $segments[] = ['explanation', 'vi-VN', $explanation, null];
        }
        $segments[] = ['recall_question', 'vi-VN', $question, null];
        $segments[] = ['silence', 'vi-VN', '', null];
        $segments[] = ['recall_answer', 'en-US', $answer, null];
        foreach ($segments as $index => [$type, $language, $spoken, $translation]) {
            DB::table('segments')->insert(compact('type', 'language', 'spoken', 'translation') +
                ['revision_id' => $revision, 'position' => $index + 1]);
        }
    }
}
