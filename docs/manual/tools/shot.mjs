// Pengambil tangkapan layar untuk manual. Tanpa dependensi npm: Chrome headless lewat CDP (WebSocket bawaan Node 24).
// Pakai: OUT=<folder> PORT=<port> BASE=http://127.0.0.1:8010 node shot.mjs <berkas.json> [nama ...]
import { spawn } from 'node:child_process';
import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const OUT = process.env.OUT ?? './out';
const PORT = Number(process.env.PORT ?? 9333);
const BASE = (process.env.BASE ?? 'http://127.0.0.1:8010').replace(/\/$/, '');
const CHROME = process.env.CHROME ?? '/usr/bin/google-chrome';
const OFFICE = (process.env.OFFICE ?? '-6.3842,106.7131').split(',').map(Number); // koordinat Kantor Pusat (data demo)
const PASSWORD = process.env.DEMO_PASSWORD ?? 'demo-12345';
const [, , file, ...only] = process.argv;
if (!file) {
    console.error('Pakai: OUT=<folder> PORT=<port> BASE=<url> node shot.mjs <berkas.json> [nama ...]');
    process.exit(2);
}
const spec = JSON.parse(readFileSync(file, 'utf8'));
const shots = spec.shots.filter((s) => only.length === 0 || only.includes(s.name));
mkdirSync(OUT, { recursive: true });

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const profile = mkdtempSync(join(tmpdir(), 'shot-'));
const chrome = spawn(CHROME, [`--remote-debugging-port=${PORT}`, `--user-data-dir=${profile}`, '--headless=new', '--no-first-run', '--no-default-browser-check', '--disable-gpu', '--hide-scrollbars', '--force-color-profile=srgb', '--lang=id-ID', 'about:blank'], { stdio: 'ignore' });
const cleanup = () => {
    chrome.kill();
    try { rmSync(profile, { recursive: true, force: true }); } catch {}
};
process.on('exit', cleanup);
process.on('SIGINT', () => process.exit(130));

// --- CDP -------------------------------------------------------------------------------------------------------------------------------
async function connect() {
    for (let i = 0; i < 100; i++) {
        try {
            const v = await (await fetch(`http://127.0.0.1:${PORT}/json/version`)).json();
            const ws = new WebSocket(v.webSocketDebuggerUrl);
            await new Promise((ok, no) => { ws.onopen = ok; ws.onerror = no; });
            return ws;
        } catch { await sleep(150); }
    }
    throw new Error('Chrome tidak bisa dihubungi');
}
const ws = await connect();
let seq = 0;
const pending = new Map();
const listeners = [];
ws.onmessage = (m) => {
    const d = JSON.parse(m.data);
    if (d.id && pending.has(d.id)) {
        const { ok, no } = pending.get(d.id);
        pending.delete(d.id);
        d.error ? no(new Error(d.error.message)) : ok(d.result);
    } else if (d.method) listeners.forEach((l) => l(d));
};
const send = (method, params = {}, sessionId) => new Promise((ok, no) => {
    const id = ++seq;
    pending.set(id, { ok, no });
    ws.send(JSON.stringify({ id, method, params, sessionId }));
});

class Page {
    constructor(sessionId) { this.s = sessionId; }
    cmd(method, params) { return send(method, params, this.s); }
    async eval(expression) {
        const r = await this.cmd('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description ?? r.exceptionDetails.text);
        return r.result.value;
    }
    loaded() {
        return new Promise((ok) => {
            const l = (d) => { if (d.sessionId === this.s && d.method === 'Page.loadEventFired') { listeners.splice(listeners.indexOf(l), 1); ok(); } };
            listeners.push(l);
            setTimeout(ok, 20000);
        });
    }
    async goto(url) {
        const done = this.loaded();
        await this.cmd('Page.navigate', { url });
        await done;
        await this.eval('document.fonts.ready.then(() => true)');
    }
}

const contexts = new Map(); // pengguna -> { ctxId, page }
async function pageFor(user) {
    if (contexts.has(user)) return contexts.get(user);
    const { browserContextId } = await send('Target.createBrowserContext');
    const { targetId } = await send('Target.createTarget', { url: 'about:blank', browserContextId });
    const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
    const page = new Page(sessionId);
    await page.cmd('Page.enable');
    await page.cmd('Runtime.enable');
    await send('Browser.grantPermissions', { origin: new URL(BASE).origin, permissions: ['geolocation'], browserContextId }).catch(() => {});
    await page.cmd('Emulation.setTimezoneOverride', { timezoneId: 'Asia/Jakarta' });
    await page.cmd('Emulation.setLocaleOverride', { locale: 'id-ID' }).catch(() => {});
    await page.cmd('Emulation.setDeviceMetricsOverride', { width: 1360, height: 850, deviceScaleFactor: 1.5, mobile: false });
    if (user !== 'anon') await login(page, user);
    const entry = { browserContextId, page };
    contexts.set(user, entry);
    return entry;
}

async function login(page, user) {
    await page.goto(`${BASE}/admin/login`);
    await page.eval(`(async () => {
        const set = (el, v) => { Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(el, v); el.dispatchEvent(new Event('input', { bubbles: true })); };
        set(document.querySelector('input[type=email],input[name=email]'), ${JSON.stringify(`${user}@contoh.test`)});
        set(document.querySelector('input[type=password]'), ${JSON.stringify(PASSWORD)});
        document.querySelector('form').requestSubmit();
    })()`);
    for (let i = 0; i < 60; i++) {
        await sleep(250);
        const path = await page.eval('location.pathname');
        if (!path.startsWith('/admin/login')) { await sleep(500); return; }
    }
    throw new Error(`login ${user} gagal`);
}

// --- Penanda angka ---------------------------------------------------------------------------------------------------------------------
const MARKS = (marks, mobile) => `(() => {
    const R = ${mobile ? 12 : 10}, RED = '#d32f2f', missing = [];
    const visible = (el) => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none'; };
    const find = (m) => {
        let el = null;
        if (m.selector) {
            const all = [...document.querySelectorAll(m.selector)].filter(visible);
            el = all[m.nth ?? 0] ?? null;
        } else {
            const q = String(m.text).toLowerCase();
            const has = (e) => (e.innerText ?? '').toLowerCase().includes(q) || (e.getAttribute('placeholder') ?? '').toLowerCase().includes(q) || (e.getAttribute('aria-label') ?? '').toLowerCase().includes(q) || (e.value ?? '').toString().toLowerCase().includes(q);
            const cands = [...(m.scope === 'body' ? document.body : (document.querySelector('main') ?? document.body)).querySelectorAll('*')].filter((e) => !['SCRIPT', 'STYLE', 'NOSCRIPT', 'HTML', 'BODY'].includes(e.tagName) && visible(e) && has(e));
            const leaf = cands.filter((e) => ![...e.children].some((c) => cands.includes(c)));
            el = leaf[m.nth ?? 0] ?? null;
        }
        if (el && m.closest) el = el.closest(m.closest) ?? el;
        for (let i = 0; el && i < (m.up ?? 0); i++) el = el.parentElement ?? el;
        return el;
    };
    for (const m of ${JSON.stringify(marks)}) {
        const el = find(m);
        if (!el) { missing.push(m.text ?? m.selector); continue; }
        const r = el.getBoundingClientRect();
        const box = document.createElement('div');
        box.setAttribute('data-shot-mark', '');
        box.style.cssText = 'position:fixed;pointer-events:none;z-index:2147483647;border:2px solid ' + RED + ';box-sizing:border-box;left:' + (r.left - 3) + 'px;top:' + (r.top - 2) + 'px;width:' + (r.width + 6) + 'px;height:' + (r.height + 4) + 'px;';
        const badge = document.createElement('div');
        badge.setAttribute('data-shot-mark', '');
        const side = r.height < 34 && r.left - 2 * R - 3 >= 3; /* sasaran pendek: lencana di sisi kiri agar huruf pertama tidak tertutup */
        let left = side ? r.left - 2 * R - 3 : Math.min(Math.max(r.left - R, 3), innerWidth - 2 * R - 3), top = side ? r.top + (r.height - 2 * R) / 2 : Math.min(Math.max(r.top - R, 3), innerHeight - 2 * R - 3);
        if (m.corner === 'tr') { left = Math.min(r.right - R, innerWidth - 2 * R - 3); top = Math.max(r.top - R, 3); }
        badge.textContent = String(m.n);
        badge.style.cssText = 'position:fixed;pointer-events:none;z-index:2147483647;border-radius:50%;background:' + RED + ';color:#fff;font:700 ' + (R + 1) + 'px/' + (2 * R) + 'px Arial,sans-serif;text-align:center;width:' + 2 * R + 'px;height:' + 2 * R + 'px;left:' + left + 'px;top:' + top + 'px;box-shadow:0 0 0 1.5px #fff;';
        document.body.append(box, badge);
    }
    return missing;
})()`;

// --- Jalankan --------------------------------------------------------------------------------------------------------------------------
let failed = 0;
for (const s of shots) {
    try {
        const user = s.user ?? 'anon';
        const { browserContextId, page } = await pageFor(user);
        const mobile = !!s.mobile;
        const width = mobile ? 390 : 1360;
        const height = s.height ?? (mobile ? 844 : 850);
        await page.cmd('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: mobile ? 2 : 1.5, mobile });
        await page.cmd('Emulation.setUserAgentOverride', mobile
            ? { userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36', acceptLanguage: 'id-ID,id', platform: 'Linux armv8l' }
            : { userAgent: (await page.eval('navigator.userAgent')).replace('HeadlessChrome', 'Chrome'), acceptLanguage: 'id-ID,id' });
        await page.cmd('Emulation.setTouchEmulationEnabled', { enabled: mobile, maxTouchPoints: mobile ? 5 : 1 });
        await page.cmd('Emulation.setLocaleOverride', { locale: 'id-ID' }).catch(() => {});
        await page.cmd('Emulation.setGeolocationOverride', { latitude: OFFICE[0], longitude: OFFICE[1], accuracy: 12 });

        await page.goto(s.url.startsWith('http') ? s.url : BASE + s.url);
        await sleep(s.wait ?? 1200);
        await page.eval(`(() => { const st = document.createElement('style'); st.textContent = '[class*=ScrollArea-scrollbar]{display:none !important}'; document.head.append(st); })()`);
        if (s.hide?.length) await page.eval(`(() => { const st = document.createElement('style'); st.textContent = ${JSON.stringify(s.hide.map((h) => `${h}{display:none !important}`).join('\n'))}; document.head.append(st); })()`);
        for (const step of s.steps ?? []) {
            await page.eval(step);
            await sleep(s.stepWait ?? 700);
        }
        if (s.fullPage) {
            const full = await page.eval('Math.ceil(Math.max(document.documentElement.scrollHeight, document.body.scrollHeight))');
            await page.cmd('Emulation.setDeviceMetricsOverride', { width, height: Math.min(full, 16000), deviceScaleFactor: mobile ? 2 : 1.5, mobile });
            await sleep(500);
        }
        let missing = [];
        if (s.marks?.length) missing = await page.eval(MARKS(s.marks, mobile));
        const shot = await page.cmd('Page.captureScreenshot', { format: 'jpeg', quality: 86 });
        writeFileSync(join(OUT, `${s.name}.jpg`), Buffer.from(shot.data, 'base64'));
        if (missing.length) { failed++; missing.forEach((m) => console.log(`! TIDAK KETEMU ${s.name}: ${m}`)); } else console.log(`ok ${s.name}`);
    } catch (e) {
        failed++;
        console.log(`! GAGAL ${s.name}: ${e.message}`);
    }
}
process.exit(failed ? 1 : 0);
