# Kế hoạch và trạng thái

| Phase | Đã thực hiện | Còn lại |
| --- | --- | --- |
| 0 · Khảo sát | Đọc đặc tả, kiểm tra workspace và toolchain, chọn Laravel 13, PHP 8.4, Blade và SQLite local. | Đã đối chiếu và đẩy mã nguồn lên nhánh `claude/english-companion-app`. Còn gộp vào `main`. |
| 1 · Audio Learning MVP | Auth/profile, roadmap 12 tuần, ba transcript, studio thủ công, MP3/Range, persistent player, queue, checkpoint, coverage và mục tiêu nghe. Kiểm thử âm thanh bằng Chrome. | Nghe duyệt audio tạo bằng Piper cho ba bài mẫu. |
| 2 · Phương pháp học | Từ vựng/cấu trúc, yêu thích, lịch ôn có đánh giá, hội thoại tiếng Anh/bản đầy đủ, kế hoạch theo ngày địa phương, tỷ lệ nhóm bài, thống kê theo thời gian và theo nhóm, CSV, nghe ôn mục đến hạn, quản lý lộ trình và từ vựng. | Nhóm bài tùy chỉnh. |
| 3 · Lesson Studio | JSON import/export, duyệt transcript, revision, queue tách text/speech, trạng thái, hủy khi chờ, retry, idempotency và hạn mức ký tự. Fake provider kiểm thử ở test. | Adapter live sau khi có cấu hình và chấp thuận, thêm ngân sách chi phí và cache tương đương xuyên phân đoạn. |
| 4 · QA và vận hành | UI desktop/mobile, build, tài liệu SQLite/MySQL, backup và worker. PHPUnit đạt 9 test và 160 assertions trên cả SQLite và MySQL 8.4.11. Playwright đạt 6 kịch bản trên Chrome và Edge. | QA trên Safari/iOS và Firefox, kiểm tra tải, quy trình khôi phục backup trên môi trường đích. PWA, ghép MP3 cả bài và tải offline là hạng mục mở rộng. |
