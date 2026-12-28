<section class="player" aria-label="Trình phát âm thanh">
    <audio preload="metadata"></audio>
    <div class="player-track">
        <div class="player-art"><x-ui-icon name="audio"/></div>
        <div class="track-text"><strong id="track">Chưa chọn bài nghe</strong><small id="track-context">Chọn bài trong thư viện</small></div>
    </div>
    <div class="player-transport">
        <div class="controls">
            <button class="icon-button secondary-transport" id="previous-lesson" aria-label="Bài trước" title="Bài trước"><x-ui-icon name="previous"/></button>
            <button class="icon-button secondary-transport" id="previous" aria-label="Đoạn trước" title="Đoạn trước"><x-ui-icon name="previous"/></button>
            <button class="icon-button" id="back" aria-label="Tua lùi" title="Tua lùi"><x-ui-icon name="back"/></button>
            <button class="primary play-button" id="play" type="button" aria-label="Phát" title="Phát"><x-ui-icon name="play"/><x-ui-icon name="pause"/></button>
            <button class="icon-button" id="forward" aria-label="Tua tới" title="Tua tới"><x-ui-icon name="forward"/></button>
            <button class="icon-button secondary-transport" id="next" aria-label="Đoạn sau" title="Đoạn sau"><x-ui-icon name="next"/></button>
            <button class="icon-button secondary-transport" id="next-lesson" aria-label="Bài sau" title="Bài sau"><x-ui-icon name="next"/></button>
        </div>
        <div class="timeline"><span id="elapsed">0:00</span><input aria-label="Vị trí trong bài" type="range" id="seek" min="0" max="0" value="0"><span id="total">0:00</span></div>
    </div>
    <div class="player-tools">
        <select id="speed" aria-label="Tốc độ phát" title="Tốc độ phát">@foreach([0.75,1,1.25,1.5,2] as $rate)<option value="{{ $rate }}">{{ $rate }}×</option>@endforeach</select>
        <button class="icon-button" type="button" id="transcript-toggle" aria-label="Transcript" aria-controls="transcript" aria-expanded="false" title="Bản chép lời"><x-ui-icon name="word"/></button>
        <button class="icon-button" type="button" id="queue-toggle" aria-label="Hàng đợi" aria-controls="queue" aria-expanded="false" title="Hàng đợi"><x-ui-icon name="queue"/></button>
        <details class="player-options" id="player-options">
            <summary class="icon-button" aria-label="Tùy chọn phát" title="Tùy chọn phát"><x-ui-icon name="settings"/></summary>
            <div class="options-panel stack">
                <div class="mobile-segments" id="mobile-transport"></div>
                <label>Bước tua <select id="jump" aria-label="Bước tua"><option>5</option><option selected>10</option><option>15</option></select></label>
                <label>Chế độ phát <select id="repeat" aria-label="Chế độ phát"><option value="">Phát liên tục</option><option value="segment">Lặp đoạn</option><option value="lesson">Lặp bài</option><option value="queue">Lặp hàng đợi</option><option value="stop-segment">Dừng sau đoạn</option><option value="stop-lesson">Dừng sau bài</option></select></label>
                <label>Âm lượng <input id="volume" aria-label="Âm lượng" type="range" min="0" max="1" step=".05" value="1"></label>
                <button id="mute" type="button">Tắt tiếng</button>
            </div>
        </details>
    </div>
    <p id="status" role="status" aria-live="polite"></p>
    <section id="transcript" class="panel" aria-label="Bản chép lời" hidden></section><section id="queue" class="panel" aria-label="Hàng đợi phát" hidden></section>
</section>

