import assert from 'node:assert/strict';
import { join } from 'node:path';
import { readFileSync } from 'node:fs';
import { createHmac } from 'node:crypto';
import { setTimeout as delay } from 'node:timers/promises';
import { browserCases } from './flyhigh-qa-browser.mjs';

const need = value => { assert(value, 'Fixture unavailable'); return value; };
const has = (body, text) => assert(body.includes(text), 'Missing content: ' + text);
const json = response => {
    const value = JSON.parse(response.body);
    assert.equal(value.ok, true, value.message);
    return value.record ?? value;
};
const paymentHistory = body => {
    const history = body.match(/<article[^>]+id="booking-payment-history"[^>]*>([\s\S]*?)<\/article>/);
    assert(history, 'Missing QR payment history');
    return history[1];
};
const paymentStages = body => {
    const rows = [...paymentHistory(body).matchAll(/<tr data-payment-stage="(deposit|balance)">([\s\S]*?)<\/tr>/g)];
    assert.deepEqual(rows.map(row => row[1]), ['deposit', 'balance']);
    return { deposit: rows[0][2], balance: rows[1][2] };
};

export async function scenario(ctx) {
    const { Session, sql, test, blocked, otp, hidden, password, users, app, secondBase, mockBase, lockDeparture, mailbox } = ctx;
    const mailEntries = () => readFileSync(mailbox, 'utf8').trim().split('\n').filter(Boolean).map(line => JSON.parse(line));
    const [guest, admin, staff, buyer] = Array.from({ length: 4 }, () => new Session());
    const other = new Session(secondBase);
    const date = days => sql('SELECT CURDATE()+INTERVAL ' + Number(days) + ' DAY');
    const picture = '/assets/images/client/hoian.jpg';
    const ops = (module, action, fields) => admin.form('/admin/manage/' + module + '/' + action, fields, '/admin/manage/' + module, 200);
    const save = (module, fields, status = 200) => admin.form('/admin/' + module + '/save', fields, '/admin/' + module, status);
    const remove = (module, id) => admin.form('/admin/' + module + '/delete', { id }, '/admin/' + module, 200);
    const chatRequest = async (session, path, fields, method = 'POST') => {
        const home = await session.get('/');
        const token = home.body.match(/data-csrf="([a-f0-9]+)"/)?.[1];
        assert(token, 'Missing chatbot CSRF token');
        return session.request(path, {
            method, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify(fields),
        });
    };
    const u = {};
    let departureCount = 0;
    const departure = async (fields = {}) => json(await save('departures', { tour_id: need(u.tour), departure_date: date(40 + departureCount++),
        capacity: 6, adult_price: 1200000, child_price: 700000, status: 'open', ...fields })).id;
    const checkout = async (session, id) => {
        const path = '/departures/' + need(id) + '/book';
        const page = await session.get(path);
        return { path, page, fields: { nonce: hidden(page.body, 'nonce'), signature: hidden(page.body, 'signature'), adult_count: 1, child_count: 0,
            contact_name: 'QA Customer', contact_email: users.customer, contact_phone: '0812345678', child_count: 0 } };
    };
    const book = async (session, id, fields = {}) => {
        const form = await checkout(session, id);
        const result = await session.form(form.path, { ...form.fields, ...fields }, form.page);
        return need(Number(result.to?.match(/\/payments\/(\d+)$/)?.[1]));
    };
    const pay = async (id, type) => {
        has((await buyer.get('/payments/' + id)).body, 'id="payment-status"');
        return need(Number(sql("SELECT pt.id FROM payment_transactions pt JOIN payments p ON p.id=pt.payment_id WHERE p.booking_id=" + Number(id)
            + " AND p.payment_type='" + type + "' ORDER BY pt.id DESC LIMIT 1")));
    };
    const verify = (id, amount, reference) => staff.form('/staff/transactions/' + id + '/confirm', {
        received_amount: amount, transaction_reference: reference, note: 'QA simulated bank receipt',
    }, '/staff/transactions/' + id);
    const state = id => sql('SELECT transaction_status FROM payment_transactions WHERE id=' + id);
    const bookingState = id => sql('SELECT status FROM bookings WHERE id=' + id);
    const seats = id => sql('SELECT booked_seats FROM tour_departures WHERE id=' + id);
    const cancellationState = id => sql('SELECT request_status FROM cancellation_requests WHERE id=' + id);
    const reviewPath = '/admin/manage/refunds';
    const reviewAction = reviewPath + '/cancellation';
    const reviewQuote = async id => {
        const page = await admin.get(reviewPath);
        const card = page.body.split('id="cancellation-' + id + '"')[1]?.split('id="cancellation-')[0];
        return hidden(need(card), 'quote');
    };
    const approveCancellation = async (id, fields = {}) => admin.form(reviewAction, {
        request_id: id, decision: 'approve', quote: await reviewQuote(id), ...fields,
    }, reviewPath);

    for (const path of ['/', '/tours', '/destinations', '/articles', '/reviews', '/policies', '/login', '/register', '/forgot-password', '/admin/login', '/staff/login']) {
        await test('Guest page ' + path, async () => {
            const { body } = await guest.get(path);
            has(body, '<footer'); has(body, '<header');
        });
    }
    await test('Unknown page returns 404', () => guest.get('/qa-page-not-found', 404));
    await test('Guest redirected from staff, admin, support and payment status', async () => {
        for (const [url, target] of [['/staff/dashboard','/staff/login'],['/admin/dashboard','/admin/login'],['/support','/login'],['/payments/1/status','/login']]) {
            assert.equal((await guest.get(url, 302)).to, target);
        }
    });
    await test('Admin logs in and dashboard opens', () => admin.login('/admin/login', users.admin, password, '/admin/dashboard'));
    await test('Admin creates category and destination', async () => {
        u.category = json(await save('categories', { name: 'QA Category' })).id;
        u.destination = json(await save('destinations', { name: 'QA Destination', description: 'QA destination' })).id;
    });
    await test('Admin creates active tour with future departure and prices', async () => {
        u.tourFields = { category_id: need(u.category), destination_id: need(u.destination), name: 'QA FlyHigh Tour', duration_days: 3, status: 'active', description: 'QA tour' };
        u.tour = json(await save('tours', u.tourFields)).id;
        u.departure = await departure();
    });
    await test('Admin adds/edits itinerary and uploads tour picture', async () => {
        const tour_id = need(u.tour);
        const { id } = json(await save('itineraries', { tour_id, day_number: 1, title: 'QA day one' }));
        await save('itineraries', { id, tour_id, day_number: 1, title: 'QA revised itinerary' });
        assert.equal(json(await admin.get('/admin/itineraries/record?id=' + id)).title, 'QA revised itinerary');
        const form = new FormData();
        form.set('tour_id', tour_id);
        form.set('image_file', new Blob([readFileSync(join(app, 'public', picture.slice(1)))], { type: 'image/jpeg' }), 'qa.jpg');
        const image = json(await save('images', form));
        assert.match(image.image_url, /^\/uploads\/tours\/[a-f0-9]+\.jpg$/);
        await guest.get(image.image_url);
        has((await guest.get('/tour/' + tour_id)).body, image.image_url);
    });
    await test('Admin tour edit has five slots and can add or replace one photo at a time', async () => {
        const tourId = need(u.tour);
        const path = '/admin/tours?id=' + tourId;
        const gallery = html => html.match(/<ol class="admin-tour-images">([\s\S]*?)<\/ol>/)[1];
        const photos = html => Array.from(html.matchAll(/<img src="([^"]+)"/g), match => match[1]);
        const initialGallery = gallery((await admin.get(path)).body);
        assert.equal([...initialGallery.matchAll(/<li>/g)].length, 5);
        assert.equal(photos(initialGallery).length, 1);

        const submitImage = async (id, form) => {
            const editor = await admin.get(path + '&image_id=' + id);
            const editorForm = editor.body.match(/<form[^>]*id="tour-image-editor"[\s\S]*?<\/form>/)[0];
            form.set('_csrf', hidden(editorForm, '_csrf'));
            form.set('tour_image_editor', hidden(editorForm, 'tour_image_editor'));
            form.set('tour_id', hidden(editorForm, 'tour_id'));
            form.set('id', hidden(editorForm, 'id'));
            const response = await admin.request('/admin/images/save', { method: 'POST', body: form });
            assert.equal(response.status, 302);
            assert.equal(response.to, path);
        };
        await submitImage(0, new URLSearchParams({ image_url: '/assets/images/client/halong.jpg' }));
        for (const file of ['hoian.jpg', 'kyoto.jpg', 'sapa.jpg']) {
            await save('images', { tour_id: tourId, image_url: '/assets/images/client/' + file });
        }

        const publicPage = (await guest.get('/tour/' + tourId)).body;
        const publicGallery = photos(publicPage.match(/<section class="tour-detail-gallery"[^>]*>([\s\S]*?)<\/section>/)[1]);
        const adminGallery = gallery((await admin.get(path)).body);
        assert.equal(publicGallery.length, 5);
        assert.deepEqual(photos(adminGallery), publicGallery);
        const imageIds = [...adminGallery.matchAll(/&amp;image_id=(\d+)#tour-image-editor/g)].map(match => match[1]);
        assert.equal(imageIds.length, 5);
        const overLimit = await save('images', { tour_id: tourId, image_url: 'https://example.test/extra.jpg' }, 422);
        has(JSON.parse(overLimit.body).message, 'đã có đủ 5 ảnh');

        const replace = new FormData();
        replace.set('image_file', new Blob([readFileSync(join(app, 'public', picture.slice(1)))], { type: 'image/jpeg' }), 'replacement.jpg');
        await submitImage(imageIds[4], replace);
        const updated = photos(gallery((await admin.get(path)).body));
        assert.deepEqual(updated.slice(0, 4), publicGallery.slice(0, 4));
        assert.equal(updated.length, 5);
        assert.notEqual(updated[4], publicGallery[4]);
        await guest.get(updated[4]);
    });
    await test('Admin rejects invalid image type and oversized upload', async () => {
        const fixtureJpeg = readFileSync(join(app, 'public', picture.slice(1)));
        const gif = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');
        for (const [file, name] of [
            [new Blob(['QA plain text']), 'invalid-image.jpg'],
            [new Blob([Buffer.alloc(5 * 1024 * 1024 + 1)], { type: 'image/png' }), 'large.png'],
            [new Blob([fixtureJpeg], { type: 'image/jpeg' }), 'image.php'],
            [new Blob([gif], { type: 'image/gif' }), 'pixel.gif'],
        ]) {
            const form = new FormData();
            form.set('tour_id', need(u.tour)); form.set('image_file', file, name);
            await save('images', form, 422);
        }
    });
    await test('Server rejects invalid catalog dates, prices, references and text lengths', async () => {
        const fields = { tour_id: need(u.tour), departure_date: date(45), capacity: 5, adult_price: '10000.50', child_price: '5000', status: 'open' };
        for (const invalid of [
            { departure_date: '2027-02-30' }, { departure_date: date(-1) }, { return_date: date(44) }, { tour_id: fields.tour_id + 'abc' },
            { adult_price: '1e6' }, { adult_price: 0 }, { child_price: '10.123' }, { child_price: 0 }, { capacity: '4294967296' },
        ]) {
            assert.equal(JSON.parse((await save('departures', { ...fields, ...invalid }, 422)).body).ok, false);
        }
        await save('categories', { name: 'ệ'.repeat(151) }, 422);
    });
    await test('Tour names permit 255 characters and reject shorter or longer names', async () => {
        await save('tours', { ...u.tourFields, name: 'Test' }, 422);
        await save('tours', { ...u.tourFields, name: 'ộ'.repeat(256) }, 422);
        const name = 'ộ'.repeat(255);
        const result = json(await save('tours', { ...u.tourFields, name, status: 'draft' }));
        assert.equal(result.name, name);
        await remove('tours', result.id);
    });
    await test('Server rejects invalid staff, article and settings inputs before saving', async () => {
        const staffFields = { full_name: 'Validation QA', email: 'validation@example.test', status: 'active', password };
        for (const fields of [{ phone: 'not-a-phone' }, { password: 'é'.repeat(40) }, { status: 'missing' }]) {
            const reply = await admin.form('/admin/manage/staff/save', { ...staffFields, ...fields }, '/admin/manage/staff', 422);
            assert.equal(JSON.parse(reply.body).ok, false);
        }
        await admin.form('/admin/manage/posts/save', { title: 'Test', content: 'Test', thumbnail: 'ftp://example.test/photo.jpg' }, '/admin/manage/posts', 422);
        await admin.form('/admin/manage/settings/save', { setting_key: 'deposit_percent', setting_value: '1e1' }, '/admin/manage/settings', 422);
        await admin.form('/admin/manage/settings/save', { setting_key: 'deposit_percent', setting_value: '30' }, '/admin/manage/settings', 422);
        assert.equal(sql("SELECT COUNT(*) FROM users WHERE email='validation@example.test'"), '0');
    });
    await test('Guest chatbot uses current tours and keeps no history', async () => {
        const home = await guest.get('/');
        has(home.body, 'id="flyhigh-chatbot"');
        assert(!(await admin.get('/admin/dashboard')).body.includes('id="flyhigh-chatbot"'));
        assert.equal((await guest.request('/chat/conversations', { method: 'POST' })).status, 403);
        const session = await chatRequest(guest, '/chat/conversations', {});
        assert.equal(session.status, 201);
        const id = json(session).conversation.id;
        const question = { conversation_id: id, message: 'Lịch khởi hành tour QA FlyHigh Tour?' };
        const reply = await chatRequest(guest, '/chat/messages', question);
        assert.equal(reply.status, 200);
        const data = json(reply);
        assert.deepEqual(data.cards.map(card => card.id), [need(u.tour)]);
        assert(data.cards[0].departures.some(departure => departure.id === need(u.departure)));
        assert.equal((await chatRequest(new Session(), '/chat/messages', question)).status, 404);
        assert.deepEqual(json(await guest.get('/chat/conversations')).conversations, []);
        assert.equal(sql('SELECT COUNT(*) FROM chat_messages'), '0');
    });
    await test('Admin search and filters return matching tours and customers', async () => {
        has((await admin.get('/admin/tours?q=FlyHigh&status=active&category_id=' + need(u.category))).body, 'QA FlyHigh Tour');
        has((await admin.get('/admin/customers?q=other&status=active')).body, users.other);
    });
    await test('Admin pagination clamps an out-of-range page', async () => has((await admin.get('/admin/categories?page=9000')).body, 'QA Category'));
    await test('Admin rejects empty and duplicate category name', async () => {
        for (const name of ['', 'QA Category']) await save('categories', { name }, 422);
    });
    await test('Admin edits and removes spare itinerary, departure and tour', async () => {
        const tour = json(await save('tours', { ...u.tourFields, name: 'QA editable tour', status: 'draft' }));
        const changed = { ...u.tourFields, id: tour.id, name: 'QA renamed tour', status: 'draft' };
        await save('tours', changed);
        assert.equal(json(await admin.get('/admin/tours/record?id=' + tour.id)).name, changed.name);
        const itinerary = json(await save('itineraries', { tour_id: tour.id, day_number: 1, title: 'QA expendable itinerary' }));
        const fields = { tour_id: tour.id, departure_date: date(50), capacity: 2, adult_price: 870000, child_price: 550000, status: 'open' };
        const schedule = json(await save('departures', fields));
        await save('prices', { ...fields, id: schedule.id, adult_price: 900000 });
        assert.equal(Number(json(await admin.get('/admin/prices/record?id=' + schedule.id)).adult_price), 900000);
        json(await remove('departures', schedule.id));
        json(await remove('itineraries', itinerary.id));
        json(await remove('tours', tour.id));
    });
    await test('Admin creates, edits and deactivates a disposable customer', async () => {
        const fields = { full_name: 'QA Disposable buyer', email: 'disposable@example.test', status: 'active' };
        const { id } = json(await save('customers', { ...fields, password }));
        await save('customers', { ...fields, id, full_name: 'QA Renamed buyer' });
        const detail = json(await admin.get('/admin/customers/record?id=' + id));
        assert.equal(detail.full_name, 'QA Renamed buyer');
        assert(!('password' in detail));
        json(await remove('customers', id));
        assert.equal(sql('SELECT status FROM users WHERE id=' + id), 'inactive');
    });
    await test('Admin updates, reads and deletes unused category and destination', async () => {
        for (const module of ['categories','destinations']) {
            const { id } = json(await save(module, { name: 'QA temporary ' + module }));
            await save(module, { id, name: 'QA updated ' + module });
            assert.equal(json(await admin.get('/admin/' + module + '/record?id=' + id)).name, 'QA updated ' + module);
            json(await remove(module, id));
            await admin.get('/admin/' + module + '/record?id=' + id, 404);
        }
    });
    await test('Admin publishes article visible to guest, then hides and deletes it', async () => {
        const { id } = json(await ops('posts', 'save', { title: 'QA Travel article', content: 'QA article content.', status: 'published' }));
        has((await guest.get('/articles')).body, 'QA Travel article');
        has((await guest.get('/articles/' + id)).body, 'QA article content.');
        json(await ops('posts', 'state', { id, module: 'posts', state: 'hidden' }));
        await guest.get('/articles/' + id, 404);
        json(await ops('posts', 'delete', { id }));
    });
    await test('Guest finds seeded tour with price, date, seats and itinerary', async () => {
        const filter = '/tours?q=FlyHigh&destination=' + need(u.destination) + '&min=1000000&max=1250000&days=3&guests=2&sort=price-desc&departure=' + date(5);
        has((await guest.get(filter)).body, 'QA FlyHigh Tour');
        const page = await guest.get('/tour/' + need(u.tour));
        for (const content of ['/departures/' + need(u.departure) + '/book','QA revised itinerary','Còn 6 chỗ']) has(page.body, content);
    });
    await test('Guest registration and OTP resume selected checkout', async () => {
        const target = '/departures/' + need(u.departure) + '/book';
        assert.equal((await buyer.get(target, 302)).to, '/login');
        assert.equal((await buyer.form('/register', { name: 'QA Customer', email: users.customer, password, password_confirmation: password, phone: '0812345678' })).to, '/register/verify');
        const code = otp(users.customer);
        await buyer.form('/register/verify', { otp: code === '000000' ? '000001' : '000000' });
        assert.equal(sql("SELECT COUNT(*) FROM users WHERE email='customer@example.test'"), '0');
        const verified = await buyer.form('/register/verify', { otp: code });
        u.registered = sql("SELECT COUNT(*) FROM users WHERE email='customer@example.test' AND email_verified_at IS NOT NULL") === '1';
        assert(u.registered, 'Verified customer missing');
        assert.equal(verified.to, '/login');
        assert(mailEntries().some(entry => entry.recipient === users.customer
            && entry.subject.includes('Đăng ký tài khoản thành công')));
        await buyer.login('/login', users.customer, password, target);
    });
    await test('Guest password login redirects back to chosen tour', async () => {
        need(u.registered);
        const session = new Session(), path = '/departures/' + u.departure + '/book';
        await session.get(path, 302);
        await session.login('/login', users.customer, password, path);
        if ((await buyer.request('/client/dashboard')).status !== 200) await buyer.login('/login', users.customer, password, '/client/dashboard');
    });
    await test('Customer chatbot history is private and can be deleted', async () => {
        need(u.registered);
        const id = json(await chatRequest(buyer, '/chat/conversations', {})).conversation.id;
        const reply = json(await chatRequest(buyer, '/chat/messages', { conversation_id: id, message: 'Xin chào' }));
        has(reply.message, 'Xin chào');
        assert.equal(json(await buyer.get('/chat/conversations/' + id + '/messages')).messages.length, 2);
        assert.equal((await guest.get('/chat/conversations/' + id + '/messages', 404)).status, 404);
        assert.equal((await chatRequest(buyer, '/chat/conversations/' + id, {}, 'DELETE')).status, 200);
        assert.deepEqual(json(await buyer.get('/chat/conversations')).conversations, []);
    });
    await test('Guest rejects wrong password and invalid signup fields', async () => {
        assert.equal((await guest.form('/login', { email: users.other, password: 'incorrect-qa-password' })).to, '/login');
        assert.equal((await guest.form('/register', { name: '', email: 'invalid', phone: 'xyz', password, password_confirmation: password })).to, '/register');
    });
    await test('Registration enforces identity and password rules and keeps all 64 Unicode characters', async () => {
        const session = new Session();
        const email = 'unicode-password@example.test';
        const longPassword = ' Aa1!' + 'ế'.repeat(58) + ' ';
        const fields = { name: '  Nguyễn-An  ', email, phone: '0912345678', password: longPassword, password_confirmation: longPassword };
        for (const [invalid, field] of [
            [{ name: 'A' }, 'name'], [{ name: 'Nguyễn 2' }, 'name'],
            [{ name: 'a'.repeat(101) }, 'name'],
            [{ phone: '09812345678' }, 'phone'], [{ phone: '0123456789' }, 'phone'],
            [{ phone: '0912345678 ' }, 'phone'], [{ email: ' bad@example.test' }, 'email'],
            [{ password: 'abcdefg1!', password_confirmation: 'abcdefg1!' }, 'password'],
            [{ password: longPassword + '!', password_confirmation: longPassword + '!' }, 'password'],
            [{ password_confirmation: longPassword.trim() }, 'password_confirmation'],
            [{ email: users.customer }, 'email'],
        ]) {
            assert.equal((await session.form('/register', { ...fields, ...invalid })).to, '/register');
            has((await session.get('/register')).body, 'data-field-error="' + field + '"');
        }
        assert.equal((await session.form('/register', fields)).to, '/register/verify');
        const code = otp(email);
        await session.form('/register/verify', { otp: code + ' ' });
        assert.equal(sql("SELECT COUNT(*) FROM users WHERE email='unicode-password@example.test'"), '0');
        assert.equal((await session.form('/register/verify', { otp: code })).to, '/login');
        assert.equal(sql("SELECT full_name FROM users WHERE email='unicode-password@example.test'"), 'Nguyễn-An');
        assert.equal((await session.form('/login', { email, password: longPassword.trim() })).to, '/login');
        await session.login('/login', email, longPassword, '/client/dashboard');
    });
    await test('Direct form posts reject HTML in names and keep non-sensitive fields', async () => {
        const session = new Session();
        const name = '<b>Bad name</b>';
        const email = 'validation-input@example.test';
        const quickPassword = 'QA-private-password-481';
        await session.form('/register', { name, email, phone: '1234567', password: quickPassword, password_confirmation: quickPassword });
        const page = (await session.get('/register')).body;
        has(page, 'data-field-error="name"');
        has(page, 'data-field-error="phone"');
        has(page, 'value="&lt;b&gt;Bad name&lt;/b&gt;"');
        has(page, email);
        assert(!page.includes(quickPassword));
        assert.equal(sql("SELECT COUNT(*) FROM users WHERE email='validation-input@example.test'"), '0');
        const invalid = await session.form('/register', new URLSearchParams({ 'name[]': 'Invalid', email }), '/register', 422);
        has(invalid.body, 'không đúng định dạng');
    });
    await test('Expired signup OTP does not create an account', async () => {
        const session = new Session(), email = 'expired@example.test';
        await session.form('/register', { name: 'QA expiry', email, password, password_confirmation: password, phone: '' });
        sql("UPDATE registration_otps SET expires_at=NOW()-INTERVAL 1 MINUTE WHERE email='expired@example.test'");
        await session.form('/register/verify', { otp: otp(email) });
        assert.equal(sql("SELECT COUNT(*) FROM users WHERE email='expired@example.test'"), '0');
    });
    await test('Password reset OTP invalidates old password and new login works', async () => {
        const session = new Session(), newPassword = password + '-new';
        assert.equal((await session.form('/forgot-password', { email: users.other })).to, '/forgot-password/verify');
        assert.equal((await session.form('/forgot-password/verify', { otp: otp(users.other) })).to, '/forgot-password/reset');
        assert.equal((await session.form('/forgot-password/reset', { password: newPassword, password_confirmation: newPassword })).to, '/login');
        assert.equal((await other.form('/login', { email: users.other, password })).to, '/login');
        await other.login('/login', users.other, newPassword, '/client/dashboard');
    });
    await test('Google sign-in begins at the expected provider', async () => {
        assert.equal(new URL((await guest.get('/auth/google/start', 302)).to).hostname, 'accounts.google.com');
    });
    await test('Admin creates and locks/unlocks staff who can then log in', async () => {
        const { id } = json(await ops('staff', 'save', { full_name: 'QA Staff', email: users.staff, password, status: 'active' }));
        await ops('staff', 'state', { id, module: 'staff', state: 'locked' });
        assert.equal((await staff.form('/staff/login', { email: users.staff, password })).to, '/staff/login');
        await ops('staff', 'state', { id, module: 'staff', state: 'active' });
        await staff.login('/staff/login', users.staff, password, '/staff/dashboard');
    });
    await test('Mock QR booking supports deposit, failure, expiry, full payment, AJAX and Admin/Staff history', async () => {
        const mockBuyer = new Session(mockBase), mockScanner = new Session(mockBase);
        await mockBuyer.login('/login', users.customer, password, '/client/dashboard');
        await mockScanner.login('/login', users.customer, password, '/client/dashboard');
        const id = await book(mockBuyer, await departure());
        const code = sql('SELECT booking_code FROM bookings WHERE id=' + id);
        assert(mailEntries().some(entry => entry.recipient === users.customer && entry.body.includes(code)
            && entry.body.includes('đã nhận đơn đặt tour')));
        const qrPage = await mockBuyer.get('/payments/' + id);
        has(qrPage.body, 'Đây là giao dịch thử nghiệm, không phát sinh tiền thật.');
        has(qrPage.body, 'Đặt cọc 25%'); has(qrPage.body, 'Thanh toán 75% còn lại'); has(qrPage.body, 'Thanh toán toàn bộ');
        const qrValue = need(qrPage.body.match(/data-qr-value="([^"]+)"/)?.[1]);
        const qrUrl = new URL(qrValue);
        const bookingCode = sql('SELECT booking_code FROM bookings WHERE id=' + id);
        let row = sql("SELECT p.id,p.payment_type,p.amount,pt.id,pt.transaction_code FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + id + " ORDER BY pt.id DESC LIMIT 1").split('\t');
        assert.equal(row[1], 'deposit'); assert.equal(row[2], '300000.00');
        assert.equal(qrUrl.pathname, '/payments/mock/' + row[0] + '/' + row[4]);
        const failedPage = await mockScanner.get(qrUrl.pathname);
        for (const value of [bookingCode,row[4],'300.000 ₫','Thời gian hết hạn']) has(failedPage.body, value);
        await mockScanner.form(qrUrl.pathname + '/result', { result: 'failed' }, failedPage);
        assert.equal(sql('SELECT transaction_status FROM payment_transactions WHERE id=' + row[3]), 'failed');
        assert.equal(sql('SELECT status,payment_status FROM bookings WHERE id=' + id), 'pending\tunpaid');
        await mockScanner.form(qrUrl.pathname + '/result', { result: 'success', amount: '1' }, failedPage);
        assert.equal(sql('SELECT transaction_status FROM payment_transactions WHERE id=' + row[3]), 'failed');

        const expiredIndex = await mockBuyer.get('/payments/' + id + '?type=deposit');
        const expiredUrl = new URL(need(expiredIndex.body.match(/data-qr-value="([^"]+)"/)?.[1]));
        const expiredPage = await mockScanner.get(expiredUrl.pathname);
        await mockScanner.form(expiredUrl.pathname + '/result', { result: 'expired' }, expiredPage);
        const expiredId = Number(expiredUrl.pathname.match(/^\/payments\/mock\/(\d+)/)?.[1]);
        assert.equal(sql('SELECT pt.transaction_status FROM payment_transactions pt WHERE pt.payment_id=' + expiredId), 'expired');
        assert.equal(sql('SELECT payment_status FROM bookings WHERE id=' + id), 'unpaid');

        const fullIndex = await mockBuyer.get('/payments/' + id + '?type=full');
        const fullUrl = new URL(need(fullIndex.body.match(/data-qr-value="([^"]+)"/)?.[1]));
        row = sql("SELECT p.id,p.payment_type,p.amount,pt.id,pt.transaction_code FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + id + " ORDER BY pt.id DESC LIMIT 1").split('\t');
        assert.equal(row[1], 'full'); assert.equal(row[2], '1200000.00');
        const fullPage = await mockScanner.get(fullUrl.pathname);
        const submitted = await mockScanner.form(fullUrl.pathname + '/result', { result: 'success' }, fullPage);
        assert.equal(submitted.to, '/bookings/' + id);
        await mockScanner.form(fullUrl.pathname + '/result', { result: 'success', amount: '1' }, fullPage);
        assert.equal(sql('SELECT status,payment_status,remaining_amount FROM bookings WHERE id=' + id), 'pending\tunpaid\t900000.00');
        assert.equal(sql('SELECT transaction_status,received_amount FROM payment_transactions WHERE id=' + row[3]), 'pending\t1200000.00');
        const mockAdmin = new Session(mockBase), mockStaff = new Session(mockBase);
        await mockAdmin.login('/admin/login', users.admin, password, '/admin/dashboard');
        await mockStaff.login('/staff/login', users.staff, password, '/staff/dashboard');
        const fullReviewPath = '/staff/transactions/' + row[3];
        await mockStaff.form(fullReviewPath + '/confirm', { received_amount: '1200000', transaction_reference: row[4], note: 'QA accepts mock invoice' }, fullReviewPath);
        assert.equal(sql('SELECT status,payment_status,remaining_amount FROM bookings WHERE id=' + id), 'confirmed\tpaid\t0.00');
        assert(mailEntries().some(entry => entry.recipient === users.customer && entry.body.includes(code)
            && entry.subject.includes('Tour booking confirmed')));
        assert.equal(sql("SELECT COUNT(*),SUM(pt.received_amount) FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + id + " AND pt.status='verified'"), '1\t1200000.00');
        const ajax = JSON.parse((await mockBuyer.get('/payments/' + id + '/status')).body);
        assert.equal(ajax.payment_status, 'paid'); assert.equal(ajax.mock_transaction.transaction_status, 'verified');
        has((await mockBuyer.get('/bookings/' + id)).body, 'Đã thanh toán');

        has((await mockAdmin.get('/admin/bookings/' + id)).body, 'QR thử nghiệm (không phát sinh tiền thật)');
        has((await mockStaff.get('/staff/transactions/' + row[3])).body, 'MOCK-');
        assert.equal(sql("SELECT COUNT(*) FROM payment_transactions WHERE transaction_code='" + row[4] + "' AND transaction_status='verified'"), '1');

        const stagedBooking = await book(mockBuyer, await departure());
        let stagedIndex = await mockBuyer.get('/payments/' + stagedBooking);
        let stagedUrl = new URL(need(stagedIndex.body.match(/data-qr-value="([^"]+)"/)?.[1]));
        let stagedPage = await mockScanner.get(stagedUrl.pathname);
        const stagedDepositResult = await mockScanner.form(stagedUrl.pathname + '/result', { result: 'success' }, stagedPage);
        assert.equal(stagedDepositResult.to, '/bookings/' + stagedBooking);
        const stagedDepositRow = sql("SELECT pt.id,p.amount,pt.transaction_code FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + stagedBooking + " ORDER BY pt.id DESC LIMIT 1").split('\t');
        assert.equal(sql('SELECT status,payment_status,remaining_amount FROM bookings WHERE id=' + stagedBooking), 'pending\tunpaid\t900000.00');
        const stagedReviewPath = '/staff/transactions/' + stagedDepositRow[0];
        await mockStaff.form(stagedReviewPath + '/confirm', { received_amount: stagedDepositRow[1], transaction_reference: stagedDepositRow[2], note: 'QA accepts mock deposit invoice' }, stagedReviewPath);
        assert.equal(sql('SELECT status,payment_status,remaining_amount FROM bookings WHERE id=' + stagedBooking), 'confirmed\tpartial\t900000.00');
        const stagedStaffDetail = await mockStaff.get('/staff/bookings/' + stagedBooking);
        has(stagedStaffDetail.body, 'data-mock-deposit-success');
        has(stagedStaffDetail.body, 'MOCK');
        assert(!stagedStaffDetail.body.includes('Lịch sử trạng thái đơn'));
        stagedIndex = await mockBuyer.get('/payments/' + stagedBooking);
        has(stagedIndex.body, 'Thanh toán 75% còn lại');
        assert.match(stagedIndex.body, /class="is-active" href="[^"]*type=balance/);
        stagedUrl = new URL(need(stagedIndex.body.match(/data-qr-value="([^"]+)"/)?.[1]));
        const balancePaymentId = Number(stagedUrl.pathname.match(/^\/payments\/mock\/(\d+)/)?.[1]);
        assert.equal(sql('SELECT p.payment_type,p.amount FROM payments p WHERE p.id=' + balancePaymentId), 'balance\t900000.00');
        stagedPage = await mockScanner.get(stagedUrl.pathname);
        await mockScanner.form(stagedUrl.pathname + '/result', { result: 'success' }, stagedPage);
        const stagedBalanceRow = sql("SELECT pt.id,p.amount,pt.transaction_code FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.id=" + balancePaymentId + " ORDER BY pt.id DESC LIMIT 1").split('\t');
        assert.equal(sql('SELECT status,payment_status,remaining_amount FROM bookings WHERE id=' + stagedBooking), 'confirmed\tpartial\t900000.00');
        const balanceReviewPath = '/staff/transactions/' + stagedBalanceRow[0];
        await mockStaff.form(balanceReviewPath + '/confirm', { received_amount: stagedBalanceRow[1], transaction_reference: stagedBalanceRow[2], note: 'QA accepts mock balance invoice' }, balanceReviewPath);
        assert.equal(sql('SELECT status,payment_status,remaining_amount FROM bookings WHERE id=' + stagedBooking), 'confirmed\tpaid\t0.00');
    });
    await test('Customer updates profile and invalid telephone cannot replace it', async () => {
        need(u.registered);
        const fields = { full_name: 'QA Customer updated', phone: '0901234567', address: 'QA address', birth_date: '1992-04-03', gender: 'other' };
        await buyer.form('/account', fields);
        has((await buyer.get('/account')).body, fields.full_name);
        await buyer.form('/account', { ...fields, phone: 'abc' });
        assert.equal(sql("SELECT phone FROM users WHERE email='customer@example.test'"), fields.phone);
    });
    await test('Checkout blocks invalid counts, contacts and requests for too many seats', async () => {
        const { path, page, fields } = await checkout(buyer, u.departure);
        for (const invalid of [{ adult_count: 0 }, { adult_count: -1 }, { contact_phone: 'abc' }, { contact_email: 'invalid' }, { pickup_location: 'Chưa chọn xe' }]) {
            await buyer.form(path, { ...fields, ...invalid }, page, 422);
        }
        await buyer.form(path, { ...fields, child_count: 6 }, page, 422);
        assert.equal(seats(u.departure), '0');
    });
    await test('Customer books with child and shuttle, retry does not double reserve', async () => {
        const { path, page, fields } = await checkout(buyer, u.departure);
        const vehicleType = sql("SELECT id FROM vehicle_types WHERE name='QA shuttle'");
        const booking = { ...fields, child_count: 1, vehicle_type_id: vehicleType,
            total_amount: '1', adult_price: '1', deposit_amount: '0',
            pickup_location: 'QA station', dropoff_location: 'QA hotel', pickup_time: date(39) + 'T08:00' };
        const first = await buyer.form(path, booking, page);
        u.booking = Number(first.to.split('/').at(-1));
        assert.equal((await buyer.form(path, booking, page)).to, first.to);
        assert.equal(sql('SELECT total_amount,deposit_amount,remaining_amount,adult_count,child_count FROM bookings WHERE id=' + u.booking),
            '2000000.00\t500000.00\t1500000.00\t1\t1');
        assert.equal(seats(u.departure), '2');
        assert.equal(sql('SELECT full_name FROM booking_passengers WHERE booking_id=' + u.booking), fields.contact_name);
        assert.equal(sql('SELECT status FROM booking_vehicles WHERE booking_id=' + u.booking), 'requested');
    });
    await test('Customer lists and reads their passenger and pickup data', async () => {
        const path = '/bookings/' + need(u.booking);
        has((await buyer.get('/bookings')).body, path);
        const detail = await buyer.get(path);
        for (const text of ['QA Customer','QA shuttle','QA station']) has(detail.body, text);
    });
    await test('Support stores free text safely and renders HTML as text', async () => {
        need(u.registered);
        await buyer.form('/support', { request_type: 'general', content: 'Quá ngắn' });
        has((await buyer.get('/support')).body, 'data-field-error="content"');
        await buyer.form('/support', { request_type: 'general', content: 'ộ'.repeat(2001) });
        has((await buyer.get('/support')).body, 'data-field-error="content"');
        const content = "Thông tin <b data-validation-probe>Test</b> SELECT 'demo';";
        await buyer.form('/support', { request_type: 'general', content });
        const body = (await buyer.get('/support')).body;
        has(body, '&lt;b data-validation-probe&gt;Test&lt;/b&gt;');
        has(body, 'SELECT &#039;demo&#039;;');
        assert(!body.includes('<b data-validation-probe>'));
    });
    await test('Admin cannot reduce departure capacity below reserved seats', async () => {
        const id = need(u.departure);
        const original = json(await admin.get('/admin/departures/record?id=' + id));
        const response = await save('departures', {
            id, tour_id: original.tour_id, departure_date: original.departure_date,
            adult_price: original.adult_price, child_price: original.child_price, status: original.status, capacity: 1,
        }, 422);
        has(JSON.parse(response.body).message, 'số chỗ đã đặt');
        assert.equal(json(await admin.get('/admin/departures/record?id=' + id)).capacity, original.capacity);
    });
    await test('Roles and ownership enforce ordinary navigation boundaries', async () => {
        assert.equal((await buyer.get('/staff/dashboard', 302)).to, '/staff/login');
        assert.equal((await buyer.get('/admin/dashboard', 302)).to, '/admin/login');
        assert.equal((await staff.get('/admin/dashboard', 302)).to, '/admin/login');
        await other.get('/bookings/' + need(u.booking), 404);
        await other.get('/payments/' + u.booking, 404);
        await other.get('/payments/' + u.booking + '/status', 404);
    });
    await test('One browser session keeps Customer, Staff and Admin logged in independently', async () => {
        const session = new Session();
        assert.equal((await session.form('/login', { email: users.admin, password })).to, '/login');
        await session.login('/login', users.customer, password, '/client/dashboard');
        await session.login('/staff/login', users.staff, password, '/staff/dashboard');
        await session.login('/admin/login', users.admin, password, '/admin/dashboard');

        const customer = await session.get('/client/dashboard');
        has(customer.body, 'Đơn của tôi');
        assert(!/href="\/(admin|staff)(?:\/|")/.test(customer.body));
        const staffHome = await session.get('/staff/dashboard');
        assert(!/href="\/(admin|tours|account)(?:\/|")/.test(staffHome.body));
        const adminHome = await session.get('/admin/dashboard');
        assert(!/href="\/(staff|tours|account)(?:\/|")/.test(adminHome.body));
        assert.equal(new Set([...session.cookies.values()].map(cookie => cookie.pair.split('=')[1])).size, 3);

        assert.equal((await session.form('/staff/logout', {}, staffHome)).to, '/staff/login');
        await session.get('/staff/dashboard', 302);
        await session.get('/admin/dashboard');
        await session.get('/client/dashboard');
        assert.equal((await session.form('/admin/logout', {}, '/admin/dashboard')).to, '/admin/login');
        await session.get('/admin/dashboard', 302);
        await session.get('/client/dashboard');
    });
    await test('QR deposit amount, reference, status and refresh stay consistent', async () => {
        const booking = need(u.booking);
        const stages = paymentStages((await buyer.get('/bookings/' + booking)).body);
        for (const value of ['Đặt cọc 25%', '500.000 ₫', 'Chưa thanh toán']) has(stages.deposit, value);
        for (const value of ['Thanh toán 75%', '1.500.000 ₫', 'Chưa thanh toán']) has(stages.balance, value);
        u.deposit = await pay(booking, 'deposit');
        assert.equal(await pay(booking, 'deposit'), u.deposit);
        assert.equal(JSON.parse((await buyer.get('/payments/' + booking + '/status')).body).payment_status, 'unpaid');
        assert.equal(sql("SELECT amount FROM payments WHERE booking_id=" + booking + " AND payment_type='deposit'"), '500000.00');
        assert.match(sql('SELECT transfer_content FROM payment_transactions WHERE id=' + u.deposit), /^FH[A-F0-9]{12}$/);
    });
    await test('Simulated bank event enters staff queue once and does not mark payment verified', async () => {
        const id = need(u.deposit);
        const reference = sql('SELECT transfer_content FROM payment_transactions WHERE id=' + id);
        const body = JSON.stringify({ id: '9001001', transferAmount: 490000, accountNumber: '0000000000', content: reference, transferType: 'in' });
        const timestamp = Math.floor(Date.now() / 1000);
        const signature = createHmac('sha256', 'qa-only-disabled-external').update(timestamp + '.' + body).digest('hex');
        const headers = { 'Content-Type': 'application/json', 'X-SePay-Signature': 'sha256=' + signature, 'X-SePay-Timestamp': String(timestamp) };
        for (let i = 0; i < 2; i++) {
            const response = await guest.request('/sepay/webhook', { method: 'POST', body, headers });
            assert.equal(response.status, 200);
            assert.equal(JSON.parse(response.body).success, true);
        }
        assert.equal(sql("SELECT processing_status FROM sepay_webhook_events WHERE sepay_transaction_id='9001001'"), 'underpaid_manual_review');
        assert.equal(state(id), 'pending');
        assert.equal(sql('SELECT payment_status FROM bookings WHERE id=' + u.booking), 'unpaid');
        const stages = paymentStages((await buyer.get('/bookings/' + u.booking)).body);
        has(stages.deposit, 'Chờ đối soát');
        has(stages.balance, 'Chưa thanh toán');
    });
    await test('Staff filters/views booking and cannot confirm before deposit', async () => {
        const id = need(u.booking), path = '/staff/bookings/' + id;
        const code = sql('SELECT booking_code FROM bookings WHERE id=' + id);
        has((await staff.get('/staff/bookings?q=' + code + '&status=pending')).body, code);
        has((await staff.get(path)).body, 'QA Customer');
        await staff.form(path + '/confirm', {}, path);
        assert.match(bookingState(id), /^pending/);
    });
    await test('Staff rejects excess, verifies deposit, and cannot verify twice', async () => {
        const tx = need(u.deposit);
        await verify(tx, 500001, 'QA-deposit');
        assert.equal(state(tx), 'pending');
        await verify(tx, 500000, 'QA-deposit');
        assert.equal(state(tx), 'verified');
        await verify(tx, 500000, 'QA-deposit');
        assert.match(sql('SELECT payment_status FROM bookings WHERE id=' + u.booking), /^part/);
    });
    await test('Staff confirms order, Admin and Customer see consistent details and history', async () => {
        const id = need(u.booking), path = '/staff/bookings/' + id;
        await staff.form(path + '/reject', { reason: 'QA received deposit must use refund flow' }, path);
        assert.match(bookingState(id), /^pending/);
        await staff.form(path + '/confirm', {}, path);
        assert.equal(bookingState(id), 'confirmed');
        has((await admin.get('/admin/bookings/' + id)).body, 'QA Customer');
        has((await buyer.get('/bookings/' + id)).body, 'Đặt tour thành công');
        assert.equal(sql("SELECT COUNT(*) FROM booking_status_histories WHERE new_status='confirmed' AND booking_id=" + id), '1');
    });
    await test('Customer pays 75% under simulation, duplicate reference rejected', async () => {
        const id = need(u.booking);
        const bookingPath = '/bookings/' + id;
        const before = paymentStages((await buyer.get(bookingPath)).body);
        has(before.deposit, 'Đã thanh toán');
        has(before.balance, '1.500.000 ₫');
        has(before.balance, 'Chưa thanh toán');
        const tx = await pay(id, 'balance');
        assert.equal(sql("SELECT amount FROM payments WHERE booking_id=" + id + " AND payment_type='balance'"), '1500000.00');
        await verify(tx, 1500000, 'QA-deposit');
        assert.equal(state(tx), 'pending');
        await verify(tx, 1500000, 'QA-balance');
        assert.equal(state(tx), 'verified');
        assert.equal(JSON.parse((await buyer.get('/payments/' + id + '/status')).body).payment_status, 'paid');
        assert.equal((await buyer.get('/payments/' + id, 302)).to, '/bookings/' + id);
        const paid = await buyer.get(bookingPath);
        has(paid.body, 'id="booking-outstanding">0 ₫');
        const after = paymentStages(paid.body);
        has(after.deposit, 'Đã thanh toán');
        has(after.balance, 'Đã thanh toán');
    });
    await test('Customer asks about vehicle, Staff responds, Customer sees result', async () => {
        await buyer.form('/support', { request_type: 'change', content: 'QA vehicle consultation: confirm pickup.' });
        const id = need(Number(sql("SELECT id FROM support_requests WHERE content LIKE 'QA vehicle consultation:%'")));
        const path = '/staff/support-requests/' + id;
        has((await staff.get(path)).body, 'QA vehicle consultation');
        await staff.form(path + '/update', { status: 'resolved', response: 'QA pickup instructions.' }, path);
        has((await buyer.get('/support')).body, 'QA pickup instructions.');
    });
    await test('Staff forwards an unpaid cancellation and only Admin can release the seat', async () => {
        assert.equal(sql("SELECT COUNT(*) FROM cancellation_policies WHERE status='active' AND applies_to='paid'"), '0');
        const departureId = await departure();
        const id = await book(buyer, departureId);
        const clientPath = '/bookings/' + id;
        await buyer.form(clientPath + '/cancel', { reason: 'QA unpaid cancellation' }, clientPath);
        const requestId = need(Number(sql('SELECT id FROM cancellation_requests WHERE booking_id=' + id)));
        const path = '/staff/cancellations/' + requestId;
        has((await staff.get(path)).body, 'Gửi đề xuất cho quản trị viên');
        await staff.form(path + '/approve', { note: 'QA old approval route' }, path, 404);
        await staff.form(path + '/reject', { reason: 'QA old rejection route' }, path, 404);
        await staff.form(path + '/submit', { note: 'QA forwarded unpaid' }, path);
        await staff.form(path + '/submit', { note: 'QA duplicate submission' }, path);
        assert.equal(cancellationState(requestId), 'pending_admin');
        assert.equal(bookingState(id), 'pending');
        assert.equal(seats(departureId), '1');
        assert.equal(sql('SELECT submission_note FROM cancellation_requests WHERE id=' + requestId), 'QA forwarded unpaid');
        has((await buyer.get(clientPath)).body, 'Chờ quản trị viên duyệt');
        await buyer.form(clientPath + '/cancel', { reason: 'QA duplicate request' }, clientPath);
        assert.equal(sql('SELECT COUNT(*) FROM cancellation_requests WHERE booking_id=' + id), '1');
        const denied = await staff.form(reviewAction, { request_id: requestId, decision: 'approve' }, path);
        assert.equal(denied.to, '/admin/login');
        assert.equal(bookingState(id), 'pending');
        await approveCancellation(requestId);
        assert.equal(bookingState(id), 'cancelled');
        assert.equal(seats(departureId), '0');
        assert.equal(sql('SELECT COUNT(*) FROM refunds WHERE cancellation_request_id=' + requestId), '0');
    });
    await test('Without a refund policy, Admin can approve a percentage for one paid booking while Staff waits', async () => {
        assert.equal(sql("SELECT COUNT(*) FROM cancellation_policies WHERE status='active' AND applies_to='paid'"), '0');
        const departureId = await departure();
        const id = await book(buyer, departureId);
        const tx = await pay(id, 'deposit');
        await verify(tx, 300000, 'QA-manual-refund-deposit');
        assert.equal(state(tx), 'verified');
        const clientPath = '/bookings/' + id;
        await buyer.form(clientPath + '/cancel', { reason: 'QA cancellation with no policy' }, clientPath);
        const requestId = need(Number(sql('SELECT id FROM cancellation_requests WHERE booking_id=' + id)));
        const staffPath = '/staff/cancellations/' + requestId;
        has((await staff.get(staffPath)).body, 'Chờ quản trị viên quyết định mức hoàn');
        await staff.form(staffPath + '/submit', { note: 'QA staff forwards without a rate' }, staffPath);
        assert.equal(bookingState(id), 'pending');
        has((await admin.get(reviewPath)).body, 'Tỷ lệ hoàn cho riêng đơn này');
        await approveCancellation(requestId, { refund_percent: 101, note: 'QA invalid percentage' });
        assert.equal(bookingState(id), 'pending');
        await approveCancellation(requestId, { refund_percent: '60', note: 'QA one-off decision' });
        assert.equal(bookingState(id), 'cancelled');
        assert.equal(seats(departureId), '0');
        assert.equal(sql('SELECT paid_amount,refund_percent,proposed_amount,applied_policy_id,refund_status FROM refunds WHERE cancellation_request_id=' + requestId),
            '300000.00\t60.00\t180000.00\tNULL\tapproved');
        assert.equal(sql("SELECT COUNT(*) FROM cancellation_policies WHERE status='active' AND applies_to='paid'"), '0');
        has((await buyer.get(clientPath)).body, '180.000');
    });
    await test('Admin can refuse a forwarded cancellation and the booking keeps its seat', async () => {
        const departureId = await departure();
        const id = await book(buyer, departureId);
        const clientPath = '/bookings/' + id;
        await buyer.form(clientPath + '/cancel', { reason: 'QA cancellation for rejection' }, clientPath);
        const requestId = need(Number(sql('SELECT id FROM cancellation_requests WHERE booking_id=' + id)));
        const staffPath = '/staff/cancellations/' + requestId;
        await staff.form(staffPath + '/submit', { note: 'QA staff review' }, staffPath);
        await admin.form(reviewAction, { request_id: requestId, decision: 'reject', note: 'QA admin reason' }, reviewPath);
        assert.equal(cancellationState(requestId), 'rejected');
        assert.equal(bookingState(id), 'pending');
        assert.equal(seats(departureId), '1');
        has((await buyer.get(clientPath)).body, 'QA admin reason');
    });
    await test('The default refund brackets use the date of the request and leave late cancellations without refunds', async () => {
        const migration = readFileSync(new URL('../database/migrations/2026_12_14_default_paid_cancellation_policy.sql', import.meta.url));
        sql(migration);
        sql(migration);
        assert.equal(sql("SELECT COUNT(*) FROM cancellation_policies WHERE status='active' AND applies_to='paid'"), '3');
        const page = await guest.get('/policies');
        for (const text of ['Từ 14 ngày', 'Từ 7 đến 13 ngày', 'Dưới 7 ngày']) has(page.body, text);
        for (const [days, ahead, refund] of [[14, 4, '240000.00'], [7, 5, '150000.00'], [6, 6, null]]) {
            const departId = await departure({ departure_date: date(ahead) });
            const bookingId = await book(buyer, departId);
            const transaction = await pay(bookingId, 'deposit');
            await verify(transaction, 300000, 'QA-policy-deposit-' + days);
            const clientPath = '/bookings/' + bookingId;
            await buyer.form(clientPath + '/cancel', { reason: 'QA refund bracket ' + days }, clientPath);
            const requestId = need(Number(sql('SELECT id FROM cancellation_requests WHERE booking_id=' + bookingId)));
            sql('UPDATE cancellation_requests SET created_at=DATE_SUB((SELECT departure_date FROM tour_departures WHERE id='
                + departId + '),INTERVAL ' + days + ' DAY) WHERE id=' + requestId);
            const path = '/staff/cancellations/' + requestId;
            has((await staff.get(path)).body, 'Gửi đề xuất cho quản trị viên');
            await staff.form(path + '/submit', { note: 'QA default policy' }, path);
            assert.equal(cancellationState(requestId), 'pending_admin');
            assert.equal(bookingState(bookingId), 'pending');
            await approveCancellation(requestId);
            assert.equal(bookingState(bookingId), 'cancelled');
            assert.equal(seats(departId), '0');
            if (refund === null) {
                assert.equal(sql('SELECT COUNT(*) FROM refunds WHERE cancellation_request_id=' + requestId), '0');
                assert.equal(sql('SELECT payment_status FROM bookings WHERE id=' + bookingId), 'non_refundable');
            } else {
                assert.equal(sql('SELECT proposed_amount FROM refunds WHERE cancellation_request_id=' + requestId), refund);
            }
        }
        sql("UPDATE cancellation_policies SET status='inactive' WHERE applies_to='paid'");
    });
    await test('Admin changes policy and guest can read it', async () => {
        const fields = { days_before: 7, refund_percent: 60, description: 'QA cancellation policy' };
        const { id } = json(await ops('policies','save', fields));
        assert(!(await guest.get('/policies')).body.includes('QA cancellation policy'));
        await ops('policies','state', { id, state: 'active' });
        await admin.form('/admin/manage/policies/save', { ...fields, status: 'active' }, '/admin/manage/policies', 422);
        has((await guest.get('/policies')).body, 'QA cancellation policy');
    });
    await test('Office cash order skips QR and becomes confirmed only once after Staff attests receipt', async () => {
        const form = await checkout(buyer, await departure());
        const placed = await buyer.form(form.path, { ...form.fields, payment_method: 'office' }, form.page);
        const id = need(Number(placed.to?.match(/^\/bookings\/(\d+)$/)?.[1]));
        const clientPath = '/bookings/' + id;
        const staffPath = '/staff/bookings/' + id;
        const adminPath = '/admin/bookings/' + id;
        const pending = await buyer.get(clientPath);
        has(pending.body, 'Tiền mặt tại văn phòng');
        has(paymentHistory(pending.body), 'Chưa có giao dịch qua QR.');
        assert(!paymentHistory(pending.body).includes('Tiền mặt tại văn phòng'));
        assert(!pending.body.includes('Đặt tour thành công'));
        assert.equal((await buyer.get('/payments/' + id, 302)).to, clientPath);
        has((await staff.get(staffPath)).body, 'name="office_cash_received"');
        await staff.form(staffPath + '/confirm', {}, staffPath);
        assert.equal(bookingState(id), 'pending');
        await staff.form(staffPath + '/confirm', { office_cash_received: '1' }, staffPath);
        await staff.form(staffPath + '/confirm', { office_cash_received: '1' }, staffPath);
        assert.equal(sql('SELECT status,payment_status FROM bookings WHERE id=' + id), 'confirmed\tpaid');
        assert.equal(sql("SELECT COUNT(*),SUM(pt.received_amount) FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + id + " AND p.method='cash' AND p.payment_type='full' AND pt.status='verified'"), '1\t1200000.00');
        has((await buyer.get(clientPath)).body, 'Đặt tour thành công');
        const adminDetail = (await admin.get(adminPath)).body;
        for (const label of ['Tiền mặt tại văn phòng', 'Đã xác nhận', 'Đã thanh toán', 'Thanh toán toàn bộ']) has(adminDetail, label);
    });
    await test('Admin approves the forwarded cancellation and refund together, releasing the seat once', async () => {
        u.cancelled = await book(buyer, u.departure);
        const tx = await pay(u.cancelled, 'deposit');
        await verify(tx, 300000, 'QA-cancel-deposit');
        assert.equal(state(tx), 'verified');
        const path = '/bookings/' + u.cancelled;
        await buyer.form(path + '/cancel', { reason: 'QA cancellation request' }, path);
        const id = need(Number(sql('SELECT id FROM cancellation_requests WHERE booking_id=' + u.cancelled)));
        const code = sql('SELECT booking_code FROM bookings WHERE id=' + u.cancelled);
        assert(mailEntries().some(entry => entry.recipient === users.customer && entry.body.includes(code)
            && entry.subject.includes('Cancellation request received')));
        const staffPath = '/staff/cancellations/' + id;
        const occupied = seats(u.departure);
        await staff.form(staffPath + '/submit', { note: 'QA forwarded paid cancellation' }, staffPath);
        assert.equal(seats(u.departure), occupied);
        assert.equal(cancellationState(id), 'pending_admin');
        assert.equal(sql('SELECT COUNT(*) FROM refunds WHERE cancellation_request_id=' + id), '0');
        await approveCancellation(id, { quote: 'stale-quote' });
        assert.equal(bookingState(u.cancelled), 'pending');
        const quote = await reviewQuote(id);
        await approveCancellation(id);
        await admin.form(reviewAction, { request_id: id, decision: 'approve', quote }, reviewPath);
        assert.equal(bookingState(u.cancelled), 'cancelled');
        assert(mailEntries().some(entry => entry.recipient === users.customer && entry.body.includes(code)
            && entry.subject.includes('Tour cancellation approved')));
        assert.equal(seats(u.departure), String(Number(occupied) - 1));
        u.refund = need(Number(sql('SELECT id FROM refunds WHERE cancellation_request_id=' + id)));
        assert.equal(sql('SELECT proposed_amount,refund_status FROM refunds WHERE id=' + u.refund), '180000.00\tapproved');
        assert.equal(sql('SELECT r.name FROM cancellation_requests c JOIN users u ON u.id=c.reviewed_by JOIN roles r ON r.id=u.role_id WHERE c.id=' + id), 'admin');
        assert.equal(sql('SELECT COUNT(*) FROM refunds WHERE cancellation_request_id=' + id), '1');
    });
    await test('Staff records the Admin-approved refund and Customer sees the amount', async () => {
        const id = need(u.refund), path = '/staff/refunds/' + id;
        has((await staff.get(path)).body, path + '/record"');
        await staff.form(path + '/fail', { transaction_reference: 'QA-failed-refund', reason: 'QA simulated failure' }, path);
        assert.equal(sql("SELECT COUNT(*) FROM refund_transaction_histories WHERE refund_id=" + id + " AND status='failed'"), '1');
        await staff.form(path + '/record', { amount: 180000, transaction_reference: 'QA-refund', note: 'QA simulated refund' }, path);
        assert.equal(sql('SELECT actual_amount FROM refunds WHERE id=' + id), '180000.00');
        assert.equal(sql('SELECT COUNT(*) FROM refund_transaction_histories WHERE refund_id=' + id), '2');
        assert(!(await staff.get(path)).body.includes(path + '/record"'));
        has((await buyer.get('/bookings/' + u.cancelled)).body, '180.000');
    });
    await test('Staff records no funds and rejects a pending booking', async () => {
        const booking = await book(buyer, u.departure);
        const tx = await pay(booking, 'deposit');
        const path = '/staff/transactions/' + tx;
        await staff.form(path + '/no-funds', { reason: 'QA no transfer' }, path);
        assert.notEqual(state(tx), 'verified');
        const detail = '/staff/bookings/' + booking;
        await staff.form(detail + '/reject', { reason: 'QA declined booking' }, detail);
        assert.equal(bookingState(booking), 'rejected');
    });
    await test('Staff records a single cash deposit on a QR booking and customer can pay the remaining balance by QR', async () => {
        const id = await book(buyer, await departure());
        const oldQr = await pay(id, 'deposit');
        const path = '/staff/bookings/' + id;
        const page = await staff.get(path);
        has(page.body, 'Đã nhận tiền cọc bằng tiền mặt');
        const fields = { cash_deposit_received: '1', cash_deposit_amount: '300000.00' };
        await staff.form(path + '/confirm', fields, page);
        await staff.form(path + '/confirm', fields, page);
        assert.equal(sql('SELECT status,payment_status FROM bookings WHERE id=' + id), 'confirmed\tpartial');
        assert.equal(sql("SELECT COUNT(*),SUM(pt.received_amount) FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + id + " AND p.method='cash' AND p.payment_type='deposit' AND pt.status='verified'"), '1\t300000.00');
        await verify(oldQr, 300000, 'QA-deposit-after-cash');
        assert.equal(state(oldQr), 'pending');
        const customerBooking = await buyer.get('/bookings/' + id);
        has(customerBooking.body, 'Đặt tour thành công');
        const stages = paymentStages(customerBooking.body);
        has(stages.deposit, 'Đã thanh toán');
        for (const value of ['Thanh toán 75%', '900.000 ₫', 'Chưa thanh toán']) has(stages.balance, value);
        assert(!paymentHistory(customerBooking.body).includes('Tiền mặt tại văn phòng'));
        await pay(id, 'balance');
        assert.equal(sql("SELECT amount FROM payments WHERE booking_id=" + id + " AND payment_type='balance'"), '900000.00');
    });
    await test('Staff can record office deposit first and then collect just the remaining amount in cash', async () => {
        const form = await checkout(buyer, await departure());
        const placed = await buyer.form(form.path, { ...form.fields, payment_method: 'office' }, form.page);
        const id = need(Number(placed.to?.match(/^\/bookings\/(\d+)$/)?.[1]));
        const path = '/staff/bookings/' + id;
        await staff.form(path + '/confirm', { cash_deposit_received: '1', cash_deposit_amount: '100000.00' }, path);
        assert.equal(bookingState(id), 'pending');
        await staff.form(path + '/confirm', { cash_deposit_received: '1', cash_deposit_amount: '300000.00' }, path);
        assert.equal(sql('SELECT status,payment_status FROM bookings WHERE id=' + id), 'confirmed\tpartial');
        assert.equal(sql("SELECT amount FROM payments WHERE booking_id=" + id + " AND method='cash' AND payment_type='balance'"), '900000.00');
        has((await staff.get(path)).body, 'Ghi nhận số dư');
        assert.equal((await buyer.get('/payments/' + id, 302)).to, '/bookings/' + id);
        await staff.form(path + '/confirm', { office_cash_received: '1' }, path);
        assert.equal(sql('SELECT status,payment_status FROM bookings WHERE id=' + id), 'confirmed\tpaid');
        assert.equal(sql("SELECT SUM(pt.received_amount) FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=" + id + " AND pt.status='verified'"), '1200000.00');
    });
    await test('Short deposit cannot confirm booking and refreshed QR requests only the unpaid deposit', async () => {
        const id = await book(buyer, await departure());
        const first = await pay(id, 'deposit');
        await verify(first, 100000, 'QA-short-deposit');
        const stages = paymentStages((await buyer.get('/bookings/' + id)).body);
        has(stages.deposit, 'Đã thanh toán một phần');
        has(stages.balance, 'Chưa thanh toán');
        assert.equal(state(first), 'verified');
        await staff.form('/staff/bookings/' + id + '/confirm', {}, '/staff/bookings/' + id);
        assert.match(bookingState(id), /^pending/);
        const second = await pay(id, 'deposit');
        assert.notEqual(second, first);
        assert.equal(sql('SELECT p.amount FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE pt.id=' + second), '200000.00');
        await verify(second, 200000, 'QA-short-deposit-complement');
        assert.equal(sql('SELECT payment_status FROM bookings WHERE id=' + id), 'partial');
    });
    await test('Staff resolves overdue deposit without funds and releases the reserved seat', async () => {
        const departureId = await departure();
        const id = await book(buyer, departureId);
        const tx = await pay(id, 'deposit');
        sql('UPDATE bookings SET deposit_deadline=NOW()-INTERVAL 1 HOUR WHERE id=' + id);
        const code = sql('SELECT booking_code FROM bookings WHERE id=' + id);
        has((await staff.get('/staff/bookings/overdue')).body, code);
        const path = '/staff/transactions/' + tx;
        await staff.form(path + '/no-funds', { reason: 'QA expired and no deposit' }, path);
        assert.equal(bookingState(id), 'expired');
        assert.equal(seats(departureId), '0');
        assert.equal(sql("SELECT COUNT(*) FROM booking_status_histories WHERE booking_id=" + id + " AND new_status='expired'"), '1');
    });
    for (const [role, session, urls] of [
        ['Staff', staff, ['/staff/transactions?status=verified','/staff/transactions/no-money','/staff/bookings/overdue','/staff/cancellations','/staff/refunds','/staff/departures','/staff/review-reports','/staff/support-requests']],
        ['Admin', admin, ['bookings','departures','prices','destinations','images','manage/refunds','manage/reviews','manage/settings'].map(path => '/admin/' + path)],
    ]) for (const url of urls) await test(role + ' renders ' + url, async () => has((await session.get(url)).body, 'staff-shell'));
    await test('Closed departure and draft tour cannot be booked', async () => {
        const expired = await departure();
        sql('UPDATE tour_departures SET departure_date=CURDATE()-INTERVAL 2 DAY WHERE id=' + expired);
        assert(!(await buyer.get('/departures/' + expired + '/book')).body.includes('data-booking-form'));
        const draft = json(await save('tours', { ...u.tourFields, name: 'QA Draft Tour', status: 'draft' }));
        await guest.get('/tour/' + draft.id, 404);
        await remove('tours', draft.id);
    });
    await test('Two independent PHP workers compete for the last locked seat, only one reserves', async () => {
        const id = await departure({ capacity: 1 });
        const sessions = [buyer, other];
        const forms = await Promise.all(sessions.map(session => checkout(session, id)));
        const release = await lockDeparture(id);
        const requests = Promise.all(forms.map(({ path, fields, page }, index) => sessions[index].request(path, {
            method: 'POST', body: new URLSearchParams({ ...fields, _csrf: hidden(page.body, '_csrf') }),
        })));
        let waiting = 0;
        try {
            for (let attempt = 0; attempt < 10 && waiting < 2; attempt++) {
                await delay(120);
                waiting = Number(sql("SELECT COUNT(DISTINCT w.REQUESTING_THREAD_ID) FROM performance_schema.data_lock_waits w "
                    + "JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID "
                    + "WHERE l.OBJECT_SCHEMA=DATABASE() AND l.OBJECT_NAME='tour_departures'"));
            }
        } finally { release(); }
        const responses = await requests;
        assert.equal(waiting, 2, 'Expected both PHP workers to wait for the database row lock');
        assert.deepEqual(responses.map(item => item.status).sort(), [302, 409]);
        assert.equal(seats(id), '1');
    });
    await test('Admin settings save and persist', async () => {
        await ops('settings','save', { setting_key: 'minimum_booking_advance_days', setting_value: 5 });
        assert.equal(sql("SELECT setting_value FROM system_settings WHERE setting_key='minimum_booking_advance_days'"), '5');
    });
    await test('Guest and Customer cannot select a schedule inside the booking cutoff', async () => {
        const id = await departure({ departure_date: date(4) });
        assert(!(await guest.get('/tour/' + need(u.tour))).body.includes('/departures/' + id + '/book'));
        assert(!(await buyer.get('/departures/' + id + '/book')).body.includes('data-booking-form'));
    });
    await browserCases(ctx, { ...u, departure: await departure() });
    await test('Staff completes elapsed tour, sample customer reviews, Admin hides it', async () => {
        const booking = need(u.booking), id = need(u.departure);
        sql('UPDATE tour_departures SET departure_date=CURDATE()-INTERVAL 2 DAY,return_date=CURDATE()-INTERVAL 1 DAY WHERE id=' + id);
        const path = '/staff/departures/' + id;
        await staff.form(path + '/complete', { note: 'QA tour completed' }, path);
        assert.equal(bookingState(booking), 'completed');
        await buyer.form('/bookings/' + booking + '/review', { rating: 5, content: 'QA guide review' }, '/bookings/' + booking);
        const review = need(Number(sql('SELECT id FROM reviews WHERE booking_id=' + booking)));
        u.review = review;
        has((await guest.get('/reviews')).body, 'QA guide review');
        await ops('reviews','state', { id: review, module: 'reviews', state: 'hidden' });
        assert(!(await guest.get('/reviews')).body.includes('QA guide review'));
    });
    await test('Staff resolves existing review report and hides legacy visible review', async () => {
        const review = need(u.review);
        sql("UPDATE reviews SET status='visible' WHERE id=" + review + "; "
            + "INSERT INTO review_reports(review_id, reported_by, reason) SELECT " + review + ", id, 'QA report fixture' FROM users WHERE email='other@example.test'");
        const id = need(Number(sql('SELECT id FROM review_reports WHERE review_id=' + review)));
        const path = '/staff/review-reports/' + id;
        has((await staff.get(path)).body, 'QA report fixture');
        await staff.form(path + '/resolve', { resolution: 'upheld', note: 'QA moderation workflow' }, path);
        assert.equal(sql('SELECT report_status FROM review_reports WHERE id=' + id), 'handled');
        assert.equal(sql('SELECT status FROM reviews WHERE id=' + review), 'hidden');
        assert(!(await guest.get('/reviews')).body.includes('QA guide review'));
    });
    for (const [role, session, action, path, target] of [
        ['Admin', admin, '/admin/logout','/admin/dashboard','/admin/login'],
        ['Staff', staff, '/staff/logout','/staff/dashboard','/staff/login'],
        ['Customer', buyer, '/logout','/client/dashboard','/'],
    ]) await test(role + ' signs out and protected page redirects', async () => {
        assert.equal((await session.form(action, {}, path)).to, target);
        await session.get(path, 302);
    });
    blocked('Full OAuth callback with real Google account', 'Requires an authorized OAuth sandbox account and redirect URI.');
    blocked('External SMTP and VietQR/SePay delivery', 'Captive OTP delivery, signed local fixtures and staff-side simulated settlement covered. Requires provider sandboxes.');
}
