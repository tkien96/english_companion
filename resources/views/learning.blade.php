<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><title>{{ ['dashboard'=>'Tổng quan','library'=>'Thư viện bài học','lesson'=>$lesson->title ?? 'Bài học','roadmap'=>'Lộ trình','knowledge'=>'Từ vựng và cấu trúc','review'=>'Ôn tập','analytics'=>'Thống kê','settings'=>'Cài đặt','studio'=>'Lesson Studio','curriculum'=>'Quản lý lộ trình','vocabulary'=>'Quản lý từ vựng'][$page] }} · English Companion</title>
@if(is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
@vite(['public/companion.css', 'public/player.js'])
@else
<link rel="stylesheet" href="/companion.css"><script type="module" src="/player.js"></script>
@endif
<script>try { const theme = localStorage.getItem('companion:theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch {} </script>
</head>
<body data-user="{{ auth()->id() }}" data-preferences="{{ auth()->user()->preferences ?? '{}' }}">
@include('learning.navigation')
<main id="content" tabindex="-1">
@if(session('notice'))<p class="flash" role="status">{{ session('notice') }}</p>@endif
@foreach($errors->all() as $error)<p class="flash error" role="alert">{{ $error }}</p>@endforeach
@if($page === 'dashboard')
@include('learning.dashboard')
@elseif($page === 'library')
<h1>Thư viện bài học</h1><form action="/lessons" method="get" class="filter-bar">
<label>Tìm bài <input name="q" value="{{ request('q') }}"></label>
<label>Nhóm <select name="category"><option value="">Tất cả</option>
@foreach(['it'=>'IT','office'=>'Văn phòng','life'=>'Đời sống','conversation'=>'Hội thoại','review'=>'Ôn tập','recall'=>'Luyện phản xạ'] as $key=>$label)
<option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>@endforeach
</select></label><label>Audio <select name="audio"><option value="">Tất cả</option>
<option value="ready" @selected(request('audio') === 'ready')>Sẵn sàng</option>
<option value="missing" @selected(request('audio') === 'missing')>Chưa có audio</option>
</select></label>
<label class="check"><input type="checkbox" name="saved" value="1" @checked(request('saved'))> Đã lưu</label><button>Tìm</button></form>
<section class="list-surface" aria-label="Kết quả tìm kiếm">
@forelse($lessons as $lesson)
<article class="lesson-row"><div><h2><a href="/lessons/{{ $lesson->id }}">{{ $lesson->title }}</a></h2><p>{{ $lesson->objective }}</p><small>Tuần {{ $lesson->week_id }} · Ngày {{ $lesson->day }}</small></div>
<span class="lesson-meta">{{ $lesson->duration ? number_format($lesson->duration / 60000, 1).' phút' : 'Chưa có audio' }}</span></article>
@empty<div class="card empty-state"><strong>Không có bài phù hợp</strong><a href="/lessons">Bỏ bộ lọc</a></div>@endforelse
</section>
{{ $lessons->links() }}
@elseif($page === 'roadmap')
<h1>Lộ trình {{ $weeks->count() }} tuần</h1>
<div class="week-list">
@foreach($weeks as $week)
<details class="week-panel" id="week-{{ $week->id }}" @if($loop->first) open @endif>
<summary>Tuần {{ $week->id }} · {{ $week->title }}</summary>
<p class="week-info">{{ $week->objective }}</p>
@include('roadmap-production', ['day' => null])
@foreach($days[$week->id] ?? [] as $day)
<div class="day-row"><strong>Ngày {{ $day->number }}</strong><div><p>{{ $day->description }}</p>
@foreach(($lessons[$week->id] ?? collect())->where('day', $day->number) as $lesson)
<div><a href="/lessons/{{ $lesson->id }}">{{ $lesson->title }}</a> <small>{{ ($roadmapCoverage[$lesson->id] ?? 0) >= 95 ? 'Đã nghe xong' : (($roadmapCoverage[$lesson->id] ?? 0) > 0 ? 'Đang nghe' : 'Chưa nghe') }}</small></div>
@endforeach
@include('roadmap-production')
</div></div>
@endforeach</details>@endforeach
</div>
@elseif($page === 'lesson')
<header class="lesson-head"><a class="breadcrumb" href="/lessons">← Thư viện</a><h1>{{ $lesson->title }}</h1><p>{{ $lesson->objective }}</p>
@if($ready)
<p>Đã nghe {{ $coverage }}% nội dung. @if($coverage >= 95) Đã nghe xong bài. @endif</p>
<div class="row lesson-actions"><button class="primary" data-play="{{ $lesson->id }}">Phát từ đầu</button>@if($lesson->category === "conversation" && $segments->contains(fn ($segment) => str_starts_with($segment->language, "en-")))<button data-play="{{ $lesson->id }}" data-play-mode="english">Nghe tiếng Anh</button>@endif
<button data-add="{{ $lesson->id }}">Thêm vào hàng đợi</button><span>{{ number_format($segments->sum('duration') / 60000, 1) }} phút</span></div>
@else <p class="card">Chưa có audio</p> @endif
@if(!$lesson->archived_at)
<form method="post" action="/lessons/{{ $lesson->id }}/favorite">@csrf
<button name="save" value="{{ $favorite ? 0 : 1 }}">{{ $favorite ? 'Bỏ yêu thích' : 'Lưu bài yêu thích' }}</button></form>
@endif
</header>
<details class="card transcript-sheet" open data-lesson-transcript>
<summary>Bản chép lời song ngữ</summary>
@forelse($segments as $segment)<article class="transcript-row" data-cue="{{ $segment->id }}">
<span class="cue-number">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
<div>@if($segment->type === 'silence')<p>{{ str_starts_with($segments->get($loop->index - 1)?->language ?? '', 'en-') ? 'Khoảng lặng để nói theo' : 'Khoảng nghỉ để nghĩ câu trả lời' }}</p>
@else <strong lang="{{ $segment->language }}">{{ $segment->spoken }}</strong>@if($segment->translation && ! str_ends_with($segments->get($loop->index + 1)?->spoken ?? '', $segment->translation))<p lang="vi">{{ $segment->translation }}</p>@endif @endif</div>
</article>@empty<div class="empty-state"><p>Transcript đang được chuẩn bị.</p></div>@endforelse
</details>
@elseif(in_array($page, ['knowledge','review']))
@include('review-pages')
@elseif(in_array($page, ['curriculum','vocabulary']))
@include('curriculum')
@elseif($page === 'analytics')
@include('analytics')
@elseif($page === 'settings')
<h1>Cài đặt</h1><div class="form-sections"><form method="post" action="/settings" class="card form-field-grid">@csrf<h2>Hồ sơ và tùy chọn học</h2>
<label>Tên <input name="name" value="{{ auth()->user()->name }}" required></label>
<label>Nghề nghiệp <input name="occupation" value="{{ $settings['occupation'] }}"></label>
<label>Lĩnh vực <input name="industry" value="{{ $settings['industry'] }}"></label>
<label>Mức khởi điểm <select name="level">@foreach(['beginner'=>'Cơ bản','intermediate'=>'Trung cấp','advanced'=>'Nâng cao'] as $key=>$label)
<option value="{{ $key }}" @selected($settings['level'] === $key)>{{ $label }}</option>@endforeach</select></label>
<label>Mục tiêu phút/ngày <input type="number" name="target" min="1" max="1440" value="{{ $settings['target'] }}" required></label>
<label>Múi giờ <input name="timezone" value="{{ $settings['timezone'] }}" required></label>
<label>Giọng đọc ưu tiên <select name="voice">@foreach(['en-US','en-GB','en-AU'] as $voice)<option @selected($settings['voice'] === $voice)>{{ $voice }}</option>@endforeach</select></label>
<label>Tốc độ <select name="speed">@foreach([0.75,1,1.25,1.5,2] as $rate)<option @selected($settings['speed'] == $rate)>{{ $rate }}</option>@endforeach</select></label>
<label>Khoảng nghỉ luyện phản xạ (ms) <input type="number" name="recall_pause" min="1000" max="30000" value="{{ $settings['recall_pause'] }}"></label>
<label class="full-field"><input type="checkbox" name="auto_next" value="1" @checked($settings['auto_next'])> Tự động chuyển bài</label>
<fieldset><legend>Phân bổ bài mới theo chủ đề (%)</legend><div class="row">
<label>IT <input name="mix_it" type="number" min="0" max="100" value="{{ $settings['mix_it'] }}" required></label>
<label>Văn phòng <input name="mix_office" type="number" min="0" max="100" value="{{ $settings['mix_office'] }}" required></label>
<label>Đời sống <input name="mix_life" type="number" min="0" max="100" value="{{ $settings['mix_life'] }}" required></label>
</div></fieldset>
<label class="full-field">Khoảng ôn theo bậc (ngày, cách nhau bằng dấu phẩy)
<input name="review_intervals" value="{{ implode(', ', $settings['review_intervals']) }}"></label>
<button class="primary">Lưu cài đặt</button></form>
<form class="card stack" method="post" action="/settings/password">@csrf<h2>Đổi mật khẩu</h2>
<label>Mật khẩu hiện tại <input name="current_password" type="password" autocomplete="current-password" required></label>
<label>Mật khẩu mới <input name="password" type="password" autocomplete="new-password" minlength="12" required></label>
<label>Nhập lại mật khẩu mới <input name="password_confirmation" type="password" autocomplete="new-password" required></label>
<button>Đổi mật khẩu</button></form></div>
@elseif($page === 'studio')
<header class="page-head"><h1>Lesson Studio</h1><p><a href="/studio/curriculum">Quản lý lộ trình</a> · <a href="/studio/vocabulary">Quản lý từ vựng</a></p></header>
<div class="studio-grid"><section aria-label="Phiên bản bài học"><h2>Phiên bản bài học</h2>
@foreach($revisions as $revision)<details class="card studio-revision" @if($loop->first && !$revision->published_at) open @endif>
<summary>{{ $revision->title }} · #{{ $revision->id }} · {{ $revision->published_at ? 'Đã phát hành transcript' : 'Bản nháp' }}</summary>
<div class="revision-body"><form method="post" action="/studio/lessons/{{ $revision->lesson_id }}/archive" data-confirm="Đổi trạng thái hiển thị bài này?">@csrf
<button name="archive" value="{{ $revision->archived_at ? 0 : 1 }}">{{ $revision->archived_at ? 'Đưa lại vào thư viện' : 'Lưu trữ bài' }}</button></form>
<details><summary>Thông tin bài</summary><form class="stack" method="post" action="/studio/lessons/{{ $revision->lesson_id }}">@csrf
<label>Tên bài <input name="title" value="{{ $revision->title }}" required maxlength="180"></label>
<label>Mục tiêu <textarea name="objective" required maxlength="2000">{{ $revision->objective }}</textarea></label>
<div class="row"><label>Tuần <select name="week_id">@foreach($weeks as $week)<option value="{{ $week->id }}" @selected($week->id === $revision->week_id)>{{ $week->id }}</option>@endforeach</select></label>
<label>Ngày <input type="number" name="day" value="{{ $revision->day }}" min="1" max="7" required></label>
<label>Nhóm <select name="category">@foreach(['it'=>'IT','office'=>'Văn phòng','life'=>'Đời sống','conversation'=>'Hội thoại','review'=>'Ôn tập','recall'=>'Luyện phản xạ'] as $key=>$label)<option value="{{ $key }}" @selected($revision->category === $key)>{{ $label }}</option>@endforeach</select></label></div>
<button>Lưu thông tin bài</button></form></details>
<p><a href="/studio/{{ $revision->id }}/export" download>Tải kịch bản JSON</a></p>
@php($items = $segments[$revision->id] ?? collect())
@if($revision->published_at)
<form method="post" action="/studio/{{ $revision->id }}/draft">@csrf<button>Tạo bản nháp từ phiên bản này</button></form>
@foreach($items as $item)<p>{{ $item->position }}. {{ $item->spoken ?: 'Khoảng nghỉ' }}</p>@endforeach
@else
@foreach($items as $item)<details><summary>{{ $item->position }}. {{ $item->spoken ?: 'Khoảng nghỉ' }}</summary>
@include('segment-form', ['segment'=>$item,'next'=>1])
@include('generation-speech')
<form method="post" action="/studio/{{ $revision->id }}/segments/{{ $item->id }}/delete" data-confirm="Xóa phân đoạn khỏi bản nháp?">@csrf
<button>Xóa phân đoạn</button></form></details>@endforeach
@if($revision->reviewed_at)<p>Đã duyệt kịch bản</p>
@else <form method="post" action="/studio/{{ $revision->id }}/approve" data-confirm="Duyệt nội dung kịch bản?">@csrf<button>Duyệt kịch bản</button></form> @endif
<details><summary>Thêm phân đoạn</summary>@include('segment-form', ['segment'=>null,'next'=>($items->max('position') ?? 0)+1])</details>
<form method="post" action="/studio/{{ $revision->id }}/publish" data-confirm="Xuất bản phiên bản này?">@csrf<button class="primary">Xuất bản</button></form>
@endif</div></details>@endforeach</section><aside class="studio-tools" aria-label="Công cụ biên tập"><h2>Công cụ biên tập</h2>
<details class="card"><summary>Nhập kịch bản JSON</summary>
<form class="stack" method="post" action="/studio/import">@csrf
<label>Kịch bản <textarea name="script" required>{{ old('script') }}</textarea></label>
<button>Nhập bản nháp</button></form></details>
<details class="card"><summary>Tạo bài học</summary><form class="stack" method="post" action="/studio">@csrf<label>Tên bài <input name="title" required maxlength="180"></label>
<label>Mục tiêu <textarea name="objective" required maxlength="2000"></textarea></label>
<div class="row"><label>Tuần <select name="week_id">@foreach($weeks as $week)<option value="{{ $week->id }}">{{ $week->id }}</option>@endforeach</select></label>
<label>Ngày <input type="number" name="day" value="1" min="1" max="7" required></label>
<label>Nhóm <select name="category"><option value="it">IT</option><option value="office">Văn phòng</option><option value="life">Đời sống</option>
<option value="conversation">Hội thoại</option><option value="review">Ôn tập</option><option value="recall">Luyện phản xạ</option></select></label></div><button class="primary">Tạo bản nháp</button>
</form></details>
@include('generation-panel')
</aside></div>
@endif
</main>
@include('learning.player')
<dialog id="confirm-dialog" aria-labelledby="confirm-heading"><form method="dialog" class="stack">
<h2 id="confirm-heading"></h2><div class="row dialog-actions"><button value="cancel" autofocus>Hủy</button><button class="primary" value="confirm">Xác nhận</button></div>
</form></dialog>
</body></html>


