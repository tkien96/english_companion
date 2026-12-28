# Bàn giao English Companion

## Phase 0 · Môi trường

Workspace ban đầu trống và chưa có Git checkout. Đã khởi tạo ứng dụng local. Ngày 28/12/2026 đã đọc được `tkien96/english_companion`: nhánh `main` chỉ có README. Mã nguồn ứng dụng nằm trên nhánh `claude/english-companion-app`, chờ xem lại trước khi gộp. PHP mặc định từ XAMPP là 7.4. Dùng `C:\php84\php.exe` (8.4.28), Laravel 13.49, Node 24 và Vite 7. Database mặc định là SQLite. MySQL 8.4.11 có binary riêng. Không cần FFmpeg để phát MP3 và tạo khoảng nghỉ WAV.

## Phase 1 · Audio Learning MVP

- Xác thực, đổi mật khẩu, quyền learner/editor, profile và lựa chọn playback theo tài khoản.
- Roadmap 12 tuần, 84 ngày, ba transcript mẫu và thư viện có tìm kiếm/lọc audio. Studio tạo bài, chỉnh phân đoạn, sắp xếp bằng vị trí, upload MP3 và xuất bản revision.
- Player chung giữ cùng HTMLAudioElement qua điều hướng. Hỗ trợ tua, tốc độ, âm lượng, repeat, transcript, hàng đợi, pause/resume, active recall và lỗi media. Server lưu token phiên, sequence, segment/offset, coverage và wall-clock phát.
- MP3 lưu private và stream có Range. Fixture `tests/fixtures/silence.mp3` chỉ dùng cho kiểm thử kỹ thuật. Cần nhập MP3 thật cho ba bài mẫu.
- Mã chính nằm ở `public/player.js`, `LearningController`, `PlaybackController`, `StudioController` và `resources/views/learning.blade.php`.

## Phase 2 · Phương pháp học

- Từ vựng và cấu trúc có ngữ cảnh bài gốc, lưu yêu thích, đánh giá ôn với lịch sử, bậc và ngày địa phương.
- Kế hoạch hôm nay sử dụng duration đã đo, ưu tiên bài có mục đến hạn, hỗ trợ nhóm phản xạ chuyên biệt. Bài mới chia theo tỷ lệ IT/văn phòng/đời sống chỉnh được. Có thể đưa kế hoạch vào hàng đợi thủ công. Tạo lại kế hoạch giữ nguyên lịch sử phát và hàng đợi.
- Chế độ hội thoại chọn bản đầy đủ hoặc chỉ phân đoạn tiếng Anh. Thống kê dùng cùng `listening_days` với Dashboard, có ngày/tuần/tháng và CSV. Streak tính theo mục tiêu hiện tại.
- Mã chính nằm ở `ReviewController`, `AnalyticsController`, `KnowledgeSeeder` và `RoadmapDaysSeeder`.

## Phase 3 · Lesson Studio

- JSON import/export có validation, bản nháp độc lập, duyệt transcript, clone revision và lưu trữ bài. Đường dẫn audio được giữ cho lịch sử.
- Text và speech dùng contract riêng. Job có giới hạn ký tự, fingerprint, retry, trạng thái và hủy khi chờ. Job speech kiểm tra revision đã duyệt cả trước và sau khi tạo audio để bảo toàn bản sửa mới. Dùng fake adapter trong test.
- Workflow thủ công hoạt động khi không có key. Chưa cấu hình adapter live hay đặt ngân sách tính phí tại nhà cung cấp.
- Mã chính nằm ở `ScriptController`, `GenerationController`, `GenerateLessonMaterial` và `app/Services`.

## Phase 4 · Kiểm thử và vận hành

- SQLite local đã migrate và seed. PHPUnit đạt 6 test, 84 assertions trên cả SQLite và MySQL 8.4.11. MySQL dùng instance tạm và database riêng. PHPUnit chạy SQLite bộ nhớ, kiểm tra quyền, Range, retry heartbeat, tách ngày lúc nửa đêm, lưu tua lùi, kế hoạch idempotent, lịch review, import/export và vòng đời mock generation.
- Chrome qua Playwright đạt 1 kịch bản end-to-end kiểm tra upload và phát MP3, điều hướng không đổi media instance, reload resume, resume trong browser context độc lập, pause/resume khoảng nghỉ, giao diện 390 px, tốc độ 2× và seek.
- Vite build CSS/JS thật của ứng dụng. Không có Laravel error log trong lần kiểm tra cuối. Hướng dẫn sao lưu, giữ media, cấu hình worker và sử dụng studio nằm trong README.
- Lệnh kiểm tra gồm `php artisan test`, `npm run build` và `npx playwright test`. Trên Windows có thể chạy kiểm thử MySQL 8.4 tạm bằng `tests/mysql-check.ps1`. Xem README để biết cách tạo tài khoản local và chạy ứng dụng.

## Việc còn lại

1. Nghe duyệt audio của ba bài mẫu. Database local đã có revision kèm MP3 tạo bằng Piper, công cụ nằm ở `storage/app/private/tts` và không thuộc Git. Hai giọng tiếng Anh huấn luyện từ dữ liệu CC BY-NC-SA, cần thay trước khi dùng thương mại. Gộp nhánh `claude/english-companion-app` vào `main` sau khi xem lại.
2. Nếu được duyệt dùng API thật, cấu hình adapter, ngân sách tại nhà cung cấp và chạy integration test opt-in. Cache audio hiện dựa vào fingerprint yêu cầu, chưa chia sẻ kết quả giữa các phân đoạn tương đương.
3. Kiểm tra trên Safari/iOS, Firefox và bằng trình đọc màn hình. Kiểm tra trường hợp trình duyệt chặn autoplay.
4. Sáu nhóm bài đang cố định vì gắn với cách chia kế hoạch. Muốn thêm nhóm tùy ý cần quyết định cách chia phút cho nhóm mới. PWA và MP3 cả bài là phần mở rộng.

## Đợt thiết kế lại UX/UI

- Dashboard ưu tiên bài và vị trí nghe đã lưu, bổ sung mục tiêu, kế hoạch và tiến độ lộ trình. Điều hướng mobile thu gọn. Player dùng cùng phần tử audio, có nhóm điều khiển chính/phụ, cue hiện tại, trạng thái đồng bộ và nút đóng panel hỗ trợ bàn phím.
- Thư viện, transcript, ôn tập, thống kê và biểu mẫu dùng hệ thống token sáng/tối. Studio ưu tiên revision và nghe thử draft qua route chỉ dành cho editor. Lộ trình đọc coverage đang có, không thêm migration.
- Mã giao diện nằm trong `public/companion.css`, `public/player.js`, `resources/views/learning.blade.php`, `resources/views/learning/`, `resources/views/components/ui-icon.blade.php`, `resources/views/review-pages.blade.php`, `resources/views/analytics.blade.php` và `resources/views/segment-form.blade.php`. Thay đổi server tại `LearningController.php` và `routes/web.php`.
- Impeccable 4.13.21 cài ở phạm vi dự án, không bật hook. Phiên này đã đọc skill trực tiếp. Tải lại Codex để lệnh skill tự xuất hiện. Chạy critique độc lập trước/sau và detector cuối trên giao diện, kết quả cuối 0 cảnh báo.
- Vite build đạt. PHPUnit 6 test / 86 assertions, Playwright Chrome 2 test đạt. Audit Chrome kiểm tra 9 màn hình ở 320, 390, 768, 1280 và 1440 px, không ghi nhận tràn ngang. Chế độ tối, tải lại và điều hướng bàn phím đã kiểm tra.
- Xem PRODUCT.md, DESIGN.md, docs/UX-AUDIT.md và docs/screenshots. Còn mở kiểm tra trình đọc màn hình và Safari/iOS. Đợt này không commit hoặc push.

## Đợt 28/12/2026 · Ledger offline, nghe ôn và quản lý nội dung

- Mỗi lát nghe có mã riêng, lưu ở `localStorage` trước khi gửi và chỉ bỏ khi server xác nhận. `POST /listening` nhận các lát còn lại sau khi mất mạng hoặc khi thiết bị khác đã giành phiên. `App\Services\ListeningLog` loại lát trùng và phần thời gian chồng nhau. Lát cũ hơn 30 ngày bị bỏ qua.
- Thống kê có thêm phần theo nhóm nội dung, CSV có thêm sáu cột. Số phút ghi trước đợt này hiển thị là “Chưa phân nhóm”.
- Trang Ôn tập có nút nghe các mục đến hạn, lấy câu gốc và phần giải thích liền sau từ revision mới nhất có audio.
- Studio có trang quản lý lộ trình (`/studio/curriculum`), từ vựng (`/studio/vocabulary`) và mục sửa thông tin bài. Mục từ vựng đã có người ôn sẽ được ẩn thay vì xóa.
- Seeder không ghi đè hoặc tạo lại tuần, bài và từ vựng khi database đã có dữ liệu.
- Sửa lỗi: bấm phát ngay sau khi tải trang có thể bị vị trí đã lưu ghi đè.
- Migration mới: `2026_01_01_000006`. Database local đã được migrate, bản trước đó nằm ở `storage/app/private/backups/`.
- PHPUnit 9 test / 160 assertions đạt trên SQLite và MySQL 8.4.11. Playwright 6 kịch bản đạt trên Chrome và Edge, gồm mất mạng, tự chuyển bài, lặp và nghe ôn. Năm màn hình được sửa không tràn ngang ở 320, 390, 768 và 1280 px.

## Đợt 28/12/2026 · Tạo bài từ Lộ trình

- Nút ở `/roadmap` ghi yêu cầu vào `generation_requests` với `kind = lesson`. `App\Services\LessonProduction` khởi động lệnh nền `lessons:produce`, khóa bằng `lesson-worker.lock`, làm tuần tự và tiếp tục từ phân đoạn chưa có audio.
- `RoadmapScripts` ghép kịch bản từ `resources/scripts/roadmap.txt`, nội dung soạn sẵn cho 84 ngày, không gọi AI lúc bấm. Bản dịch là phân đoạn riêng. Câu tiếng Việt không chứa cụm tiếng Anh, vì giọng Việt của Piper đọc tiếng Anh kém.
- `LocalSpeech` gọi `tools/speech/speak.py`. Bài dừng ở bản nháp, editor nghe thử rồi xuất bản.
- PHPUnit 13 test và Playwright 6 kịch bản trên Chrome đạt. Đã bấm nút thật trên bản sao dữ liệu: bài 27 phân đoạn xong sau khoảng 15 giây. Chưa có người nghe duyệt giọng đọc của 84 ngày.

## Đợt 28/12/2026 · Player liền mạch và lời dẫn

- Player tải sẵn ba đoạn kế tiếp vào bộ nhớ (`preload()` trong `public/player.js`). Khoảng lặng do tải giữa hai đoạn đo trên Chrome giảm từ khoảng 510 ms xuống dưới 120 ms.
- Thanh thời gian và nút tua tính theo cả bài. Thông báo nổi phía trên nên không làm đổi chiều cao player.
- Mỗi câu trong bài theo lộ trình có thứ tự: tiếng Anh, “Nghĩa là”, “Cách dùng”, nghe lại, khoảng lặng để nói theo. Hội thoại dùng lời dẫn “Nội dung hội thoại”.
- Bốn bài trong database local đã có revision mới theo cấu trúc này. Bản sao trước đó nằm ở `storage/app/private/backups/`.
