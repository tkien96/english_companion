<form class="card stack" method="post" action="/studio/{{ $revision->id }}/segments" enctype="multipart/form-data">
@csrf
@if($segment)<input type="hidden" name="id" value="{{ $segment->id }}">@endif
<div class="row">
<label>Thứ tự <input type="number" name="position" min="1" max="1000" value="{{ $segment->position ?? $next }}" required></label>
<label>Loại <select name="type">
@foreach(['intro'=>'Mở đầu','sentence'=>'Mẫu câu','explanation'=>'Giải thích','dialogue'=>'Hội thoại','recall_question'=>'Câu hỏi','silence'=>'Khoảng nghỉ','recall_answer'=>'Đáp án'] as $type=>$label)
<option value="{{ $type }}" @selected(($segment->type ?? 'sentence') === $type)>{{ $label }}</option>
@endforeach</select></label>
<label>Ngôn ngữ <select name="language">@foreach(['en-US','en-GB','vi-VN'] as $language)
<option @selected(($segment->language ?? 'en-US') === $language)>{{ $language }}</option>@endforeach</select></label>
</div>
<label>Lời đọc <textarea name="spoken" maxlength="4000">{{ $segment->spoken ?? '' }}</textarea></label>
<label>Bản dịch <textarea name="translation" maxlength="4000">{{ $segment->translation ?? '' }}</textarea></label>
<div class="row"><label>MP3 <input type="file" name="audio" accept=".mp3,audio/mpeg"></label>
<label>Khoảng nghỉ (ms) <input type="number" name="pause" min="1000" max="30000" value="{{ ($segment->type ?? '') === 'silence' ? ($segment->silence_ms ?? $segment->duration ?? 5000) : 5000 }}"></label></div>
@if($segment?->path)<audio class="studio-preview" data-studio-preview controls preload="none" aria-label="Nghe thử phân đoạn" src="/studio/preview/{{ $segment->id }}"></audio>@endif
@if($segment?->duration)<small>Audio {{ number_format($segment->duration / 1000, 1) }} giây</small>@endif
<button>{{ $segment ? 'Lưu phân đoạn' : 'Thêm phân đoạn' }}</button>
</form>
