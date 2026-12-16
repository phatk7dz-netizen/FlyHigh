import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { cpSync, createWriteStream, mkdirSync, mkdtempSync, readFileSync, symlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join, resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';
import { scenario } from './flyhigh-qa-scenario.mjs';

const root = fileURLToPath(new URL('../', import.meta.url));
const mysql = process.env.FLYHIGH_QA_MYSQL || 'C:/laragon/bin/mysql/mysql-8.0.30-winx64/bin/mysql.exe';
const php = process.env.FLYHIGH_QA_PHP || 'C:/laragon/bin/php/php-8.1.10-Win32-vs16-x64/php.exe';
const schema = process.env.FLYHIGH_QA_SCHEMA || 'flyhigh';
assert.match(schema, /^[a-zA-Z0-9_]+$/);
const db = 'flyhighqa_' + randomBytes(6).toString('hex');
const conn = ['--host=127.0.0.1','--port=3306','--user=root','--default-character-set=utf8mb4'];
const output = resolve(process.env.FLYHIGH_QA_OUTPUT || mkdtempSync(join(tmpdir(), 'flyhigh-qa-')));
const app = join(output, db);
const mailbox = join(output, db + '-mail.jsonl');
const logFile = join(output, db + '-php.log');
const errorFile = join(output, db + '-errors.log');
const results = [];
const password = 'FlyHigh-QA-1!' + randomBytes(8).toString('hex');
const users = Object.fromEntries(['admin','staff','customer','other'].map(role => [role, role + '@example.test']));
const servers = [];
let base, secondBase, created;

function sql(statement, database = db) {
    return execFileSync(mysql, [...conn,'--batch','--raw','--skip-column-names', ...(database ? ['--database=' + database] : [])],
        { input: statement, encoding: 'utf8', windowsHide: true }).trim();
}
async function test(name, work) {
    try {
        await work();
        results.push({ name, status: 'PASS' });
        console.log('PASS ' + name);
    } catch (error) {
        const status = error.message === 'Fixture unavailable' ? 'BLOCKED' : 'FAIL';
        const detail = String(error.message).slice(0, 320);
        results.push({ name, status, detail });
        console.log(status + ' ' + name + ' — ' + detail.replace(/\s+/g, ' '));
    }
}
function blocked(name, detail) { results.push({ name, status: 'BLOCKED', detail }); }
function hidden(html, name) {
    const found = html.match(new RegExp('name="' + name + '" value="([^"]+)"'));
    assert(found, 'Missing field: ' + name);
    return found[1];
}
class Session {
    cookies = new Map();
    constructor(origin = base) { this.origin = origin; }

    async request(path, options = {}) {
        const headers = new Headers(options.headers);
        const pathname = new URL(path, this.origin).pathname;
        const matching = Array.from(this.cookies.values())
            .filter(cookie => pathname === cookie.path || pathname.startsWith(cookie.path.endsWith('/') ? cookie.path : cookie.path + '/'))
            .map(cookie => cookie.pair);
        if (matching.length) headers.set('Cookie', matching.join('; '));
        const response = await fetch(this.origin + path, { ...options, headers, redirect: 'manual', signal: AbortSignal.timeout(20000) });
        for (const cookie of response.headers.getSetCookie()) {
            const [pair, ...attributes] = cookie.split(';').map(part => part.trim());
            const [name, value] = pair.split('=');
            if (!/^FlyHigh(Admin|Staff|Customer)$/.test(name)) continue;
            const scope = attributes.find(attribute => /^path=/i.test(attribute))?.slice(5) || '/';
            if (value) this.cookies.set(name, { pair, path: scope });
            else this.cookies.delete(name);
        }
        const body = await response.text();
        assert(!/Fatal error|Uncaught (?:Error|PDOException)|<b>Warning<\/b>/.test(body), 'PHP error on ' + path);
        return { status: response.status, to: response.headers.get('location'), body };
    }
    async get(path, expected = 200) {
        const result = await this.request(path);
        assert.equal(result.status, expected, path + ' ' + result.body.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 120));
        return result;
    }
    async form(path, fields, source = path, expected = 302) {
        const page = typeof source === 'string' ? await this.get(source) : source;
        const body = fields instanceof FormData ? fields : new URLSearchParams(fields);
        body.set('_csrf', hidden(page.body, '_csrf'));
        const result = await this.request(path, { method: 'POST', body, headers: { 'X-Requested-With': 'fetch' } });
        const validation = result.body.match(/<p class="notice error"[^>]*>([\s\S]*?)<\/p>/)?.[1]?.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        assert.equal(result.status, expected, path + ' ' + (validation || result.body.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').slice(0, 210)));
        return result;
    }
    async login(path, email, pass, target) {
        assert.equal((await this.form(path, { email, password: pass })).to, target);
        return this.get(target);
    }
}
function otp(email) {
    const entries = readFileSync(mailbox, 'utf8').trim().split('\n').map(line => JSON.parse(line));
    const code = entries.findLast(entry => entry.recipient === email)?.body.match(/\b\d{6}\b/)?.[0];
    assert(code, 'OTP not captured');
    return code;
}
async function port() {
    const listener = createServer();
    await new Promise((ok, fail) => listener.once('error', fail).listen(0, '127.0.0.1', ok));
    const result = listener.address().port;
    await new Promise(ok => listener.close(ok));
    return result;
}
async function start() {
    mkdirSync(app, { recursive: true });
    for (const file of ['app','config','index.php','public','routes','router.php']) {
        cpSync(join(root, file), join(app, file), { recursive: true, filter: path => !path.includes(join('public','uploads','tours')) });
    }
    symlinkSync(join(root, 'vendor'), join(app, 'vendor'), 'junction');
    cpSync(join(root, 'tools/flyhigh-qa-mail.php'), join(app, 'qa-mail.php'));
    writeFileSync(join(app, 'qa-router.php'), "<?php\nrequire __DIR__ . '/qa-mail.php';\nreturn require __DIR__ . '/router.php';\n");
    const structure = execFileSync(join(dirname(mysql), 'mysqldump.exe'), [...conn,'--no-data','--skip-add-drop-table','--no-tablespaces',schema], { windowsHide: true });
    sql('CREATE DATABASE ' + db + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;', null);
    created = true;
    sql(structure);
    sql(readFileSync(join(root, 'database/migrations/2026_12_12_policy_description_and_booking_history.sql')));
    sql(readFileSync(join(root, 'database/migrations/2026_12_13_default_unpaid_cancellation_policy.sql')));
    sql(readFileSync(join(root, 'database/migrations/2026_12_15_admin_cancellation_review.sql')));
    sql(readFileSync(join(root, 'database/migrations/2026_12_16_create_chatbot_tables.sql')));
    sql(readFileSync(join(root, 'database/migrations/2026_12_16_validation_limits.sql')));
    const hash = execFileSync(php, ['-r', 'echo password_hash(getenv("FLYHIGH_QA_PASSWORD"), PASSWORD_DEFAULT);'], {
        encoding: 'utf8', windowsHide: true, env: { ...process.env, FLYHIGH_QA_PASSWORD: password },
    });
    sql("INSERT INTO roles(name) VALUES ('admin'),('customer'),('staff');"
        + "INSERT INTO users(role_id,full_name,email,password,status,email_verified_at) SELECT id,'QA Admin','" + users.admin + "','" + hash + "','active',NOW() FROM roles WHERE name='admin';"
        + "INSERT INTO users(role_id,full_name,email,password,status,email_verified_at) SELECT id,'QA Other','" + users.other + "','" + hash + "','active',NOW() FROM roles WHERE name='customer';"
        + "INSERT INTO vehicle_types(name,seat_count,price,status) VALUES ('QA shuttle',4,100000,'active');"
        + "INSERT INTO system_settings(setting_key,setting_value) VALUES ('deposit_percent','25'),('deposit_deadline_hours','48'),('balance_deadline_days_before_departure','3'),('minimum_booking_advance_days','3');");
    writeFileSync(errorFile, '');
    base = await startServer(false);
    secondBase = await startServer(false);
}

async function startServer(mock = false) {
    const bind = '127.0.0.1:' + await port();
    const origin = 'http://' + bind;
    const server = spawn(php, ['-d','display_errors=0','-d','log_errors=1','-d','error_log=' + errorFile,'-d','post_max_size=12M','-d','upload_max_filesize=7M','-d','session.save_path=' + app,
        '-d','date.timezone=Asia/Bangkok','-S',bind,'-t','public','qa-router.php'], {
        cwd: app, windowsHide: true, stdio: ['ignore','ignore','pipe'],
        env: { ...process.env, DB_HOST: '127.0.0.1', DB_PORT: '3306', DB_NAME: db, DB_USER: 'root', DB_PASSWORD: '',
            SMTP_HOST: '127.0.0.1', SMTP_USERNAME: 'qa@example.test', SMTP_PASSWORD: 'qa-only', SMTP_FROM_EMAIL: 'qa@example.test',
            FLYHIGH_QA_MAILBOX: mailbox, FLYHIGH_BANK_BIN: '970400', FLYHIGH_BANK_ACCOUNT: '0000000000',
            CHATBOT_ENABLED: 'true', OPENAI_API_KEY: '', GEMINI_API_KEY: '',
            APP_ENV: 'testing', PAYMENT_MODE: mock ? 'mock' : 'sepay', APP_URL: origin,
            SEPAY_WEBHOOK_SECRET: 'qa-only-disabled-external', GOOGLE_CLIENT_ID: 'flyhigh-qa.apps.googleusercontent.com',
            GOOGLE_CLIENT_SECRET: 'test-only', GOOGLE_REDIRECT_URI: origin + '/auth/google/callback' },
    });
    servers.push(server);
    server.stderr.pipe(createWriteStream(logFile, { flags: 'a' }));
    for (let i = 0; i < 50; i++) {
        try { await new Session(origin).get('/'); return origin; }
        catch { if (server.exitCode !== null) break; await delay(150); }
    }
    throw new Error('QA server unavailable. See ' + logFile);
}

async function lockDeparture(id) {
    assert(Number.isSafeInteger(Number(id)) && Number(id) > 0);
    const child = spawn(mysql, [...conn, '--database=' + db, '--batch', '--skip-column-names', '--unbuffered'], {
        windowsHide: true, stdio: ['pipe','pipe','ignore'],
    });
    let release;
    const locked = new Promise((resolve, reject) => {
        child.once('error', reject);
        child.once('exit', code => reject(new Error('Departure lock process exited: ' + code)));
        child.stdout.on('data', chunk => { if (String(chunk).includes('QA_LOCKED')) resolve(); });
        release = () => child.stdin.end('COMMIT;\n');
    });
    const safeRelease = setTimeout(() => { if (!child.stdin.writableEnded) release(); }, 8000);
    child.once('exit', () => clearTimeout(safeRelease));
    child.stdin.write('START TRANSACTION; SELECT id FROM tour_departures WHERE id=' + Number(id) + " FOR UPDATE; SELECT 'QA_LOCKED';\n");
    try {
        await Promise.race([locked, delay(3000).then(() => { throw new Error('Departure lock not acquired'); })]);
        return release;
    } catch (error) {
        child.kill();
        throw error;
    }
}

try {
    console.log('ARTIFACTS ' + output);
    await start();
    const mockBase = await startServer(true);
    await scenario({ Session, sql, test, blocked, otp, hidden, password, users, base, secondBase, mockBase, lockDeparture, app, output, port, mailbox });
    await test('PHP log has no warnings or fatal errors', () => {
        assert(!/PHP (?:Warning|Fatal error|Parse error)/.test(readFileSync(errorFile, 'utf8')), 'Review PHP errors log');
    });
} catch (error) {
    blocked('QA infrastructure', String(error.message).slice(0, 380));
    console.error(error.message);
} finally {
    for (const server of servers) if (server.exitCode === null) server.kill();
    if (created) sql('DROP DATABASE ' + db, null);
    writeFileSync(join(output, 'results.json'), JSON.stringify(results, null, 2));
    for (const status of ['PASS','FAIL','BLOCKED']) console.log(status + '=' + results.filter(item => item.status === status).length);
    if (results.some(item => item.status === 'FAIL' || item.name === 'QA infrastructure')) process.exitCode = 1;
}
