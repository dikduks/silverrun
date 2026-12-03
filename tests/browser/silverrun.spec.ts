import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

async function login(page: Page) {
    await page.goto('/');
    await page.getByLabel('Email').fill('admin.qa@silverrun.test');
    await page.getByLabel('Kata sandi').fill(process.env.SILVERRUN_BROWSER_PASSWORD!);
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Dashboard Undian' })).toBeVisible();
}

test('konsol dan stage terpisah, pairing, Reverb, hasil tetap saat offline, ekspor', async ({ page, browser }, info) => {
    test.setTimeout(90_000);
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    const stageContext = await browser.newContext({ viewport: { width: 1920, height: 1080 } });
    const stage = await stageContext.newPage();
    stage.on('pageerror', error => errors.push(error.message));
    const messages: string[] = [];
    stage.on('websocket', socket => socket.on('framereceived', frame => messages.push(String(frame.payload))));
    const local = (url: string) => url.startsWith('http://127.0.0.1:8181');
    const external: string[] = [];
    for (const context of [page.context(), stageContext]) {
        await context.route('http**/*', route => {
            if (local(route.request().url())) return route.continue();
            external.push(route.request().url());
            return route.abort();
        });
    }

    try {
        await login(page);
        await expect(page.getByRole('img', { name: /Banner resmi/ })).toBeVisible();
        await page.getByRole('button', { name: 'Pasangkan layar' }).click();
        await page.getByRole('button', { name: 'Buat kode' }).click();
        const code = await page.locator('.pair-code').textContent();
        await page.getByRole('button', { name: 'Tutup' }).click();
        await stage.goto('http://127.0.0.1:8181/stage');
        await expect(stage.getByRole('heading', { name: 'Pasangkan panggung' })).toBeVisible();
        await stage.getByLabel('Kode panggung').fill(code!.match(/\d{8}/)![0]);
        await stage.getByRole('button', { name: 'Sambungkan' }).click();
        await expect(stage.getByText('ARE YOU READY, RUNNERS?')).toBeVisible();
        await expect.poll(() => messages.some(frame => frame.includes('subscription_succeeded'))).toBeTruthy();
        await stage.getByRole('button', { name: 'Aktifkan audio panggung' }).click();
        await expect(stage.getByRole('button', { name: 'Bisukan audio panggung' })).toBeVisible();
        await stage.getByRole('button', { name: 'Layar penuh', exact: true }).click();
        await expect(stage.getByRole('button', { name: 'Keluar layar penuh' })).toBeAttached();

        await page.getByRole('combobox', { name: 'Doorprize', exact: true }).selectOption({ label: 'Simulasi · Hadiah Simulasi (30 tersedia)' });
        await page.getByLabel('Jumlah pemenang').fill('23');
        await page.getByRole('button', { name: 'Pratinjau hadiah' }).click();
        await expect(stage.getByRole('heading', { name: 'Hadiah Simulasi' })).toBeVisible();
        await page.evaluate(() => scrollTo(0, 0));
        await page.screenshot({ path: info.outputPath('dashboard.png'), fullPage: true });

        await page.getByRole('button', { name: 'SPIN NOW' }).click();
        await expect.poll(() => messages.some(frame => frame.includes('DrawStarted'))).toBeTruthy();
        await expect(stage.locator('.stage-countdown')).toBeVisible();
        await expect(stage.locator('.digit.rolling').first()).toBeVisible();
        await page.getByRole('button', { name: 'STOP', exact: true }).click();
        await expect(stage.getByText('CONGRATULATIONS!')).toBeVisible();
        await expect(stage.getByTestId('winner-grid').locator('.number-reel')).toHaveCount(12);
        await stage.screenshot({ path: info.outputPath('stage-winner.png') });

        await page.getByRole('button', { name: 'Tampilkan berikutnya' }).click();
        await expect(stage.getByTestId('winner-grid').locator('.number-reel')).toHaveCount(11);
        const tickets = await stage.getByTestId('winner-grid').locator('.number-reel').evaluateAll(reels => reels.map(r => r.getAttribute('aria-label')));
        await stageContext.setOffline(true);
        await expect(stage.getByText('CONGRATULATIONS!')).toBeVisible();
        await expect(stage.getByTestId('winner-grid').locator('.number-reel')).toHaveCount(11);

        await stageContext.setOffline(false);
        await stage.reload();
        await expect(stage.getByTestId('winner-grid').locator('.number-reel')).toHaveCount(11);
        expect(await stage.getByTestId('winner-grid').locator('.number-reel').evaluateAll(reels => reels.map(r => r.getAttribute('aria-label')))).toEqual(tickets);
        page.once('dialog', dialog => dialog.accept());
        await page.getByRole('button', { name: /Konfirmasi semua yang hadir/ }).click();
        await expect(page.getByText('Sesi selesai')).toBeVisible();
        await page.getByRole('link', { name: 'Riwayat Pemenang' }).click();
        await page.getByRole('combobox', { name: 'Kategori pemenang' }).selectOption('Simulasi');
        await page.getByRole('button', { name: 'Tampilkan ke panggung' }).click();
        await expect(stage.getByRole('heading', { name: 'Simulasi', exact: true })).toBeVisible();
        await expect(stage.locator('.stage-history li')).toHaveCount(6);
        await expect(stage.getByText('23 pemenang · Halaman 1 / 4')).toBeVisible();
        await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
        await expect(stage.getByText('23 pemenang · Halaman 2 / 4')).toBeVisible();
        expect(await stage.locator('.stage-header img, .stage-sponsors').evaluateAll(images =>
            images.length === 3 && images.every(image => image instanceof HTMLImageElement && image.complete && image.naturalWidth > 0))).toBeTruthy();
        await stage.screenshot({ path: info.outputPath('stage-history.png') });
        await page.getByRole('button', { name: 'Akhiri tayangan' }).click();
        await expect(stage.getByText('ARE YOU READY, RUNNERS?')).toBeVisible();
        const download = page.waitForEvent('download');
        await page.getByRole('link', { name: 'Ekspor Excel' }).click();
        expect((await download).suggestedFilename()).toBe('hasil-silver-run.xlsx');
        expect(errors).toEqual([]);
        expect(external).toEqual([]);
    } finally { await stageContext.close(); }
});

test('layout 1080p untuk banyak pemenang dan nomor panjang dengan fallback polling', async ({ page }, info) => {
    await page.setViewportSize({ width: 1920, height: 1080 });
    await page.routeWebSocket('ws://127.0.0.1:8090/**', socket => socket.close());
    let count = 1;
    let width = 4;
    let revision = 1;
    await page.route('**/api/stage/state', route => route.fulfill({ json: {
        event_id: 1, event_name: 'Polkesma Silver Run 2026', event_date: '2026-12-05', phase: 'winner', revision,
        server_time: new Date().toISOString(), reveal_at: new Date(0).toISOString(), session_id: revision,
        page_index: 0, page_count: count === 12 ? 2 : 1,
        prize: { name: 'Hadiah simulasi', category: 'Simulasi', theme: 'normal', sponsor: null },
        settings: { confetti: false, digit_count: width, sound: false },
        numbers: Array.from({ length: count }, (_, i) => String(i + 1).padStart(width, '0')),
    } }));
    await page.goto('/stage');
    const grid = page.getByTestId('winner-grid');
    for (const [numberCount, digitLength] of [[1, 4], [2, 4], [6, 4], [12, 4], [20, 4], [4, 32]]) {
        count = numberCount;
        width = digitLength;
        revision++;
        await expect(grid.locator('.number-reel')).toHaveCount(count);
        await expect(grid.locator('.number-reel').first().locator('.digit')).toHaveCount(width);
        const inside = await grid.locator('.digit').evaluateAll(digits => digits.every(digit => {
            const rect = digit.getBoundingClientRect();
            return rect.x >= 0 && rect.y >= 0 && rect.right <= innerWidth && rect.bottom <= innerHeight && rect.width >= 8;
        }));
        expect(inside).toBeTruthy();
    }
    await page.screenshot({ path: info.outputPath('wide-tickets.png') });
});

test('admin mengimpor nomor dan menambahkan akun melalui konsol', async ({ page }) => {
    test.setTimeout(60_000);
    await login(page);
    await page.getByRole('link', { name: 'Data Nomor Undian' }).click();
    await page.getByRole('button', { name: 'Impor Excel' }).click();
    await page.getByLabel('Spreadsheet peserta').setInputFiles({
        name: 'peserta-qa.csv', mimeType: 'text/csv', buffer: Buffer.from('Bib,nama_peserta\n0001,Peserta QA\n'),
    });
    await page.getByText('Sesuaikan header kolom').click();
    await page.getByRole('textbox', { name: 'Nomor undian', exact: true }).fill('Bib');
    await page.getByRole('button', { name: 'Periksa file' }).click();
    await expect(page.getByText('1 baris · 1 valid · 0 kosong')).toBeVisible();
    await page.getByRole('button', { name: 'Impor 1 nomor' }).click();
    await expect(page.getByRole('dialog', { name: 'Impor Excel peserta' })).toBeHidden();
    await expect(page.getByRole('cell', { name: '0001', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Pengaturan', exact: true }).click();
    await page.getByRole('button', { name: 'Tambah akun' }).click();
    const form = page.getByRole('dialog', { name: 'Tambah akun panitia' });
    await form.getByLabel('Nama', { exact: true }).fill('Operator QA');
    await form.getByLabel('Email', { exact: true }).fill('operator.qa@silverrun.test');
    await form.getByLabel('Kata sandi', { exact: true }).fill(process.env.SILVERRUN_BROWSER_PASSWORD!);
    await form.getByLabel('Ulangi kata sandi').fill(process.env.SILVERRUN_BROWSER_PASSWORD!);
    await form.getByRole('button', { name: 'Simpan akun' }).click();
    await expect(page.getByRole('cell', { name: 'operator.qa@silverrun.test' })).toBeVisible();
    await page.getByRole('button', { name: 'Ubah email dan kata sandi' }).click();
    const credentials = page.getByRole('dialog', { name: 'Ubah email dan kata sandi admin' });
    await credentials.getByLabel('Email admin').fill('admin.baru@silverrun.test');
    await credentials.getByLabel('Kata sandi saat ini').fill(process.env.SILVERRUN_BROWSER_PASSWORD!);
    await credentials.getByLabel('Kata sandi baru (opsional)', { exact: true }).fill('b4ru');
    await credentials.getByLabel('Ulangi kata sandi baru').fill('b4ru');
    await credentials.getByRole('button', { name: 'Simpan perubahan akun' }).click();
    await expect(page.getByText('Perubahan akun tersimpan.')).toBeVisible();
    await page.getByRole('button', { name: 'Keluar', exact: true }).click();
    await page.getByLabel('Email').fill('admin.baru@silverrun.test');
    await page.getByLabel('Kata sandi').fill('b4ru');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await expect(page.getByText('Akun administrator saya')).toBeVisible();
});

test('awarding BIB tersimpan dan ditayangkan di panggung', async ({ page }) => {
    test.setTimeout(60_000);
    await login(page);
    await page.getByRole('link', { name: 'Awarding', exact: true }).click();
    await page.getByRole('button', { name: 'Tambah awarding', exact: true }).click();
    const award = page.getByRole('dialog', { name: 'Tambah awarding', exact: true });
    await award.getByLabel('Jenis awarding').fill('Juara Putra');
    await award.getByLabel('Penghargaan / peringkat').fill('Juara 1');
    await award.getByLabel('Nomor BIB').fill('0042');
    await award.getByRole('button', { name: 'Simpan awarding' }).click();
    await expect(award).toBeHidden({ timeout: 15_000 });
    await page.getByRole('button', { name: 'Tampilkan ke panggung' }).click();
    const stage = await page.context().newPage();
    await stage.goto('/stage');
    await expect(stage.getByRole('heading', { name: 'Juara Putra', exact: true })).toBeVisible({ timeout: 15_000 });
    await expect(stage.locator('.stage-award strong')).toHaveText('0042');
    await stage.reload();
    await expect(stage.locator('.stage-award strong')).toHaveText('0042');
    await stage.close();
});
