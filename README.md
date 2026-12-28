# English Companion

Ứng dụng Laravel để luyện nghe tiếng Anh trong công việc phát triển CRM, văn phòng và đời sống. Giao diện tiếng Việt, có transcript song ngữ và trình phát chung.

## Chạy local

Yêu cầu PHP 8.3 trở lên với PDO SQLite hoặc PDO MySQL, Composer 2 và Node.js 20.19+ hoặc 22.12+. Workspace này dùng PHP 8.4.28, Laravel 13 và SQLite. Trên Windows, chạy các lệnh sau trong PowerShell.

~~~powershell
# Chỉ cần nếu PATH đang trỏ đến PHP cũ của XAMPP
$env:Path = "C:\php84;$env:Path"
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite
php artisan migrate --seed
php artisan companion:user kien@example.test --editor
npm ci
npm run build
php artisan serve
~~~

Mở http://127.0.0.1:8000 và đăng nhập bằng mật khẩu vừa nhập trong CLI. Bỏ tùy chọn `--editor` để tạo tài khoản chỉ học. Chạy `migrate --seed` khi cập nhật ứng dụng. Với MySQL, tạo một database riêng rồi sửa `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` và `DB_PASSWORD` trước khi migrate.

## Đưa bài lên để nghe

1. Mở **Lesson Studio**. Tạo bản nháp hoặc sao chép một trong ba transcript mẫu.
2. Mở từng phân đoạn để nhập lời đọc, sửa bản dịch, đặt thứ tự và tải MP3 hợp pháp. Mỗi file tối đa 20 MB. Tăng `upload_max_filesize` và `post_max_size` trong PHP nếu cần file lớn hơn giới hạn của PHP.
3. Chọn **Khoảng nghỉ** và đặt 1.000–30.000 ms cho đoạn luyện phản xạ. Ứng dụng sinh WAV im lặng cục bộ khi lưu phân đoạn.
4. Xuất bản khi mỗi phân đoạn đã có audio hợp lệ. Mở bài trong thư viện và bấm **Phát từ đầu** hoặc **Thêm vào hàng đợi**.

Các bài mẫu chỉ có transcript. `tests/fixtures/silence.mp3` là MP3 im lặng khoảng 14 giây do bộ mã hóa LAME tạo cho kiểm thử, không dùng làm audio học. File audio nằm dưới `storage/app/private/audio`; không cần tạo public storage link.

## Nhập và xuất JSON

Studio nhận một đối tượng JSON với vị trí phân đoạn theo thứ tự mảng. Ví dụ tối giản:

~~~json
{
  "week_id": 1,
  "day": 1,
  "title": "Introducing your role",
  "objective": "Giới thiệu nghề nghiệp",
  "category": "it",
  "segments": [
    {"type":"sentence","language":"en-US","spoken":"I work as a web developer.","translation":"Tôi làm lập trình viên web."},
    {"type":"silence","language":"vi-VN","pause":5000}
  ]
}
~~~

Bản nhập luôn là bản nháp. JSON xuất chứa kịch bản và cấu hình khoảng nghỉ. MP3 vẫn lưu riêng.

## Tạo bài từ Lộ trình

Editor mở trang Lộ trình và bấm “Tạo bài” ở một ngày, hoặc nút đầu tuần để tạo mọi ngày còn trống. Ứng dụng ghép kịch bản từ `resources/scripts/roadmap.txt`, tạo MP3 bằng Piper ngay trên máy rồi để bài ở dạng nháp chờ xuất bản. Tiến trình nền tự khởi động, không cần chạy queue worker. Nếu bị ngắt, mở lại trang Lộ trình để làm tiếp phần còn thiếu.

Nội dung có sẵn cho tuần 1 đến 12. Đổi tên tuần hoặc mô tả ngày không làm đổi các câu trong kịch bản, cần sửa cả `roadmap.txt`. Tuần thêm mới chưa có nội dung nên không có nút.

Cài giọng đọc một lần. Mỗi giọng gồm file `.onnx` và `.onnx.json`, tải từ kho `rhasspy/piper-voices`: `vi_VN-vais1000-medium`, `en_US-hfc_female-medium`, `en_US-ryan-medium`. Kiểm tra giấy phép từng giọng trước khi dùng thương mại.

~~~powershell
python -m venv storage/app/private/tts/venv
storage/app/private/tts/venv/Scripts/python -m pip install -r tools/speech/requirements.txt
~~~

Đặt giọng vào `storage/app/private/tts/voices`, hoặc chỉ đường dẫn khác bằng `COMPANION_SPEECH_PYTHON` và `COMPANION_SPEECH_VOICES`.

## Kiểm thử

~~~powershell
php artisan test
npm run build
npx playwright test
~~~

PHPUnit dùng SQLite trong bộ nhớ. Playwright dùng Chrome đã cài trên máy và tạo database, thư mục audio tạm riêng. Có thể đặt `COMPANION_PHP`, `COMPANION_BROWSER_CHANNEL` (ví dụ `msedge`) hoặc `COMPANION_TEST_PORT` nếu cần.

Kiểm thử MySQL 8.4 trên Windows bằng instance tạm và database mới. Script huỷ instance và thư mục tạm sau khi chạy.

~~~powershell
./tests/mysql-check.ps1 -MySqlHome C:/mysql84/mysql-8.4.11-winx64 -PhpExe C:/php84/php.exe
~~~

## Vận hành

- Document root trỏ tới `public/`. Đặt `APP_DEBUG=false`, cấu hình HTTPS, session cookie bảo mật và giữ `.env` tại server.
- Sao lưu database và toàn bộ `storage/app/private/audio` cùng một mốc. Với SQLite, dùng snapshot nhất quán hoặc dừng ghi trước khi chép database. Kiểm thử khôi phục tại môi trường riêng.
- Giữ audio của revision cũ để bảo toàn lịch sử. Chỉ dọn file sau khi kiểm tra toàn bộ tham chiếu `segments.path` và backup. Theo dõi dung lượng upload và log ứng dụng.
- Text và speech có hai contract riêng. Chỉ bật khi có adapter được cấu hình và được phép gọi. Cấu hình giới hạn ký tự ngày UTC bằng `COMPANION_DAILY_GENERATION_CHARACTERS`. Giới hạn phía nhà cung cấp và ngân sách tính phí phải được cấu hình tại nhà cung cấp.
- Nếu bật generation, chạy `php artisan queue:work --timeout=45` với clock UTC và queue database có `retry_after` lớn hơn timeout. Dùng bộ giám sát tiến trình để restart worker. Các yêu cầu ôn và kế hoạch hiện xử lý theo lượt truy cập nên không cần tác vụ scheduler định kỳ.

Chi tiết kiến trúc và phạm vi còn lại nằm trong [docs/HANDOFF.md](docs/HANDOFF.md).
