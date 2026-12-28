import { expect, test } from '@playwright/test';

async function login(page) {
    await page.goto('/login');
    await page.getByLabel('Email').fill('editor@example.test');
    await page.getByLabel('Mật khẩu').fill('browser-fixture-only');
    await page.getByRole('button', { name: 'Đăng nhập' }).click();
    await expect(page.getByRole('heading', { name: 'Học tiếng Anh qua từng lượt nghe' })).toBeVisible();
}

test('publishes real MP3, preserves app shell and resumes in a new browser context', async ({ page, browser }) => {
    await login(page);
    const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
    const request = page.request;
    const headers = { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' };
    await request.post('/studio', {
        headers, form: { week_id: 1, day: 1, title: 'Browser audio fixture', objective: 'Test only', category: 'it' },
    });
    await page.goto('/studio');
    const revision = await page.locator('form[action$="/publish"]').first().getAttribute('action');
    const segments = revision.replace('/publish', '/segments');
    const upload = await request.post(segments, { headers, multipart: {
        position: 1, type: 'sentence', language: 'en-US', spoken: 'Testing real MP3',
        audio: { name: 'silence.mp3', mimeType: 'audio/mpeg', buffer: (await import('node:fs')).readFileSync('tests/fixtures/silence.mp3') },
    } });
    expect(upload.ok()).toBeTruthy();
    expect((await request.post(segments, { headers, form: {
        position: 2, type: 'silence', language: 'vi-VN', pause: 5000,
    } })).ok()).toBeTruthy();
    expect((await request.post(revision, { headers })).ok()).toBeTruthy();

    await page.getByRole('link', { name: 'Thư viện bài học' }).click();
    await page.getByRole('link', { name: 'Browser audio fixture' }).click();
    await page.getByRole('button', { name: 'Phát từ đầu' }).click();
    await expect(page.getByRole('button', { name: 'Tạm dừng' })).toBeVisible();
    const audio = page.locator('audio');
    await expect.poll(() => audio.evaluate(node => node.currentTime)).toBeGreaterThan(1);
    const identity = await audio.elementHandle();
    await page.getByRole('link', { name: 'Tổng quan' }).click();
    await expect(page.getByRole('heading', { name: 'Mục tiêu hôm nay' })).toBeVisible();
    expect(await identity.evaluate(node => node === document.querySelector('audio') && !node.paused)).toBeTruthy();
    const sync = page.waitForResponse(response => response.url().endsWith('/progress') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Tạm dừng' }).click();
    expect((await sync).status()).toBe(204);
    const saved = await audio.evaluate(node => node.currentTime);
    await page.reload();
    await expect.poll(() => audio.evaluate(node => node.currentTime)).toBeGreaterThan(0);
    expect(Math.abs(await audio.evaluate(node => node.currentTime) - saved)).toBeLessThan(2);
    expect(await audio.evaluate(node => node.paused)).toBeTruthy();

    const separate = await browser.newPage();
    await login(separate);
    await expect.poll(() => separate.locator('audio').evaluate(node => node.currentTime)).toBeGreaterThan(0);
    expect(Math.abs(await separate.locator('audio').evaluate(node => node.currentTime) - saved)).toBeLessThan(2);
    await separate.getByRole('button', { name: 'Đoạn sau' }).click();
    await expect(separate.getByRole('status')).toContainText('Nói theo');
    await separate.getByRole('button', { name: 'Tạm dừng' }).click();
    const paused = await separate.locator('audio').evaluate(node => node.currentTime);
    await expect.poll(() => separate.locator('audio').evaluate(node => node.currentTime)).toBe(paused);
    await separate.getByRole('button', { name: 'Phát', exact: true }).click();
    await expect.poll(() => separate.locator('audio').evaluate(node => node.currentTime)).toBeGreaterThan(paused + 0.3);
    await separate.setViewportSize({ width: 390, height: 844 });
    expect(await separate.locator('body').evaluate(node => node.scrollWidth)).toBeLessThanOrEqual(390);
    await separate.getByLabel('Tốc độ phát').selectOption('2');
    expect(await separate.locator('audio').evaluate(node => node.playbackRate)).toBe(2);
    await separate.getByRole('button', { name: 'Đoạn trước' }).click();
    await expect(separate.getByRole('button', { name: 'Tạm dừng' })).toBeVisible();
    await separate.getByRole('button', { name: 'Tạm dừng' }).click();
    const media = separate.locator('audio');
    await expect.poll(() => media.evaluate(node => node.paused && node.readyState >= 2)).toBe(true);
    const beforeSeek = await media.evaluate(node => node.currentTime);
    await separate.getByRole('button', { name: 'Tua tới' }).click();
    await expect.poll(() => media.evaluate(node => node.currentTime)).toBeGreaterThan(beforeSeek + 9);
    expect(await media.evaluate(node => node.paused)).toBeTruthy();
    await separate.close();
});

test('voices change without the bar jumping and seeking spans the lesson', async ({ page }) => {
    await login(page);
    const pause = { type: 'silence', language: 'vi-VN', pause: 1500 };
    const lesson = await publish(page, 'Smooth fixture', [pause, pause, pause, pause]);
    await page.goto('/lessons/' + lesson);
    await page.evaluate(() => {
        const seen = window.seen = { heights: new Set(), labels: [], back: 0 };
        const seek = document.getElementById('seek');
        let last = 0;
        new MutationObserver(() => seen.labels.push(document.getElementById('play').title)).observe(document.getElementById('play'), { attributeFilter: ['title'] });
        (function frame() {
            seen.heights.add(document.querySelector('.player').offsetHeight);
            if (Number(seek.value) < last) seen.back++;
            last = Number(seek.value);
            requestAnimationFrame(frame);
        })();
    });
    await page.getByRole('button', { name: 'Phát từ đầu' }).click();
    const context = page.locator('#track-context');
    await expect(context).toContainText('Đoạn 4/4', { timeout: 15000 });
    expect(await page.locator('.player audio').getAttribute('src')).toMatch(/^blob:/);
    expect(await page.evaluate(() => ({ heights: window.seen.heights.size, labels: window.seen.labels, back: window.seen.back })))
        .toEqual({ heights: 1, labels: ['Tạm dừng'], back: 0 });
    await page.getByRole('button', { name: 'Tạm dừng' }).click();
    await page.getByRole('button', { name: 'Tua lùi' }).click();
    await expect(context).toContainText('Đoạn 1/4');
    await expect(page.locator('#total')).toHaveText('0:06');
    expect(await page.locator('.player audio').evaluate(node => node.paused)).toBe(true);
});

test('the transcript follows the line being read unless the reader scrolls', async ({ page }) => {
    await page.setViewportSize({ width: 1000, height: 600 });
    await login(page);
    const pause = { type: 'silence', language: 'vi-VN', pause: 1000 };
    const lesson = await publish(page, 'Follow fixture', Array(16).fill(pause));
    await page.goto('/lessons/' + lesson);
    const current = page.locator('[data-cue][aria-current=true]');
    await page.getByRole('button', { name: 'Phát từ đầu' }).click();
    await expect(current).toBeVisible();
    await page.locator('#transcript-toggle').click();
    await page.locator('#transcript article button').nth(11).click();
    await expect(current).toBeInViewport({ ratio: 1 });
    await expect(page.locator('#transcript [aria-current=true]')).toBeInViewport({ ratio: 1 });
    await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(200);
    await page.keyboard.press('Escape');
    await page.mouse.move(600, 300);
    await page.mouse.wheel(0, -5000);
    await expect.poll(() => page.evaluate(() => scrollY)).toBe(0);
    await page.waitForTimeout(2500);
    expect(await page.evaluate(() => scrollY)).toBe(0);
});

test('mobile navigation, keyboard panels and theme persist across screens', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await expect(page.getByRole('navigation', { name: 'Điều hướng chính' })).toBeHidden();
    await page.getByRole('button', { name: 'Mở điều hướng' }).click();
    await page.getByRole('button', { name: 'Giao diện' }).click();
    const theme = await page.locator('html').getAttribute('data-theme');
    expect(['light', 'dark']).toContain(theme);
    await page.getByRole('link', { name: 'Thư viện bài học' }).click();
    await expect(page).toHaveTitle(/Thư viện bài học/);
    await expect(page.getByRole('navigation', { name: 'Điều hướng chính' })).toBeHidden();
    const queue = page.getByRole('button', { name: 'Hàng đợi', exact: true });
    await queue.click();
    await expect(page.getByRole('region', { name: 'Hàng đợi phát' }).getByRole('button', { name: 'Đóng' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(queue).toBeFocused();
    await expect(queue).toHaveAttribute('aria-expanded', 'false');
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
});

async function publish(page, title, segments) {
    const headers = { 'X-CSRF-TOKEN': await page.locator('meta[name=csrf-token]').getAttribute('content'), Accept: 'application/json' };
    await page.request.post('/studio', { headers, form: { week_id: 1, day: 1, title, objective: 'Test only', category: 'office' } });
    await page.goto('/studio');
    const action = await page.locator('form[action$="/publish"]').first().getAttribute('action');
    for (const [at, segment] of segments.entries()) {
        const response = await page.request.post(action.replace('/publish', '/segments'), { headers, multipart: { position: at + 1, ...segment } });
        expect(response.ok()).toBeTruthy();
    }
    expect((await page.request.post(action, { headers })).ok()).toBeTruthy();
    const lessons = await page.request.get('/lessons?q=' + encodeURIComponent(title));
    return Number((await lessons.text()).match(/href="\/lessons\/(\d+)"/)[1]);
}

async function officeMilliseconds(page) {
    const rows = (await (await page.request.get('/analytics/export')).text()).trim().split('\n').map(row => row.split(','));
    const column = rows[0].indexOf('office_ms');
    return rows.slice(1).reduce((sum, row) => sum + Number(row[column]), 0);
}

test('listening time survives a lost connection and another active device', async ({ page, browser }) => {
    await login(page);
    const { readFileSync } = await import('node:fs');
    const lesson = await publish(page, 'Offline fixture', [{ type: 'sentence', language: 'en-US', spoken: 'Offline audio',
        audio: { name: 'silence.mp3', mimeType: 'audio/mpeg', buffer: readFileSync('tests/fixtures/silence.mp3') } }]);
    await page.goto('/lessons/' + lesson);
    await page.getByRole('button', { name: 'Phát từ đầu' }).click();
    const audio = page.locator('.player audio');
    await expect.poll(() => audio.evaluate(node => node.currentTime)).toBeGreaterThan(0.5);
    await page.context().setOffline(true);
    await expect(page.locator('#status')).toContainText('Ngoại tuyến');
    const from = await audio.evaluate(node => node.currentTime);
    await expect.poll(() => audio.evaluate(node => node.currentTime)).toBeGreaterThan(from + 2);
    await page.getByRole('button', { name: 'Tạm dừng' }).click();
    const ledger = () => page.evaluate(() => JSON.parse(localStorage.getItem('companion:ledger:' + document.body.dataset.user) || '[]'));
    await expect(page.getByRole('button', { name: 'Phát', exact: true })).toBeVisible();
    const kept = (await ledger()).reduce((sum, slice) => sum + slice.duration, 0);
    expect(kept).toBeGreaterThan(1900);

    const other = await browser.newPage();
    await login(other);
    const before = await officeMilliseconds(other);
    await other.request.post('/playback', { headers: { 'X-CSRF-TOKEN': await other.locator('meta[name=csrf-token]').getAttribute('content') } });
    await page.context().setOffline(false);
    await expect.poll(async () => (await ledger()).length).toBe(0);
    const synced = await officeMilliseconds(other) - before;
    expect(Math.abs(synced - kept)).toBeLessThan(400);
    await page.reload();
    await expect(page.locator('#track')).not.toBeEmpty();
    expect(await officeMilliseconds(other) - before).toBe(synced);
    await other.close();
});

test('queue advances on its own and loop modes repeat', async ({ page }) => {
    await login(page);
    const pause = { type: 'silence', language: 'vi-VN', pause: 1000 };
    const first = await publish(page, 'Queue first', [pause]);
    const second = await publish(page, 'Queue second', [pause]);
    await page.goto('/lessons/' + first);
    await page.evaluate(async lessons => {
        await fetch('/queue', { method: 'PUT', body: JSON.stringify({ lessons }), headers: { Accept: 'application/json',
            'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
    }, [first, second]);
    await page.reload();
    await expect(page.locator('#next-lesson')).toBeEnabled();
    const mode = value => page.locator('#repeat').evaluate((node, next) => { node.value = next; }, value);
    const track = page.locator('#track');
    await page.evaluate(() => {
        window.tracks = [];
        document.querySelector('.player audio').addEventListener('playing', () => window.tracks.push(document.getElementById('track').textContent));
    });
    const tracks = () => page.evaluate(() => window.tracks);
    await page.getByRole('button', { name: 'Phát từ đầu' }).click();
    await expect(track).toHaveText('Queue second');
    await mode('queue');
    await expect.poll(async () => (await tracks()).slice(0, 3)).toEqual(['Queue first', 'Queue second', 'Queue first']);
    await mode('lesson');
    const looping = (await tracks()).length;
    await expect.poll(async () => (await tracks()).length).toBeGreaterThan(looping + 1);
    expect(new Set((await tracks()).slice(looping)).size).toBe(1);
    await mode('stop-lesson');
    await expect.poll(() => page.locator('.player audio').evaluate(node => node.ended)).toBe(true);
    await expect(page.getByRole('button', { name: 'Phát', exact: true })).toBeVisible();
});

test('editor manages vocabulary and weeks on a phone-sized screen', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto('/studio/vocabulary');
    await page.getByLabel('Từ hoặc cấu trúc').fill('stand-up');
    await page.getByLabel('Nghĩa', { exact: true }).fill('Buổi họp nhanh');
    await page.getByLabel('Ví dụ').fill('Let us discuss it after the stand-up.');
    await page.getByLabel('Câu gốc trong bài').selectOption({ label: 'I review the new requests before our stand-up.' });
    await page.getByRole('button', { name: 'Lưu mục' }).click();
    await expect(page.getByRole('heading', { name: 'stand-up' })).toBeVisible();
    await page.getByRole('link', { name: 'Sửa stand-up' }).click();
    await expect(page.getByRole('heading', { name: 'Sửa mục' })).toBeVisible();
    await expect(page.locator('textarea[name=meaning]')).toHaveValue('Buổi họp nhanh');
    expect(await page.locator('body').evaluate(node => node.scrollWidth)).toBeLessThanOrEqual(390);
    await page.goto('/studio/curriculum');
    await page.getByText('Thêm tuần 13').click();
    expect(await page.locator('body').evaluate(node => node.scrollWidth)).toBeLessThanOrEqual(390);
});

test('due items play as one recap and resume in their own lesson', async ({ page }) => {
    await login(page);
    const { readFileSync } = await import('node:fs');
    const lesson = await publish(page, 'Recap source', [{ type: 'sentence', language: 'en-US', spoken: 'Recap sentence',
        audio: { name: 'silence.mp3', mimeType: 'audio/mpeg', buffer: readFileSync('tests/fixtures/silence.mp3') } }]);
    await page.goto('/studio/vocabulary');
    await page.getByLabel('Từ hoặc cấu trúc').fill('recap term');
    await page.locator('textarea[name=meaning]').fill('Mục ôn');
    await page.locator('textarea[name=example]').fill('Recap sentence');
    await page.getByLabel('Câu gốc trong bài').selectOption({ label: 'Recap sentence' });
    await page.getByRole('button', { name: 'Lưu mục' }).click();
    await expect(page.getByRole('heading', { name: 'recap term' })).toBeVisible();
    await page.goto('/knowledge?q=recap');
    await page.getByRole('button', { name: 'Lưu để ôn' }).click();
    await page.getByRole('link', { name: 'Đã lưu để ôn' }).click();
    await page.getByRole('button', { name: /^Nghe ôn/ }).click();
    await expect(page.locator('#track')).toHaveText('Ôn tập các mục đến hạn');
    await expect.poll(() => page.locator('.player audio').evaluate(node => node.currentTime)).toBeGreaterThan(1);
    const sync = page.waitForResponse(response => response.url().endsWith('/progress') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Tạm dừng' }).click();
    expect((await sync).status()).toBe(204);
    expect((await (await page.request.get('/progress')).json()).lesson_id).toBe(lesson);
    await page.reload();
    await expect(page.locator('#track')).toHaveText('Recap source');
});
