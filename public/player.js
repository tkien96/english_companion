const byId = id => document.getElementById(id);
const audio = document.querySelector('.player audio');
const prefs = JSON.parse(document.body.dataset.preferences || '{}');
const storageKey = 'companion:resume:' + document.body.dataset.user;
const csrf = document.querySelector('meta[name=csrf-token]').content;
let manifest, index = 0, queue = [], token, sequence = 0, seekTo = null;
let active = false, markingAt = 0, mediaFrom = 0, elapsed = 0, coverageFrom = null, coverageTo = null;
let requests = Promise.resolve(), navigation = 0, changing = false;
const ledgerKey = 'companion:ledger:' + document.body.dataset.user;
const ledgerLimit = 3000;
let ledgerMemory = null, flushing = false, opening = 0;
let starts = [], total = 0, waitingNotice = 0, transcriptOf = null;
const clips = new Map(); // Audio of the coming segments, held in memory so that voices change without a pause.
const status = message => {
    if (byId('status').textContent !== message) byId('status').textContent = message;
};
let syncLabel = '';
function showSync(label) {
    syncLabel = label;
    if (manifest) byId('track-context').textContent = 'Đoạn ' + (index + 1) + '/' + manifest.segments.length + (label ? ' · ' + label : '');
}

function refreshResume() {
    const current = segment();
    const seconds = current ? clock(lessonOffset()) : '';
    const resume = document.querySelector('[data-resume]');
    const browse = document.querySelector('[data-resume-empty]');
    if (resume && browse) {
        resume.hidden = !current;
        browse.hidden = !!current;
    }
    const heading = document.querySelector('[data-resume-title]');
    const position = document.querySelector('[data-resume-position]');
    if (current && heading && position) {
        heading.textContent = manifest.title;
        position.textContent = 'Đoạn ' + (index + 1) + '/' + manifest.segments.length + ' · ' + seconds;
    }
    for (const cue of document.querySelectorAll('[data-cue]')) {
        if (Number(cue.dataset.cue) === current?.id) cue.setAttribute('aria-current', 'true');
        else cue.removeAttribute('aria-current');
    }
}

function updateTransport() {
    for (const id of ['seek', 'back', 'forward']) byId(id).disabled = !segment();
    byId('previous').disabled = !segment() || index === 0;
    byId('next').disabled = !segment() || index === manifest.segments.length - 1;
    for (const id of ['previous-lesson', 'next-lesson']) byId(id).disabled = !queue.length;
    for (const button of document.querySelectorAll('[data-transport]')) button.disabled = byId(button.dataset.transport).disabled;
}

function panelHeader(title, dismiss) {
    const header = document.createElement('div');
    header.className = 'section-head';
    const heading = document.createElement('h2');
    heading.textContent = title;
    header.append(heading, control('Đóng', dismiss));
    return header;
}

function setPanel(panel, open, focus = false) {
    const node = byId(panel);
    const toggle = byId(panel + '-toggle');
    node.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    if (focus && open) node.querySelector('button')?.focus();
    else if (focus) toggle.focus();
}

async function api(path, method = 'GET', data) {
    const response = await fetch(path, {
        method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json' },
        body: data === undefined ? undefined : JSON.stringify(data), keepalive: method === 'POST' && path === '/progress',
    });
    if (!response.ok) {
        const payload = await response.json().catch(() => ({}));
        const error = new Error(response.status === 419 || response.status === 401
            ? 'Phiên đăng nhập đã hết hạn. Hãy tải lại trang.' : payload.message || 'Không tải được dữ liệu.');
        error.code = response.status;
        throw error;
    }
    return response.status === 204 ? null : response.json();
}

function readLocal() {
    try { return JSON.parse(localStorage.getItem(storageKey)); }
    catch { return null; }
}

function writeLocal(value) {
    try { localStorage.setItem(storageKey, JSON.stringify(value)); }
    catch { /* Playback continues when local storage is disabled. */ }
}

// Listened slices stay here until the server confirms them. The server ignores repeated event IDs.
function readLedger() {
    if (ledgerMemory) return ledgerMemory;
    try {
        const slices = JSON.parse(localStorage.getItem(ledgerKey));
        return Array.isArray(slices) ? slices : [];
    } catch { return []; }
}

function writeLedger(slices) {
    const kept = slices.slice(-ledgerLimit);
    try {
        localStorage.setItem(ledgerKey, JSON.stringify(kept));
        ledgerMemory = null;
    } catch { ledgerMemory = kept; }
}

function dropSlices(events) {
    const done = new Set(events);
    writeLedger(readLedger().filter(slice => !done.has(slice.event)));
}

async function flushLedger() {
    if (flushing || !navigator.onLine) return;
    flushing = true;
    try {
        for (let slices = readLedger(); slices.length; slices = readLedger()) {
            const batch = slices.slice(0, 100);
            await api('/listening', 'POST', { sent_at: Date.now(), slices: batch });
            dropSlices(batch.map(slice => slice.event));
        }
    } catch (error) {
        // Slices stay on this device for the next attempt, except a batch the server can never accept.
        if (error.code === 422) dropSlices(readLedger().slice(0, 100).map(slice => slice.event));
    } finally { flushing = false; }
}

// crypto.randomUUID is missing on plain HTTP origins such as a LAN address.
function uuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = bytes[6] & 15 | 64;
    bytes[8] = bytes[8] & 63 | 128;
    const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
    return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}

function currentPosition() {
    const item = segment();
    return { lesson_id: item.lesson ?? manifest.lesson, revision_id: item.revision ?? manifest.revision, segment_id: item.id, offset: offset() };
}

function segment() { return manifest?.segments[index]; }
function offset() { return seekTo ?? Math.round(audio.currentTime * 1000); }
function lessonOffset() { return starts[index] + Math.min(offset(), segment().duration); }
function clock(ms) {
    const seconds = Math.max(0, Math.floor(ms / 1000));
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
}

function accumulate() {
    if (!active || !markingAt) return;
    const now = performance.now();
    const mediaTo = offset();
    if (mediaTo > mediaFrom) {
        elapsed += Math.min(now - markingAt, (mediaTo - mediaFrom) / audio.playbackRate + 120);
        coverageFrom ??= mediaFrom;
        coverageTo = mediaTo;
    }
    markingAt = now;
    mediaFrom = mediaTo;
}

function checkpoint(leaving = false) {
    if (!segment()) return;
    const position = currentPosition();
    const duration = Math.min(15000, Math.round(elapsed));
    const from = coverageFrom, to = coverageTo;
    elapsed = 0;
    coverageFrom = coverageTo = null;
    const event = duration > 0 ? uuid() : null;
    if (event) writeLedger([...readLedger(), { event, segment_id: position.segment_id, ended_at: Date.now(), duration, from, to }]);
    const pending = { ...position, token, sequence: token ? ++sequence : 0, event, ended_at: Date.now(), duration, from, to };
    writeLocal(pending);
    showSync(!token || !navigator.onLine ? 'Lưu trên thiết bị' : syncLabel === 'Lưu trên thiết bị' ? '' : syncLabel);
    if (!token || !navigator.onLine) return;
    if (leaving) void sendProgress(pending);
    else requests = requests.then(() => sendProgress(pending));
}

async function sendProgress(event) {
    try {
        await api('/progress', 'POST', { ...event, age: Math.max(0, Date.now() - (event.ended_at ?? Date.now())) });
        if (event.event) dropSlices([event.event]);
        if (readLedger().length) void flushLedger();
        const local = readLocal();
        if (local?.token === event.token && local.sequence === event.sequence) {
            writeLocal(null);
            showSync('Đã lưu vị trí');
        }
    } catch (error) {
        if (error.code === 409) {
            if (token === event.token) {
                token = null;
                audio.pause();
                status('Một phiên nghe khác đang hoạt động. Bấm Phát để tiếp tục tại đây.');
            }
            if (readLocal()?.token === event.token) writeLocal(null);
            void flushLedger();
        } else {
            showSync('Lưu trên thiết bị');
            status('Đã lưu vị trí trên thiết bị. Đồng bộ sẽ thử lại khi kết nối trở lại.');
        }
    }
}

async function play() {
    if (!segment()) return restore(true);
    try {
        if (!token) {
            if (navigator.onLine) {
                token = (await api('/playback', 'POST', {})).token;
                sequence = 0;
            }
        }
        await audio.play();
    } catch {
        showPlaying(false);
        status('Không thể phát. Kiểm tra kết nối rồi bấm Phát để thử lại.');
    }
}

function stopClock(save = true) {
    accumulate();
    active = false;
    markingAt = 0;
    if (save && !changing) checkpoint();
}

// The label follows what the listener asked for, so it stays put while one segment gives way to the next.
function showPlaying(playing) {
    const label = playing ? 'Tạm dừng' : 'Phát';
    if (byId('play').title === label) return;
    byId('play').title = label;
    byId('play').setAttribute('aria-label', label);
    byId('play').toggleAttribute('data-playing', playing);
}

function preload() {
    const coming = manifest.segments.slice(index + 1, index + 4).map(cue => cue.src);
    for (const [src, clip] of clips) {
        if (coming.includes(src) || src === segment().src) continue;
        if (clip.url) URL.revokeObjectURL(clip.url);
        clips.delete(src);
    }
    for (const src of coming) {
        if (clips.has(src)) continue;
        const clip = {};
        clips.set(src, clip);
        fetch(src).then(response => response.ok ? response.blob() : Promise.reject()).then(blob => {
            if (clips.get(src) === clip) clip.url = URL.createObjectURL(blob);
        }).catch(() => { if (clips.get(src) === clip) clips.delete(src); });
    }
}

function loadSegment(next, position = 0) {
    changing = true;
    audio.pause();
    index = next;
    active = false;
    markingAt = 0;
    seekTo = position;
    audio.src = clips.get(segment().src)?.url ?? segment().src;
    audio.playbackRate = Number(byId('speed').value);
    renderTrack();
    changing = false;
}

async function openLesson(id, position = null, autoplay = false, mode = 'bilingual') {
    const current = ++opening;
    const next = await api('/manifest/' + id);
    if (current !== opening) return;
    if (mode === 'english') next.segments = next.segments.filter(cue => cue.language.startsWith('en-'));
    stopClock();
    manifest = next;
    total = 0;
    starts = next.segments.map(cue => (total += cue.duration) - cue.duration);
    const found = next.revision === position?.revision_id
        ? next.segments.findIndex(item => item.id === position.segment_id) : -1;
    loadSegment(Math.max(0, found), found < 0 ? 0 : position.offset);
    if (position && found < 0) {
        showPlaying(false);
        status('Bài đã đổi phiên bản. Bạn có thể nghe lại từ đầu.');
        return;
    }
    if (autoplay) await play();
    else showPlaying(false);
}

// Only the position is resent. Its listening time is already in the ledger.
function sendPosition(local) {
    return sendProgress({ ...local, event: null, duration: 0, from: null, to: null });
}

async function restore(autoplay) {
    const current = opening;
    const local = readLocal();
    if (!navigator.onLine && !manifest) return status('Ngoại tuyến. Vị trí đã lưu sẽ được khôi phục khi có mạng.');
    if (local?.token) await sendPosition(local);
    const saved = await api('/progress');
    if (current !== opening) return; // A lesson was chosen while the saved position was loading.
    const position = saved?.lesson_id ? saved : (!local?.token ? local : null);
    if (position?.lesson_id) return openLesson(position.lesson_id, position, autoplay);
    if (autoplay) {
        if (queue.length) return moveLesson(1);
        status('Chọn bài có audio trong thư viện để bắt đầu.');
    }
}

async function moveSegment(next, autoplay = true) {
    if (!manifest || next < 0 || next >= manifest.segments.length) return;
    stopClock();
    loadSegment(next);
    if (autoplay) await play();
    else checkpoint();
}

async function moveLesson(direction, wrap = false) {
    const current = queue.findIndex(item => item.lesson_id === manifest?.lesson);
    for (let step = 1; step <= queue.length; step++) {
        const candidate = (current < 0 && direction < 0 ? queue.length : current) + step * direction;
        if (!wrap && (candidate < 0 || candidate >= queue.length)) break;
        const item = queue[(candidate + queue.length) % queue.length];
        try { await openLesson(item.lesson_id, null, true); return; }
        catch (error) { if (![404, 422].includes(error.code)) throw error; }
    }
    if (audio.paused) showPlaying(false);
    status('Không còn bài có audio theo hướng này.');
}

async function saveQueue(ids) {
    queue = await api('/queue', 'PUT', { lessons: ids });
    renderQueue();
}

function renderQueue() {
    const panel = byId('queue');
    panel.replaceChildren(panelHeader('Hàng đợi phát', () => setPanel('queue', false, true)));
    updateTransport();
    if (!queue.length) {
        const empty = document.createElement('p');
        empty.textContent = 'Hàng đợi trống. Thêm bài nghe từ thư viện.';
        panel.append(empty);
    }
    else {
        const total = document.createElement('p');
        total.textContent = 'Audio sẵn sàng · ' + clock(queue.reduce((sum, item) => sum + Number(item.duration || 0), 0));
        panel.append(total);
    }
    queue.forEach((item, position) => {
        const row = document.createElement('article');
        row.className = 'row';
        const ids = queue.map(entry => entry.lesson_id);
        row.append(control(item.title + (item.duration ? '' : ' · Chưa có audio'), () => openLesson(item.lesson_id, null, true)));
        for (const [label, shift, title] of [['↑', -1, 'Chuyển lên'], ['↓', 1, 'Chuyển xuống']]) {
            const target = position + shift;
            const button = control(label, () => {
                [ids[position], ids[target]] = [ids[target], ids[position]];
                return saveQueue(ids);
            });
            button.setAttribute('aria-label', title + ': ' + item.title);
            button.disabled = target < 0 || target >= ids.length;
            row.append(button);
        }
        const remove = control('×', () => saveQueue(ids.filter(id => id !== item.lesson_id)));
        remove.setAttribute('aria-label', 'Bỏ khỏi hàng đợi: ' + item.title);
        row.append(remove);
        panel.append(row);
    });
}

function control(label, action) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    button.addEventListener('click', () => run(action));
    return button;
}

function renderTrack() {
    const item = segment();
    if (!item) return;
    byId('track').textContent = manifest.title;
    byId('track').title = manifest.title;
    showSync(syncLabel);
    byId('seek').max = total;
    const panel = byId('transcript');
    if (transcriptOf !== manifest) panel.replaceChildren(panelHeader('Bản chép lời', () => setPanel('transcript', false, true)), ...manifest.segments.map((cue, at) => {
        const label = cue.type !== 'silence' ? cue.spoken
            : manifest.segments[at - 1]?.language.startsWith('en-') ? 'Khoảng lặng để nói theo' : 'Khoảng nghỉ luyện phản xạ';
        const button = control(label + (cue.translation && !manifest.segments[at + 1]?.spoken?.endsWith(cue.translation) ? ' · ' + cue.translation : ''), () => moveSegment(at));
        const row = document.createElement('article');
        row.append(button);
        return row;
    }));
    transcriptOf = manifest;
    panel.querySelectorAll('article button').forEach((button, at) => button.setAttribute('aria-current', String(at === index)));
    updateTimeline();
    refreshResume();
    updateTransport();
}

// Keep the line being read in view, unless the reader has just scrolled somewhere else.
let scrolledAt = -Infinity, gliding = 0;
const noteScroll = event => {
    // Pressing the page's scrollbar targets the root element.
    if (event.type !== 'pointerdown' || event.target === document.documentElement || event.target.classList?.contains('panel')) {
        scrolledAt = performance.now();
        gliding++;
    }
};
for (const type of ['wheel', 'touchmove', 'pointerdown']) document.addEventListener(type, noteScroll, { passive: true });
document.addEventListener('keydown', event => {
    if (['PageUp', 'PageDown', 'Home', 'End', 'ArrowUp', 'ArrowDown'].includes(event.key)) noteScroll(event);
});
// Scrolls by hand because the browser's own smooth scroll can win over the reader's wheel.
function glide(area, line, run) {
    const top = area === document.scrollingElement ? 0 : area.getBoundingClientRect().top;
    const box = line.getBoundingClientRect();
    const from = area.scrollTop, distance = box.top - top - (area.clientHeight - box.height) / 2;
    const began = performance.now(), length = matchMedia('(prefers-reduced-motion: reduce)').matches ? 1 : 350;
    requestAnimationFrame(function step(now) {
        if (run !== gliding) return;
        const part = Math.min(1, Math.max(0, now - began) / length);
        area.scrollTo({ top: from + distance * part * (2 - part), behavior: 'instant' });
        if (part < 1) requestAnimationFrame(step);
    });
}
function followTranscript() {
    if (performance.now() - scrolledAt < 5000) return;
    const run = ++gliding;
    for (const line of document.querySelectorAll('[data-cue][aria-current=true], #transcript [aria-current=true]')) {
        // Lines in a closed panel have no size.
        if (line.getClientRects().length) glide(line.closest('#transcript') ?? document.scrollingElement, line, run);
    }
}

function updateTimeline() {
    const item = segment();
    if (!item) return;
    byId('seek').value = lessonOffset();
    const time = clock(lessonOffset());
    if (byId('elapsed').textContent !== time) {
        byId('elapsed').textContent = time;
        refreshResume();
    }
    if (byId('total').textContent !== clock(total)) byId('total').textContent = clock(total);
    if (active && item.type === 'silence') status((manifest.segments[index - 1]?.language.startsWith('en-') ? 'Nói theo' : 'Nghĩ câu trả lời') + ' · còn ' + Math.ceil((item.duration - offset()) / 1000 / audio.playbackRate) + ' giây');
}

function seek(ms) {
    if (!segment() || audio.readyState === 0) return;
    accumulate();
    checkpoint();
    active = false;
    audio.currentTime = Math.max(0, Math.min(segment().duration, ms)) / 1000;
}

// Position within the whole lesson, which may be in another segment.
async function seekLesson(ms) {
    if (!segment()) return;
    const target = Math.max(0, Math.min(total, ms));
    const at = Math.max(0, starts.findLastIndex(start => start <= target));
    if (at === index) return seek(target - starts[at]);
    const playing = byId('play').hasAttribute('data-playing');
    stopClock();
    loadSegment(at, target - starts[at]);
    if (playing) await play();
    else checkpoint();
}

function run(action) {
    Promise.resolve().then(action).catch(error => status(error.message));
}

audio.addEventListener('loadedmetadata', () => {
    const target = seekTo;
    seekTo = null;
    if (target) audio.currentTime = Math.min(audio.duration, target / 1000);
    updateTimeline();
});
audio.addEventListener('playing', () => {
    document.querySelectorAll('[data-studio-preview]').forEach(preview => preview.pause());
    active = true;
    markingAt = performance.now();
    mediaFrom = offset();
    clearTimeout(waitingNotice);
    showPlaying(true);
    status('');
    checkpoint();
    preload();
    followTranscript();
});
audio.addEventListener('timeupdate', () => { accumulate(); updateTimeline(); });
audio.addEventListener('pause', () => {
    // At the end of a segment the "ended" handler decides what comes next.
    if (!audio.paused || changing || audio.ended || audio.readyState === 0) return;
    clearTimeout(waitingNotice);
    stopClock();
    showPlaying(false);
});
audio.addEventListener('waiting', () => {
    stopClock(false);
    clearTimeout(waitingNotice);
    waitingNotice = setTimeout(() => { if (!audio.paused && !active) status('Đang tải audio…'); }, 400);
});
audio.addEventListener('error', () => {
    stopClock(false);
    showPlaying(false);
    status('Không tải được audio. Bấm Phát để thử lại.');
});
audio.addEventListener('seeked', () => {
    if (changing || !segment()) return;
    checkpoint();
    if (!audio.paused && !audio.ended && audio.readyState >= 3) {
        active = true;
        markingAt = performance.now();
        mediaFrom = offset();
    }
    updateTimeline();
});
audio.addEventListener('ended', () => run(async () => {
    stopClock();
    const repeat = byId('repeat').value;
    if (repeat === 'stop-segment') return showPlaying(false);
    if (repeat === 'segment') return moveSegment(index);
    if (index + 1 < manifest.segments.length) return moveSegment(index + 1);
    if (repeat === 'lesson') return moveSegment(0);
    if (repeat !== 'stop-lesson' && (prefs.auto_next !== false || repeat === 'queue')) return moveLesson(1, repeat === 'queue');
    showPlaying(false);
}));
setInterval(() => {
    if (active) { accumulate(); checkpoint(); }
    else if (readLedger().length) void flushLedger();
}, 12000);
window.addEventListener('pagehide', () => {
    accumulate();
    checkpoint(true);
});
window.addEventListener('offline', () => status('Ngoại tuyến. Vị trí được lưu trên thiết bị này.'));
window.addEventListener('online', () => run(async () => {
    const local = readLocal();
    if (local?.token) await sendPosition(local);
    await flushLedger();
    if (!token && !audio.paused) await play();
    queue = await api('/queue');
    renderQueue();
}));

byId('speed').value = String(prefs.speed ?? 1);
byId('speed').onchange = event => { accumulate(); audio.playbackRate = Number(event.target.value); };
byId('volume').oninput = event => { audio.volume = Number(event.target.value); };
byId('mute').onclick = () => { audio.muted = !audio.muted; byId('mute').textContent = audio.muted ? 'Bật tiếng' : 'Tắt tiếng'; };
byId('play').onclick = () => run(() => {
    if (!audio.paused) return audio.pause();
    if (audio.error) { seekTo = offset(); audio.load(); }
    return play();
});
byId('seek').onchange = event => run(() => seekLesson(Number(event.target.value)));
byId('back').onclick = () => run(() => segment() && seekLesson(lessonOffset() - Number(byId('jump').value) * 1000));
byId('forward').onclick = () => run(() => segment() && seekLesson(lessonOffset() + Number(byId('jump').value) * 1000));
byId('previous').onclick = () => run(() => moveSegment(index - 1));
byId('next').onclick = () => run(() => moveSegment(index + 1));
byId('previous-lesson').onclick = () => run(() => moveLesson(-1));
byId('next-lesson').onclick = () => run(() => moveLesson(1));
const panelNames = ['transcript', 'queue'];
for (const panel of panelNames) {
    byId(panel + '-toggle').onclick = () => {
        const open = byId(panel).hidden;
        panelNames.filter(other => other !== panel).forEach(other => setPanel(other, false));
        byId('player-options').open = false;
        if (open && !byId(panel).childElementCount) {
            byId(panel).append(panelHeader('Bản chép lời', () => setPanel(panel, false, true)), 'Chọn một bài để xem bản chép lời.');
        }
        setPanel(panel, open, true);
        if (open && panel === 'transcript') byId(panel).querySelector('[aria-current=true]')?.scrollIntoView({ block: 'center' });
    };
}
byId('player-options').addEventListener('toggle', () => {
    if (byId('player-options').open) panelNames.forEach(panel => setPanel(panel, false));
});
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || event.target.closest('dialog')) return;
    const open = panelNames.find(panel => !byId(panel).hidden);
    if (open) setPanel(open, false, true);
    else if (byId('player-options').open) {
        byId('player-options').open = false;
        byId('player-options').querySelector('summary').focus();
    } else if (byId('navigation-toggle').getAttribute('aria-expanded') === 'true') {
        toggleNavigation(false);
        byId('navigation-toggle').focus();
    }
});
function toggleNavigation(open) {
    byId('app-navigation').classList.toggle('is-open', open);
    byId('navigation-toggle').setAttribute('aria-expanded', String(open));
    byId('navigation-toggle').setAttribute('aria-label', open ? 'Đóng điều hướng' : 'Mở điều hướng');
}
byId('navigation-toggle').onclick = () => toggleNavigation(byId('navigation-toggle').getAttribute('aria-expanded') !== 'true');
const colorPreference = matchMedia('(prefers-color-scheme: dark)');
const currentTheme = () => document.documentElement.dataset.theme || (colorPreference.matches ? 'dark' : 'light');
const updateTheme = () => byId('theme-toggle').setAttribute('aria-pressed', String(currentTheme() === 'dark'));
byId('theme-toggle').onclick = () => {
    const theme = currentTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = theme;
    try { localStorage.setItem('companion:theme', theme); } catch {}
    updateTheme();
};
colorPreference.addEventListener('change', updateTheme);
updateTheme();
for (const [id, label] of [['previous-lesson', 'Bài trước'], ['next-lesson', 'Bài sau']]) {
    const button = control(label, () => byId(id).onclick());
    button.dataset.transport = id;
    byId('mobile-transport').append(button);
}
updateTransport();
document.addEventListener('play', event => {
    if (!event.target.matches?.('[data-studio-preview]')) return;
    audio.pause();
    document.querySelectorAll('[data-studio-preview]').forEach(preview => {
        if (preview !== event.target) preview.pause();
    });
}, true);

// Lessons being produced: refresh only their status, so open weeks and playback stay as they are.
setInterval(() => {
    if (document.hidden || !document.querySelector('[data-producing]')) return;
    const current = navigation;
    fetch('/roadmap').then(async response => {
        if (!response.ok || response.redirected) return;
        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (current !== navigation) return;
        for (const area of document.querySelectorAll('[data-production]')) {
            const next = fresh.querySelector(`[data-production="${area.dataset.production}"]`);
            if (next && next.innerHTML !== area.innerHTML) area.replaceChildren(...next.childNodes);
        }
    }).catch(() => {});
}, 3000);

async function navigate(url, push) {
    const current = ++navigation;
    const response = await fetch(url);
    if (response.redirected || !response.ok) return location.assign(response.url || url);
    const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
    const view = parsed.getElementById('content');
    if (!view) return location.assign(url);
    if (current !== navigation) return;
    byId('content').replaceChildren(...view.childNodes);
    document.title = parsed.title;
    toggleNavigation(false);
    refreshResume();
    if (push) history.pushState({}, '', url);
    gliding++;
    window.scrollTo(0, 0);
    byId('content').tabIndex = -1;
    byId('content').focus({ preventScroll: true });
    highlightNavigation();
}

function highlightNavigation() {
    for (const link of document.querySelectorAll('.sidebar nav a')) {
        const url = new URL(link.href);
        const conversation = new URL(location.href).searchParams.get('category') === 'conversation';
        const active = url.pathname === location.pathname && (url.pathname !== '/lessons' || url.searchParams.has('category') === conversation);
        if (active || (url.pathname === '/lessons' && !url.search && location.pathname.startsWith('/lessons/')) || (url.pathname === '/studio' && location.pathname.startsWith('/studio/'))) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    }
}

document.addEventListener('click', event => {
    const action = event.target.closest('[data-play],[data-play-recap],[data-add],[data-add-plan],[data-resume]');
    if (action?.hasAttribute('data-resume')) return run(() => segment() ? play() : restore(true));
    if (action?.hasAttribute('data-play-recap')) return run(() => openLesson('recap', null, true));
    if (action?.dataset.play) return run(() => openLesson(Number(action.dataset.play), null, true, action.dataset.playMode));
    if (action?.dataset.addPlan) return run(async () => {
        const lessons = action.dataset.addPlan.split(',').map(Number);
        await saveQueue([...new Set([...queue.map(item => item.lesson_id), ...lessons])].slice(0, 100));
        status('Đã thêm kế hoạch vào hàng đợi.');
    });
    if (action?.dataset.add) return run(async () => {
        await saveQueue([...new Set([...queue.map(item => item.lesson_id), Number(action.dataset.add)])]);
        status('Đã thêm vào hàng đợi.');
    });
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
        || link.origin !== location.origin || link.target || link.hasAttribute('download') || link.hash) return;
    event.preventDefault();
    run(() => navigate(link.href, true));
});
const confirmDialog = byId('confirm-dialog');
const confirmedForms = new WeakSet();
document.addEventListener('submit', event => {
    const form = event.target;
    if (form.closest('dialog')) return;
    if (form.dataset.confirm && !confirmedForms.delete(form)) {
        if (!confirmDialog.showModal) {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        } else {
            event.preventDefault();
            const submitter = event.submitter;
            byId('confirm-heading').textContent = form.dataset.confirm;
            confirmDialog.returnValue = '';
            confirmDialog.addEventListener('close', () => {
                if (confirmDialog.returnValue !== 'confirm' || !form.isConnected) return;
                confirmedForms.add(form);
                form.requestSubmit(submitter ?? undefined);
            }, { once: true });
            confirmDialog.showModal();
            return;
        }
    }
    if (event.defaultPrevented) return;
    const url = new URL(form.action);
    if (url.origin !== location.origin || ['/logout', '/settings/password'].includes(url.pathname)) return;
    event.preventDefault();
    const body = new FormData(form, event.submitter);
    if (form.method.toLowerCase() === 'get') {
        url.search = new URLSearchParams(body);
        run(() => navigate(url.href, true));
        return;
    }
    run(async () => {
        const current = ++navigation;
        const response = await fetch(url, { method: 'POST', body });
        const view = new DOMParser().parseFromString(await response.text(), 'text/html');
        const content = view.getElementById('content');
        if (!content) {
            if (response.redirected) location.assign(response.url);
            else status('Không lưu được dữ liệu. Hãy tải lại trang và thử lại.');
            return;
        }
        if (current !== navigation) return;
        for (const week of byId('content').querySelectorAll('.week-panel[id][open]')) {
            const next = content.querySelector('#' + week.id);
            if (next) next.open = true;
        }
        byId('content').replaceChildren(...content.childNodes);
        document.title = view.title;
        refreshResume();
        if (url.pathname === '/settings' && response.ok) {
            Object.assign(prefs, JSON.parse(view.body.dataset.preferences || '{}'));
            byId('speed').value = String(prefs.speed ?? 1);
            accumulate();
            audio.playbackRate = Number(byId('speed').value);
        }
        highlightNavigation();
    });
});
window.addEventListener('popstate', () => run(() => navigate(location.href, false)));
highlightNavigation();
run(async () => { queue = await api('/queue'); renderQueue(); });
run(async () => { await restore(false); await flushLedger(); });
