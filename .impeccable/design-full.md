---
name: English Companion
description: Không gian luyện nghe dành cho người đi làm
colors:
  primary: "#14634f"
  canvas: "#f5f6f1"
  surface: "#ffffff"
  text: "#182923"
  muted: "#53665d"
  forest: "#143e33"
  dark-canvas: "#121d19"
  dark-text: "#ecf4ee"
  signal: "#a5e8c7"
  resume-action: "#d0f1dd"
  resume-action-ink: "#173b2e"
typography:
  body:
    fontFamily: "Segoe UI, system-ui, sans-serif"
    fontSize: "15px"
    lineHeight: 1.55
  heading:
    fontFamily: "Segoe UI, system-ui, sans-serif"
    fontSize: "clamp(1.7rem, 3vw, 2.25rem)"
    lineHeight: 1.25
  section:
    fontSize: "1.18rem"
  metadata:
    fontSize: ".875rem"
  caption:
    fontSize: ".8rem"
  resume:
    fontSize: "clamp(1.27rem, 2vw, 1.7rem)"
  goal:
    fontSize: "2.3rem"
  goal-mobile:
    fontSize: "1.85rem"
spacing:
  compact: "8px"
  control: "12px"
  section: "24px"
rounded:
  control: "7px"
  panel: "13px"
---

## Overview

Bề mặt sáng trung tính, điểm nhấn xanh rừng và một vùng nghe tiếp có độ tương phản cao. Vệt tín hiệu trong vùng nghe nhận diện chức năng audio. Mọi trang dùng cùng shell để giữ trình phát khi đổi nội dung chính.

## Colors

Màu ngữ nghĩa tập trung trong `public/companion.css`. `--accent` và `--accent-ink` tạo cặp nút chính. `--muted` dùng cho metadata, `--active` cho lựa chọn và cue hiện tại, `--danger-bg` và `--danger` cho lỗi. Chủ đề theo hệ điều hành trước khi learner chọn thủ công. Lựa chọn lưu theo trình duyệt.

## Typography

Segoe UI hỗ trợ dấu tiếng Việt và phù hợp các biểu mẫu có mật độ cao. Heading dùng 1,7–2,25 rem, tiêu đề phần 1,18 rem. Metadata dùng 0,875 rem, thời lượng và số liệu dùng chữ số tabular. Nội dung tiếng Anh có thuộc tính ngôn ngữ ở nơi có dữ liệu ngôn ngữ.

## Layout

Desktop có rail điều hướng, nội dung và player cố định. Dashboard đặt nghe tiếp cạnh mục tiêu, rồi đến kế hoạch và hoạt động. Dưới 950 px rail thu thành đầu trang mở theo yêu cầu. Dưới 655 px player xếp hai tầng, chuyển nút chuyển bài vào tùy chọn. Thanh phát giữ phần cao cố định đủ cho thao tác âm thanh và không che đoạn cuối trang.

## Elevation & Depth

Các bề mặt phân cách bằng đường viền. Bóng đổ dùng cho bảng điều khiển nổi, menu mobile và hộp thoại.

## Shapes

Nút và biểu mẫu dùng góc 7 px, vùng nội dung 13 px. Icon theo nét đều của Blade component `ui-icon`. Nút chính và nút phụ phân cấp bằng nền và viền.

## Components

- Sidebar, player và dashboard là các partial Blade trong `resources/views/learning`.
- `page-head`, `section-head`, `list-row`, `list-surface`, `filter-bar`, `stack` và `form-field-grid` tổ chức nội dung dùng chung.
- `flash` hiển thị lỗi và kết quả biểu mẫu. Player có live region riêng cho tải, lỗi, mất mạng và hàng đợi. Trạng thái đồng bộ hiển thị cạnh phân đoạn.
- Dialog xác nhận dùng phần tử HTML `dialog`, nút hủy nhận focus đầu tiên và Escape dùng hành vi gốc.
- Hàng đợi và transcript có liên kết ARIA với nút mở, nút đóng trong panel và hoàn focus khi dùng Escape.
- Thống kê giữ số liệu thật, tách trạng thái chưa có lượt nghe khỏi biểu đồ có dữ liệu.

## Do's and Don'ts

- Ưu tiên một hành động nghe rõ ràng. Hiển thị tên bài và mốc thời gian khi có phiên đã lưu.
- Giữ cùng phần tử audio qua đi lại giữa các trang. Nghe thử trong Studio là thao tác biên tập riêng.
- Dùng thanh tiến độ cho số liệu định lượng. Phân biệt đã nghe xong với mức ghi nhớ khi đánh giá.

