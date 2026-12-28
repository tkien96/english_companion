# Kiến trúc

## Luồng dữ liệu

~~~mermaid
erDiagram
    WEEKS ||--o{ LESSONS : groups
    LESSONS ||--o{ REVISIONS : versions
    REVISIONS ||--o{ SEGMENTS : contains
    USERS ||--o| PLAYBACK : resumes
    USERS ||--o{ COVERAGE : records
    SEGMENTS ||--o{ COVERAGE : measures
    USERS ||--o{ LISTENING_DAYS : aggregates
    USERS ||--o{ LISTENING_GROUPS : aggregates
    USERS ||--o{ LISTENING_EVENTS : counts
    USERS ||--o{ QUEUE_ITEMS : orders
    USERS ||--o{ DAILY_PLANS : plans
    SEGMENTS ||--o{ KNOWLEDGE : illustrates
    USERS ||--o{ REVIEW_ITEMS : studies
    REVIEW_ITEMS ||--o{ REVIEW_ATTEMPTS : records
    USERS ||--o{ GENERATION_REQUESTS : requests
~~~

Laravel 13 với Blade và JavaScript, PDO SQLite chạy local/test. Migration, seed và PHPUnit đã chạy trên một instance MySQL 8.4.11 tạm, độc lập với dữ liệu local. Roadmap lưu mục tiêu theo tuần và ngày của bài. Bài hội thoại dùng nhóm bài và phân đoạn thoại.

## Player và đồng bộ

Shell thay nội dung `main` qua fetch và History API, giữ một HTMLAudioElement. Manifest chọn revision phát hành mới nhất. Mỗi nguồn media là một phân đoạn đã đo thời lượng. Khoảng nghỉ dùng WAV im lặng, nên pause và seek tuân theo media timeline. Range qua BinaryFileResponse và route có xác thực. Chỉ nội dung phát hành mới được chia sẻ cho learner.

Một playback token mới thay thế phiên trước. Sequence tăng dần trên token, heartbeat retry cũ bị bỏ qua. Checkpoint chạy khi tương tác và khoảng 12 giây khi phát, cộng với pagehide best-effort. Khi có token hợp lệ, đồng bộ lại vị trí đã lưu local sau lỗi mạng. Phiên cũ nhận HTTP 409 và dừng để learner quyết định có nghe tiếp tại thiết bị đó. Không áp offset revision cũ lên asset thay đổi. Tải lại chỉ chọn vị trí, không phát tự động.

Thời gian thực đo qua clock khi media tiến và có tín hiệu phát. Server giới hạn 15.000 ms mỗi event, loại phần trùng và tách theo nửa đêm địa phương. Phần đã nghe là hợp các khoảng offset theo segment, độc lập với vị trí resume. Bài đạt 95% coverage được hiển thị đã nghe xong. Mỗi lát nghe mang một mã UUID và nằm trong ledger trên thiết bị cho đến khi server xác nhận. Lát chưa gửi được đi qua `POST /listening` theo lô, không phụ thuộc token phiên. Server chỉnh lệch đồng hồ thiết bị, bỏ mã đã nhận và chỉ cộng phần thời gian chưa có trong `listening_events`. `listening_groups` lưu số phút theo ngày và nhóm bài. Thống kê thể hiện phát audio, không suy ra độ tập trung.

## Audio và review

Studio chỉ chỉnh bản nháp. Sao chép revision giữ tham chiếu audio cũ, chỉnh lời đọc có thể làm trống audio của đoạn. Mỗi upload MP3 qua MIME, hậu tố và phân tích getID3. Audio mới dùng đường dẫn UUID và không ghi đè file cũ.

Các mục ôn nằm riêng theo tài khoản và kết nối ngữ cảnh segment. Bậc mặc định -1. Chưa nhớ đặt về -1 và +1 ngày. Khó giữ bậc hoặc chuyển từ -1 lên 0. Nhớ tăng một bậc, Dễ tăng hai bậc. Dãy ngày theo bậc là 1, 3, 7, 14, 30, 60, 120, 240. Ngày đến hạn theo timezone trong profile. Lượt nghe không tạo review attempt.

## Generation

Hai contract `TextGenerationProvider` và `SpeechGenerationProvider` được bật độc lập qua service container. Text tạo draft và dùng chung validation với JSON import. Speech yêu cầu kịch bản đã duyệt, kiểm tra segment và revision trước lẫn sau khi gọi adapter rồi mới gắn file MP3. Job có retry hữu hạn, giới hạn ký tự tính theo yêu cầu trong ngày UTC và khóa theo fingerprint trong phạm vi user. Log lỗi queue chỉ chứa mã request và thông báo chung. Adapter thật cần hợp đồng API, timeout, xác thực và quota chi phí được duyệt riêng.
