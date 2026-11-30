/**
 * Chụp ảnh trang chủ cho từng thành viên để kiểm tra feature flag chọn giao diện.
 *
 * Cài một lần (ở thư mục bất kỳ):
 *   npm i -D playwright && npx playwright install chromium
 *
 * Chạy:
 *   SITE=http://127.0.0.1:8080 USERS="sinhvien_a:Test@123456,sinhvien_b:Test@123456" node tools/feature-flag/screenshot-ab.mjs
 *
 * Ảnh lưu vào thư mục ff-screens/: guest.png và <username>.png (cả bản desktop và mobile).
 */
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const SITE = (process.env.SITE || 'http://127.0.0.1:8080').replace(/\/$/, '');
const USERS = (process.env.USERS || 'sinhvien_a:Test@123456,sinhvien_b:Test@123456')
    .split(',').map(s => s.trim()).filter(Boolean)
    .map(s => { const i = s.indexOf(':'); return { user: s.slice(0, i), pass: s.slice(i + 1) }; });
const OUT = process.env.OUT || 'ff-screens';
const VIEWPORTS = { desktop: { width: 1366, height: 900 }, mobile: { width: 390, height: 844 } };

mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();

async function shoot(name, login) {
    for (const [vp, size] of Object.entries(VIEWPORTS)) {
        const ctx = await browser.newContext({ viewport: size });
        const page = await ctx.newPage();
        if (login) {
            await page.goto(`${SITE}/index.php?nv=users&op=login`);
            await page.fill('input[name="nv_login"]', login.user);
            await page.fill('input[name="nv_password"]', login.pass);
            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('form [type="submit"]').first().click()
            ]);
        }
        await page.goto(`${SITE}/`, { waitUntil: 'networkidle' });
        const theme = await page.evaluate(() => {
            const link = [...document.querySelectorAll('link[rel="stylesheet"]')].map(l => l.href).find(h => /\/themes\/[^/]+\/css\/style/.test(h));
            return link ? link.match(/\/themes\/([^/]+)\//)[1] : '?';
        });
        const file = `${OUT}/${name}-${vp}.png`;
        await page.screenshot({ path: file, fullPage: true });
        console.log(`${name} (${vp}): giao diện ${theme} -> ${file}`);
        await ctx.close();
    }
}

await shoot('guest', null);
for (const u of USERS) {
    await shoot(u.user, u);
}
await browser.close();
