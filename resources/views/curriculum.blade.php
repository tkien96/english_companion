@if($page === 'curriculum')
    <header class="page-head"><a class="breadcrumb" href="/studio">← Lesson Studio</a><h1>Quản lý lộ trình</h1><p>{{ $weeks->count() }} tuần, mỗi tuần 7 ngày. <a href="/studio/vocabulary">Quản lý từ vựng</a></p></header>
    <div class="week-list">
    @foreach($weeks as $week)
        <details class="week-panel"><summary>Tuần {{ $week->id }} · {{ $week->title }} <small>{{ $lessonCounts[$week->id] ?? 0 }} bài</small></summary>
            @include('week-form', ['week' => $week, 'descriptions' => ($days[$week->id] ?? collect())->pluck('description', 'number')])
            @if($loop->last && ! $loop->first && ! ($lessonCounts[$week->id] ?? 0))
                <form method="post" action="/studio/curriculum/{{ $week->id }}/delete" data-confirm="Xóa tuần {{ $week->id }} khỏi lộ trình?">@csrf<button>Xóa tuần này</button></form>
            @endif
        </details>
    @endforeach
        <details class="week-panel"><summary>Thêm tuần {{ ($weeks->max('id') ?? 0) + 1 }}</summary>
            @include('week-form', ['week' => null, 'descriptions' => collect()])
        </details>
    </div>
@else
    <header class="page-head"><a class="breadcrumb" href="/studio">← Lesson Studio</a><h1>Quản lý từ vựng và cấu trúc</h1><p><a href="/studio/curriculum">Quản lý lộ trình</a></p></header>
    <div class="studio-grid">
        <section aria-label="Danh sách từ vựng và cấu trúc">
            <form method="get" action="/studio/vocabulary" class="filter-bar vocabulary-filters"><label>Tìm từ hoặc nghĩa <input type="search" name="q" value="{{ request('q') }}"></label><button>Tìm</button></form>
            <div class="list-surface">
            @forelse($cards as $card)
                <article class="lesson-row"><div><h2 lang="en">{{ $card->term }}</h2><p>{{ $card->meaning }}</p>
                    <small>{{ $card->kind === 'pattern' ? 'Cấu trúc' : 'Từ vựng' }} · {{ $card->lesson }}@if($card->archived_at) · Đang ẩn @endif</small></div>
                    <div class="row"><a class="button" href="/studio/vocabulary?edit={{ $card->id }}" aria-label="Sửa {{ $card->term }}">Sửa</a>
                    @if($card->archived_at)
                        <form method="post" action="/studio/vocabulary/{{ $card->id }}/restore">@csrf<button aria-label="Hiện lại {{ $card->term }}">Hiện lại</button></form>
                    @else
                        <form method="post" action="/studio/vocabulary/{{ $card->id }}/remove" data-confirm="Xóa “{{ $card->term }}”?">@csrf<button aria-label="Xóa {{ $card->term }}">Xóa</button></form>
                    @endif</div>
                </article>
            @empty <div class="card empty-state"><strong>Chưa có mục phù hợp</strong></div> @endforelse
            </div>
            {{ $cards->links() }}
        </section>
        <aside class="studio-tools" aria-label="Biểu mẫu từ vựng">
            <form method="post" action="/studio/vocabulary" class="card stack">@csrf
                <h2>{{ $editing ? 'Sửa mục' : 'Thêm mục mới' }}</h2>
                @if($editing)<input type="hidden" name="id" value="{{ $editing->id }}">@endif
                <label>Loại <select name="kind">@foreach(['vocabulary' => 'Từ vựng', 'pattern' => 'Cấu trúc'] as $kind => $label)<option value="{{ $kind }}" @selected(old('kind', $editing?->kind) === $kind)>{{ $label }}</option>@endforeach</select></label>
                <label>Từ hoặc cấu trúc <input name="term" lang="en" maxlength="180" value="{{ old('term', $editing?->term) }}" required></label>
                <label>Nghĩa <textarea name="meaning" maxlength="1000" required>{{ old('meaning', $editing?->meaning) }}</textarea></label>
                <label>Ví dụ <textarea name="example" lang="en" maxlength="1000" required>{{ old('example', $editing?->example) }}</textarea></label>
                <label>Câu gốc trong bài <select name="segment_id" required><option value="">Chọn câu</option>
                @foreach($contexts as $segments)<optgroup label="{{ $segments->first()->title }}">
                    @foreach($segments as $segment)<option value="{{ $segment->id }}" @selected((int) old('segment_id', $editing?->segment_id) === $segment->id)>{{ \Illuminate\Support\Str::limit($segment->spoken, 90) }}</option>@endforeach
                </optgroup>@endforeach</select></label>
                <div class="row"><button class="primary">Lưu mục</button>@if($editing)<a href="/studio/vocabulary">Bỏ sửa</a>@endif</div>
            </form>
        </aside>
    </div>
@endif
