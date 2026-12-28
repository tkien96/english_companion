<a class="skip-link" href="#content">Đến nội dung</a>
<aside class="sidebar">
    <div class="sidebar-top"><a class="brand" href="/"><span class="brand-mark"><x-ui-icon name="audio"/></span> English Companion</a>
        <button class="icon-button mobile-menu" type="button" id="navigation-toggle" aria-controls="app-navigation" aria-expanded="false" aria-label="Mở điều hướng" title="Điều hướng"><x-ui-icon name="menu"/></button>
    </div>
    <div class="sidebar-content" id="app-navigation">
        <nav aria-label="Điều hướng chính">
            @foreach(['/' => ['home','Tổng quan'], '/roadmap' => ['road','Lộ trình'], '/lessons' => ['library','Thư viện bài học'], '/lessons?category=conversation' => ['chat','Hội thoại'], '/knowledge' => ['word','Từ vựng và cấu trúc'], '/review' => ['review','Ôn tập'], '/analytics' => ['chart','Thống kê']] as $url => [$icon, $label])
                <a href="{{ $url }}"><x-ui-icon :name="$icon"/>{{ $label }}</a>
            @endforeach
            <div class="nav-separator">
                @if(auth()->user()->editor)<a href="/studio"><x-ui-icon name="studio"/>Lesson Studio</a>@endif
                <a href="/settings"><x-ui-icon name="settings"/>Cài đặt</a>
            </div>
        </nav>
        <div class="sidebar-footer">
            <button class="icon-button" type="button" id="theme-toggle" aria-label="Giao diện" aria-pressed="false" title="Đổi giao diện sáng hoặc tối"><x-ui-icon name="theme"/></button>
            <form action="/logout" method="post">@csrf<button class="quiet-button">Đăng xuất</button></form>
        </div>
    </div>
</aside>

