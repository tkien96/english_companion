@if(auth()->user()->editor)
@php
    $key = $week->id.($day ? '-'.$day->number : '');
    $item = $day ? $production->get($key) : null;
    $open = $day ? 0 : $production->filter(fn ($item, $id) => str_starts_with($id, $week->id.'-') && in_array($item->state, ['empty', 'failed'], true))->count();
@endphp
<div data-production="{{ $key }}" class="day-production">
@if(! $day)
    @if($open && $canProduce)
    <form method="post" action="/roadmap/{{ $week->id }}/lessons">@csrf<button class="primary">Tạo kịch bản và MP3 cho {{ $open }} ngày còn trống</button></form>
    @elseif($open)<p>Chưa cài giọng đọc trên máy này nên chưa tạo được bài. Xem mục giọng đọc trong README.</p>@endif
@elseif($item)
    @if($item->state === 'queued')
    <span data-producing>Đang chờ tạo</span>
    <form method="post" action="/studio/generate/{{ $item->request }}/cancel">@csrf<button aria-label="Hủy tạo bài ngày {{ $day->number }}, tuần {{ $week->id }}">Hủy</button></form>
    @elseif($item->state === 'running')
    <span data-producing>{{ $item->total ? "Đang tạo MP3 {$item->done}/{$item->total}" : 'Đang viết kịch bản' }}</span>
    @if($item->total)<progress max="{{ $item->total }}" value="{{ $item->done }}" aria-label="Tiến độ tạo MP3 ngày {{ $day->number }}, tuần {{ $week->id }}"></progress>@endif
    @elseif($item->state === 'ready')
    <span>Đã có kịch bản và MP3</span><a class="button" href="/studio">Nghe thử</a>
    <form method="post" action="/studio/{{ $item->revision }}/publish">@csrf<button class="primary" aria-label="Xuất bản bài ngày {{ $day->number }}, tuần {{ $week->id }}">Xuất bản</button></form>
    @elseif($canProduce)
    @if($item->state === 'failed')<span>Tạo bài chưa xong</span>@endif
    <form method="post" action="/roadmap/{{ $week->id }}/lessons">@csrf<input type="hidden" name="day" value="{{ $day->number }}"><button aria-label="{{ $item->state === 'failed' ? 'Thử lại' : 'Tạo bài' }} ngày {{ $day->number }}, tuần {{ $week->id }}">{{ $item->state === 'failed' ? 'Thử lại' : 'Tạo bài' }}</button></form>
    @endif
@endif
</div>
@endif
