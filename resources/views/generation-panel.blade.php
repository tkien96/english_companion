<section class="card">
<h2>Tạo nội dung bằng dịch vụ đã cấu hình</h2>
@if(!app()->bound(App\Contracts\TextGenerationProvider::class) && !app()->bound(App\Contracts\SpeechGenerationProvider::class))
<p>Chưa cấu hình dịch vụ tạo nội dung. Bạn có thể nhập JSON và tải MP3 trong Lesson Studio.</p>
@endif
@if(app()->bound(App\Contracts\TextGenerationProvider::class))
<details><summary>Tạo kịch bản nháp</summary>
<form method="post" action="/studio/generate/text" class="stack">@csrf
<label>Chủ đề <input name="topic" required maxlength="300"></label>
<label>Mục tiêu <textarea name="objective" required maxlength="1000"></textarea></label>
<label>Yêu cầu bổ sung <textarea name="instructions" maxlength="1500"></textarea></label>
<div class="row">
<label>Tuần <select name="week_id">@foreach($weeks as $week)<option value="{{ $week->id }}">{{ $week->id }}</option>@endforeach</select></label>
<label>Ngày <input type="number" name="day" min="1" max="7" value="1" required></label>
<label>Nhóm <select name="category"><option value="it">IT</option><option value="office">Văn phòng</option><option value="life">Đời sống</option><option value="conversation">Hội thoại</option><option value="review">Ôn tập</option><option value="recall">Luyện phản xạ</option></select></label>
<label>Mức <select name="level"><option value="beginner">Cơ bản</option><option value="intermediate">Trung cấp</option><option value="advanced">Nâng cao</option></select></label>
</div><button>Tạo kịch bản</button>
</form></details>
@endif
@if($generations->isNotEmpty())
@php($states = ['queued'=>'Trong hàng đợi','running'=>'Đang xử lý','succeeded'=>'Đã xử lý','failed'=>'Thất bại','cancelled'=>'Đã hủy','stale'=>'Bản nháp đã thay đổi'])
<ul>
@foreach($generations as $generation)
<li>#{{ $generation->id }} · {{ ['text' => 'Kịch bản', 'speech' => 'Audio', 'lesson' => 'Bài theo lộ trình'][$generation->kind] }} · {{ $states[$generation->status] }} · {{ $generation->characters }} ký tự
@if($generation->status === 'queued')
<form method="post" action="/studio/generate/{{ $generation->id }}/cancel">@csrf<button>Hủy</button></form>
@endif
</li>
@endforeach
</ul><a href="/studio">Làm mới trạng thái</a>
@endif
</section>
