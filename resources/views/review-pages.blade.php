@php($ratings = ['again'=>'Chưa nhớ','hard'=>'Khó','good'=>'Nhớ','easy'=>'Dễ'])
@if($page === 'knowledge')
    <h1>Từ vựng và cấu trúc</h1>
    <form method="get" action="/knowledge" class="filter-bar knowledge-filters">
        <label>Tìm từ hoặc cấu trúc <input type="search" name="q" value="{{ request('q') }}"></label>
        <label>Loại <select name="kind"><option value="">Tất cả</option>
        <option value="vocabulary" @selected(request('kind') === 'vocabulary')>Từ vựng</option>
        <option value="pattern" @selected(request('kind') === 'pattern')>Cấu trúc</option></select></label>
        <button>Tìm</button>
    </form>
    <section class="list-surface" aria-label="Từ vựng và mẫu câu">
    @forelse($cards as $card)
        <article class="lesson-row word-row">
            <div><h2 lang="en">{{ $card->term }}</h2><p>{{ $card->meaning }}</p><blockquote lang="en">{{ $card->example }}</blockquote>
                <a href="/lessons/{{ $card->lesson_id }}">Mở bài học gốc</a>
            </div>
            @if(!$card->review_id)<form method="post" action="/knowledge/{{ $card->id }}/review">@csrf<button>Lưu để ôn</button></form>
            @else <a href="/review">Đã lưu để ôn</a> @endif
        </article>
    @empty <div class="card empty-state"><strong>Không tìm thấy mục phù hợp.</strong><a href="/knowledge">Bỏ bộ lọc</a></div> @endforelse
    </section>
    {{ $cards->links() }}
@else
    <header class="page-head"><h1>Ôn tập</h1><p>{{ $cards->count() }} mục đến hạn</p>
    @if($recap->isNotEmpty())<p><button type="button" class="primary" data-play-recap>Nghe ôn {{ number_format($recap->sum('duration') / 60000, 1) }} phút</button></p>
    @elseif($cards->isNotEmpty())<p>Các mục này chưa có audio để nghe ôn.</p>@endif</header>
    <div class="review-layout">
        <section aria-label="Các mục đến hạn">
        @forelse($cards as $card)
            <details class="card review-card"><summary>{{ $card->meaning }} <small>Hiện đáp án</small></summary>
            <div class="review-answer"><h2 lang="en">{{ $card->term }}</h2><p lang="en">{{ $card->example }}</p></div>
            <form method="post" action="/review/{{ $card->id }}/rate" class="row">
                @csrf<input type="hidden" name="event" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                @foreach($ratings as $value => $label)<button name="rating" value="{{ $value }}">{{ $label }}</button>@endforeach
            </form></details>
        @empty <div class="card empty-state"><x-ui-icon name="review"/><strong>Không có mục đến hạn</strong><p>Lưu cụm từ trong thư viện để lên lịch ôn.</p><a class="button" href="/knowledge">Mở thư viện từ vựng</a></div> @endforelse
        </section>
        <section class="card"><h2>Lịch sử đánh giá</h2>
            @forelse($attempts as $attempt)<div class="history-row"><span>{{ $attempt->term }}</span><small>{{ $ratings[$attempt->rating] }} · {{ $attempt->next_due }}</small></div>
            @empty <p class="muted">Chưa có đánh giá.</p> @endforelse
        </section>
    </div>
@endif

