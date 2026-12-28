<form method="post" action="/studio/curriculum" class="stack week-form">@csrf
@if($week)<input type="hidden" name="id" value="{{ $week->id }}">@endif
<label>Tên tuần <input name="title" maxlength="180" value="{{ $week?->title }}" required></label>
<label>Mục tiêu <input name="objective" maxlength="255" value="{{ $week?->objective }}" required></label>
@foreach(range(1, 7) as $number)
<label>Ngày {{ $number }} <input name="days[{{ $number }}]" maxlength="255" value="{{ $descriptions[$number] ?? '' }}" required></label>
@endforeach
<div class="row"><button class="primary">{{ $week ? 'Lưu tuần '.$week->id : 'Thêm tuần' }}</button></div>
</form>
