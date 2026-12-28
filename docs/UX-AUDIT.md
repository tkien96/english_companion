# Audit UX/UI

## Phạm vi và phương pháp

So sánh Chrome trên ứng dụng đang chạy với tài khoản editor local. Hai lượt critique độc lập xem ảnh chụp và đo giao diện. Kiểm tra tĩnh chạy Impeccable detect trên CSS và layout chính. Chrome Playwright kiểm tra những luồng tương tác cần phát audio thật.

## Trước và sau

| Mức | Vấn đề ban đầu | Thay đổi |
| --- | --- | --- |
| P1 | Nút nghe tiếp không cho biết bài hay vị trí. | Dashboard hiển thị tên bài và phân đoạn, mốc thời gian. Trạng thái trống dẫn tới bộ lọc bài có audio. |
| P1 | Thanh điều hướng và player chiếm khoảng 384 px ở 390 px, nút phân đoạn rộng khoảng 21 px. | Thu điều hướng thành menu, gom công cụ ít dùng, giữ play, tua, phân đoạn và tốc độ trong tầm tay. |
| P1 | Studio mở đầu bằng cấu hình và tạo bài, đẩy danh sách revision xuống dưới. | Revision đứng đầu cột chính. Tạo bài, nhập JSON và generation có cột công cụ riêng. Thêm preview có quyền editor. |
| P2 | Transcript chia thành nhiều thẻ đồng dạng. Màn hình thống kê trống vẽ hàng loạt thanh 0. | Transcript dạng hàng, giữ ngôn ngữ và cue hiện tại, có thể thu gọn. Analytics có trạng thái trống riêng. |
| P2 | Player chưa mô tả quan hệ nút và panel, phải duyệt qua các điều khiển trước khi tới nội dung. | Thêm `aria-controls`, focus vào panel, Escape hoàn focus. Nút media không khả dụng được vô hiệu hóa. |
| P2 | Phản hồi lưu vị trí và thay đổi giao diện khó nhận ra. | Trạng thái đồng bộ cạnh bài. Theme sáng/tối lưu theo trình duyệt. |

Critique thị giác chấm 14/40 ở bản gốc và 29/40 ở lượt đánh giá sau. Đây là điểm heuristic, không phải đánh giá chuẩn WCAG. Detector không báo mẫu vi phạm trong lượt quét baseline và lượt quét hậu kiểm của nhóm đánh giá. Kiểm tra browser vẫn cần độc lập với detector.

## Ảnh đối chiếu

- [Dashboard trước](screenshots/before-dashboard.png) · [Dashboard sau](screenshots/after-dashboard.png)
- [Mobile trước](screenshots/before-mobile.png) · [Mobile sau](screenshots/after-mobile.png)
- [Studio trước](screenshots/before-studio.png) · [Studio sau](screenshots/after-studio.png)
- [Dashboard 1280 px](screenshots/after-1280.png) · [Tablet](screenshots/after-tablet.png) · [Dark](screenshots/after-dark.png)

Các ảnh thư viện, bài học, lộ trình, từ vựng, ôn tập, thống kê và cài đặt có cặp tương ứng trong `docs/screenshots/`.

## Giới hạn

Chrome là trình duyệt đã dùng để kiểm tra. Chưa có lượt kiểm tra bằng trình đọc màn hình hoặc thiết bị iOS thật. Ảnh local dùng nội dung seed chưa có MP3. Playwright dùng MP3 kỹ thuật trên SQLite cô lập. Generation live vẫn phụ thuộc adapter được cấp quyền, như phiên bản trước.


## Kết quả xác minh

- Impeccable 4.13.21. Lượt detector cuối sau khi đồng bộ token với DESIGN.md báo 0 cảnh báo trên tệp được quét.
- Chrome kiểm tra 45 tổ hợp màn hình/viewport (9 màn hình × 5 độ rộng). Không ghi nhận tràn ngang. Ở 320 px, đầu trang và player giảm từ khoảng 488 px xuống 184 px. Nút transport chính 42×42 px.
- Text trên bề mặt sáng/tối đạt lần lượt khoảng 15,2:1 và 13,7:1 theo mẫu token đo được. Đường viền biểu mẫu được tách khỏi đường kẻ trang trí để cải thiện độ tương phản.
- PHPUnit 6 test / 86 assertions, gồm kiểm tra editor được preview và learner bị từ chối. Playwright 2 test, gồm playback liền mạch, resume, seek/speed, mobile navigation, Escape và theme lưu sau reload. Vite build thành công.
