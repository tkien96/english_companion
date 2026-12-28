<header class="page-head"><h1>Thống kê nghe</h1><p>{{ $heard }} bài đã nghe ít nhất một phần</p></header>
<section class="card analytics-surface">
    <div class="section-head"><h2>Phút phát audio</h2><a class="button" href="/analytics/export" download>Tải CSV</a></div>
    <nav class="period-tabs" aria-label="Khoảng thời gian thống kê">
        @foreach(['day' => 'Theo ngày', 'week' => 'Theo tuần', 'month' => 'Theo tháng'] as $value => $label)
            <a @if($period === $value) aria-current="page" @endif href="/analytics?period={{ $value }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if(array_sum($played) === 0)
        <div class="empty-state"><x-ui-icon name="chart"/><strong>Chưa có thời gian nghe trong khoảng này</strong><p>Thời lượng sẽ xuất hiện khi vị trí nghe được đồng bộ.</p><a href="/">Về tổng quan</a></div>
    @else
        @php($maximum = max(60000, max($played)))
        @foreach($played as $label => $milliseconds)
            <div class="chart-row"><span>{{ $label }}</span>
                <progress aria-label="Thời lượng từ {{ $label }}" value="{{ $milliseconds }}" max="{{ $maximum }}"></progress>
                <span>{{ number_format($milliseconds / 60000, 1) }} phút</span></div>
        @endforeach
    @endif
</section>
@if($groups->isNotEmpty())
<section class="card analytics-surface" aria-labelledby="groups-heading">
    <h2 id="groups-heading">Theo nhóm nội dung</h2>
    @foreach($groups as $label => $milliseconds)
        <div class="chart-row group-row"><span>{{ $label }}</span>
            <progress aria-label="Thời lượng nhóm {{ $label }}" value="{{ $milliseconds }}" max="{{ $groups->sum() }}"></progress>
            <span>{{ number_format($milliseconds / 60000, 1) }} phút</span></div>
    @endforeach
</section>
@endif

