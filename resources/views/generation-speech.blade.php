@if(app()->bound(App\Contracts\SpeechGenerationProvider::class) && $revision->reviewed_at && $item->type !== 'silence')
<form method="post" action="/studio/generate/speech/{{ $item->id }}" class="row">
@csrf<label>Mã giọng đọc <input name="voice" required maxlength="100"></label>
<button>Tạo audio cho phân đoạn</button>
</form>
@endif
