import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { existsSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

async function waitFor(predicate) {
    for (let i = 0; i < 80; i++) {
        try { if (await predicate()) return; } catch { /* navigation may replace the document */ }
        await delay(125);
    }
    throw new Error('Browser wait expired');
}

export async function browserCases({ output, base, port, test, blocked, users, password, sql }, { tour, departure, booking }) {
    const edgePath = process.env.FLYHIGH_QA_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
    if (!existsSync(edgePath)) {
        blocked('Edge browser screenshots and interaction', 'Set FLYHIGH_QA_EDGE to an installed Chromium browser.');
        return;
    }
    const debugPort = await port();
    const edge = spawn(edgePath, ['--headless=new','--no-first-run','--disable-background-networking','--disable-gpu',
        '--remote-debugging-port=' + debugPort,'--user-data-dir=' + join(output, 'edge'), 'about:blank'], {
        windowsHide: true, stdio: 'ignore',
    });
    let ws;
    try {
        const pending = new Map(), exceptions = [], networkFailures = [];
        let sequence = 0, target;
        await waitFor(async () => {
            target = (await (await fetch('http://127.0.0.1:' + debugPort + '/json/list')).json()).find(item => item.type === 'page');
            return target;
        });
        ws = new WebSocket(target.webSocketDebuggerUrl);
        await new Promise((ok, fail) => { ws.addEventListener('open', ok, { once: true }); ws.addEventListener('error', fail, { once: true }); });
        ws.addEventListener('message', ({ data }) => {
            const event = JSON.parse(data);
            if (event.id && pending.has(event.id)) {
                const done = pending.get(event.id);
                pending.delete(event.id);
                event.error ? done.reject(new Error(event.error.message)) : done.resolve(event.result);
            }
            if (event.method === 'Runtime.exceptionThrown') exceptions.push(event.params.exceptionDetails.text);
            if (event.method === 'Network.loadingFailed' && event.params.type === 'Document') networkFailures.push(event.params.errorText);
        });
        function cdp(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = ++sequence;
                const timeout = setTimeout(() => { pending.delete(id); reject(new Error('Browser command timed out: ' + method)); }, 10000);
                pending.set(id, { resolve: value => { clearTimeout(timeout); resolve(value); }, reject: error => { clearTimeout(timeout); reject(error); } });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }
        await cdp('Page.enable');
        await cdp('Runtime.enable');
        await cdp('Network.enable');
        await cdp('Network.setBlockedURLs', { urls: ['https://*'] });
        async function evaluate(expression) {
            const result = await cdp('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
            if (result.exceptionDetails) throw new Error('Browser could not execute page action: ' + expression.slice(0, 70));
            return result.result.value;
        }
        const pathIs = path => 'location.pathname === ' + JSON.stringify(path);
        async function go(path) {
            await cdp('Page.navigate', { url: base + path });
            await waitFor(() => evaluate(pathIs(path) + " && document.readyState === 'complete'"));
        }
        async function fill(selector, value) {
            assert(await evaluate('(()=>{const el=document.querySelector(' + JSON.stringify(selector) + '); if(!el)return false; el.value='
                + JSON.stringify(value) + "; el.dispatchEvent(new Event('input',{bubbles:true})); return true;})()"));
        }
        async function click(selector) {
            assert(await evaluate('(()=>{const el=document.querySelector(' + JSON.stringify(selector) + '); if(!el)return false; el.click(); return true;})()'));
        }
        async function login(prefix, role, destination) {
            await go(prefix + '/login');
            await fill('input[name=email]', users[role]);
            await fill('input[name=password]', password);
            await click('form[action$="/login"] button[type=submit]');
            await waitFor(() => evaluate(pathIs(destination) + " && document.readyState === 'complete'"));
        }
        async function viewport(width) {
            await cdp('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
        }
        async function screen(label, width) {
            await evaluate('document.fonts.ready.then(()=>true)');
            await delay(200);
            const result = await cdp('Page.captureScreenshot', { format: 'png' });
            writeFileSync(join(output, label + '-' + width + '.png'), Buffer.from(result.data, 'base64'));
            const dimensions = await evaluate('[document.documentElement.scrollWidth,innerWidth]');
            assert(dimensions[0] <= dimensions[1] + 1, 'Horizontal overflow ' + dimensions.join('/') + ' on ' + label);
        }
        async function checkWorkspace(path, width) {
            const dimensions = await evaluate(`(() => {
                const shell = document.querySelector('.staff-shell');
                const rect = shell.getBoundingClientRect();
                const pageWidth = document.documentElement.clientWidth;
                const content = shell.querySelector('.staff-content');
                return [Math.round(rect.left), Math.round(rect.width), pageWidth, document.documentElement.scrollWidth,
                    Math.round(content.getBoundingClientRect().right)];
            })()`);
            const [left, shellWidth, viewportWidth, pageWidth, contentEdge] = dimensions;
            const label = path + ' at ' + width + 'px';
            assert.deepEqual([left, shellWidth, contentEdge], [0, viewportWidth, viewportWidth], 'Constrained workspace on ' + label);
            assert(pageWidth <= viewportWidth + 1, 'Horizontal overflow on ' + label);
        }
        const widths = [390, 768, 1440];
        for (const width of widths) {
            await test('Browser home responsive at ' + width, async () => {
                await viewport(width); await go('/');
                assert(await evaluate("!!document.querySelector('header') && !!document.querySelector('footer')"));
                if (width === 390) {
                    const toggle = await evaluate("!!document.querySelector('[data-client-menu-toggle]')");
                    if (toggle) await click('[data-client-menu-toggle]');
                }
                await screen('guest-home', width);
            });
        }
        await test('Browser guest chooses departure, signs in and sees JS quote', async () => {
            assert(tour && departure, 'Fixture unavailable');
            await go('/tour/' + tour);
            await click('a[href="/departures/' + departure + '/book"]');
            await waitFor(() => evaluate(pathIs('/login') + " && !!document.querySelector('input[name=password]')"));
            await fill('input[name=email]', users.customer);
            await fill('input[name=password]', password);
            await click('form[action="/login"] button[type=submit]');
            await waitFor(() => evaluate(pathIs('/departures/' + departure + '/book') + " && !!document.querySelector('[data-booking-form]')"));
            await fill('textarea[name=passengers]', 'QA Browser Adult\nQA Browser Child');
            assert.match(await evaluate("document.querySelector('output[name=estimate]').value"), /1 người lớn · 1 trẻ em/);
            for (const width of widths) { await viewport(width); await screen('customer-checkout', width); }
        });
        await test('Browser recovers from offline checkout and creates only one order after reconnect', async () => {
            assert(departure, 'Fixture unavailable');
            const path = '/departures/' + departure + '/book';
            const count = () => Number(sql('SELECT COUNT(*) FROM bookings WHERE departure_id=' + Number(departure)));
            const before = count();
            const fillBooking = async () => {
                await fill('input[name=contact_phone]', '0812345678');
                await fill('textarea[name=passengers]', 'QA reconnect passenger');
            };
            const network = offline => cdp('Network.emulateNetworkConditions', { offline, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
            await go(path);
            await fillBooking();
            await network(true);
            try {
                await click('[data-booking-form] button[type=submit]');
                await waitFor(() => networkFailures.some(error => error.includes('ERR_INTERNET_DISCONNECTED')));
                assert.equal(count(), before);
            } finally { await network(false); }
            await go(path);
            await fillBooking();
            await click('[data-booking-form] button[type=submit]');
            await waitFor(() => evaluate("location.pathname.startsWith('/payments/') && !!document.querySelector('#payment-status')"));
            assert.equal(count(), before + 1);
        });
        await test('Browser Staff booking detail at desktop, tablet and phone widths', async () => {
            await login('/staff', 'staff', '/staff/dashboard');
            assert(booking, 'Fixture unavailable');
            await go('/staff/bookings/' + booking);
            for (const width of widths) {
                await viewport(width);
                await checkWorkspace('/staff/bookings/' + booking, width);
                await screen('staff-booking', width);
            }
        });
        await test('Browser Admin tour catalog at desktop, tablet and phone widths', async () => {
            await login('/admin', 'admin', '/admin/dashboard');
            await go('/admin/tours');
            for (const width of widths) {
                await viewport(width);
                await checkWorkspace('/admin/tours', width);
                await screen('admin-tours', width);
            }
        });
        await test('Admin and Staff workspace pages fill the screen and their mobile menus open', async () => {
            const paths = [
                '/staff/dashboard', '/staff/transactions', '/staff/cancellations', '/staff/support-requests',
                '/admin/bookings', '/admin/bookings/' + booking, '/admin/manage/policies', '/admin/manage/refunds',
            ];
            for (const width of [1440, 850, 390]) {
                await viewport(width);
                for (const path of paths) {
                    await go(path);
                    await checkWorkspace(path, width);
                    if (width !== 390) continue;
                    const controls = '[data-staff-sidebar-toggle]';
                    const expanded = () => evaluate(`(() => {
                        const toggle = document.querySelector('${controls}');
                        const nav = document.getElementById(toggle.getAttribute('aria-controls'));
                        return [toggle.getAttribute('aria-expanded'), nav.offsetHeight > 0];
                    })()`);
                    assert.deepEqual(await expanded(), ['false', false]);
                    await click(controls);
                    assert.deepEqual(await expanded(), ['true', true]);
                    await checkWorkspace(path, width);
                    await click(controls);
                }
            }
        });
        await test('Browser Admin dashboard fits the viewport and its navigation opens on phones', async () => {
            await go('/admin/dashboard');
            for (const [width, columns] of [[1440, 5], [768, 3], [390, 2], [320, 2]]) {
                await viewport(width);
                await screen('admin-dashboard', width);
                const layout = await evaluate(`(() => {
                    const dashboard = document.querySelector('.admin-dashboard');
                    const cards = [...dashboard.querySelectorAll('.admin-stats article')];
                    const table = dashboard.querySelector('.admin-table-wrap');
                    return [Math.round(dashboard.getBoundingClientRect().width) === document.documentElement.clientWidth,
                        cards.length, new Set(cards.map(card => card.offsetLeft)).size, table.scrollWidth === table.clientWidth];
                })()`);
                assert.deepEqual(layout, [true, 5, columns, true]);
            }
            const toggle = '.admin-dashboard [data-staff-sidebar-toggle]';
            const navVisible = () => evaluate("document.querySelector('#admin-navigation').offsetHeight > 0");
            assert.equal(await navVisible(), false);
            await click(toggle);
            assert.equal(await navVisible(), true);
            await click(toggle);
            assert.equal(await navVisible(), false);
            const bookingPath = await evaluate("document.querySelector('.dashboard-booking-table tbody a').pathname");
            assert.match(bookingPath, /^\/admin\/bookings\/\d+$/);
            await click('.dashboard-booking-table tbody a');
            await waitFor(() => evaluate(pathIs(bookingPath) + " && document.readyState === 'complete'"));
        });
        await test('Browser Admin saves article and sees refreshed listing and notice', async () => {
            await go('/admin/manage/posts');
            await fill('[name=title]', 'QA browser article');
            await fill('[name=content]', 'QA browser article body');
            await click('form[action$="/posts/save"] button[type=submit]');
            await waitFor(() => evaluate("!!document.querySelector('[data-row-id]') && document.body.textContent.includes('QA browser article') && !document.querySelector('[data-admin-message]').hidden"));
        });
        await test('Browser Admin saves a draft cancellation policy through the normal form', async () => {
            await go('/admin/manage/policies');
            await fill('[name=days_before]', '12');
            await fill('[name=refund_percent]', '40');
            await fill('[name=description]', 'QA quy tắc hủy chưa công bố');
            await click('[data-policy-form] button[type=submit]');
            await waitFor(() => evaluate("document.body.textContent.includes('Đã lưu chính sách chưa áp dụng.') && document.querySelector('table').textContent.includes('QA quy tắc hủy chưa công bố')"));
        });
        await test('Browser console has no unhandled JavaScript exceptions', () => assert.deepEqual(exceptions, []));
    } catch (error) {
        blocked('Edge DevTools infrastructure', String(error.message));
    } finally {
        ws?.close();
        edge.kill();
    }
}
