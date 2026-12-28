<div class="dashboard">
    <header class="page-head">
        <div><p class="page-date">{{ \Carbon\Carbon::now($settings['timezone'])->locale('vi')->translatedFormat('l, d/m/Y') }}</p>
        <h1>Học tiếng Anh qua từng lượt nghe</h1><p>Chào {{ auth()->user()->name }}. Bạn muốn nghe gì hôm nay?</p></div>
    </header>

    <div class="dashboard-lead">
        <section class="resume-surface" aria-labelledby="resume-heading">
            <div class="resume-body">
                <h2 id="resume-heading">Tiếp tục nghe</h2>
                <p class="resume-title" data-resume-title>Chọn bài nghe đầu tiên</p>
                <p class="resume-position" data-resume-position>Mở thư viện để tìm bài có audio.</p>
                <div class="row">
                    <button class="primary" type="button" data-resume hidden><span class="play-mark" aria-hidden="true"></span> Tiếp tục nghe</button>
                    <a class="button primary" data-resume-empty href="/lessons?audio=ready">Tìm bài có audio</a>
                </div>
            </div>
            <div class="signal" aria-hidden="true">@foreach([15,24,42,35,68,92,58,38,62,49,25,15] as $height)<i style="--height:{{ $height }}%"></i>@endforeach</div>
        </section>

        <section class="card goal-surface">
            <h2>Mục tiêu hôm nay</h2>
            <p class="goal-value"><strong>{{ number_format($played / 60000, 1) }}</strong> <span>/ {{ $settings['target'] }} phút</span></p>
            <progress aria-label="Mục tiêu nghe hôm nay" value="{{ min($settings['target'], $played / 60000) }}" max="{{ $settings['target'] }}"></progress>
            <p class="muted">{{ $streak }} ngày liên tiếp đạt mục tiêu</p>
        </section>
    </div>

    <div class="dashboard-body">
        <section class="card plan-surface">
            <div class="section-head"><div><h2>Kế hoạch hôm nay</h2><p class="muted">{{ number_format($plan->sum('duration') / 60000, 1) }} phút audio sẵn sàng</p></div>
                <form method="post" action="/plan" @if($plan->isNotEmpty()) data-confirm="Tạo lại kế hoạch nghe hôm nay?" @endif>@csrf<button>{{ $plan->isEmpty() ? 'Tạo kế hoạch' : 'Tạo lại' }}</button></form>
            </div>
            @forelse($plan as $item)
                <div class="list-row"><div><a href="/lessons/{{ $item->lesson_id }}">{{ $item->title }}</a><p class="muted">{{ $item->activity }} · {{ number_format($item->duration / 60000, 1) }} phút</p></div>
                <button type="button" data-add="{{ $item->lesson_id }}">Thêm vào hàng đợi</button></div>
            @empty
                <div class="empty-state"><x-ui-icon name="queue"/><strong>Chưa có bài trong kế hoạch</strong>
                <p>Tạo kế hoạch hoặc chọn bài có audio trong thư viện.</p><a href="/lessons">Mở thư viện</a></div>
            @endforelse
            @if($plan->isNotEmpty())<button type="button" data-add-plan="{{ $plan->pluck('lesson_id')->join(',') }}">Thêm kế hoạch vào hàng đợi</button>@endif
        </section>
        <aside class="dashboard-aside" aria-label="Hoạt động học">
            <section class="card activity-list">
                <a class="activity-row" href="/review"><x-ui-icon name="review"/><span><strong>Ôn tập</strong><small>{{ $due }} mục đến hạn</small></span><span aria-hidden="true">›</span></a>
                <a class="activity-row" href="/roadmap"><x-ui-icon name="road"/><span><strong>Lộ trình</strong><small>Đã nghe xong {{ $roadmapDone }}/{{ $roadmapTotal }} bài</small></span><span aria-hidden="true">›</span></a>
            </section>
            <section class="card history-surface">
                <div class="section-head"><h2>Lịch sử nghe</h2><a href="/analytics">Thống kê</a></div>
                @forelse($history->take(5) as $day)<div class="history-row"><time datetime="{{ $day->day }}">{{ \Carbon\Carbon::parse($day->day)->format('d/m') }}</time><strong>{{ number_format($day->played / 60000, 1) }} phút</strong></div>
                @empty<p class="muted">Thời gian phát sẽ xuất hiện sau lượt nghe đầu tiên.</p>@endforelse
            </section>
        </aside>
    </div>
</div>

